// Событийная шина и журнал доставок — демонстрация паттерна transactional outbox:
//  1) бизнес-действие и запись события фиксируются вместе;
//  2) воркер доставляет событие каждой подписанной интеграции, повторяя с экспоненциальной паузой;
//  3) у каждой доставки стабильный ключ идемпотентности и подпись, после исчерпания попыток — «мёртвая очередь»;
//  4) входящие вебхуки проверяются на подпись и дедуплицируются по ключу.
import { defineStore } from 'pinia'
import { computed } from 'vue'
import { db } from '@/api/db'
import type { Delivery, DomainEvent, EventType, ID, IntegrationId } from '@/domain/types'
import { addDays, today, weekdayOf } from '@/lib/dates'
import { hashHex, uid } from '@/lib/format'
import { useBilling } from './billing'
import { LEAD_STAGES, useCrm } from './crm'
import { useHalls } from './halls'
import { useUi } from './ui'

const MAX_LOG = 250
const BACKOFF_MS = [2500, 5000, 10000] // в проде: 1 мин → 5 мин → 30 мин → 2 ч
const ERRORS = [
  [503, '503 Service Unavailable'],
  [504, '504 Gateway Timeout'],
  [429, '429 Too Many Requests'],
  [500, '500 Internal Server Error'],
] as const

export const useIntegrations = defineStore('integrations', () => {
  const timers = new Map<ID, ReturnType<typeof setTimeout>>()

  function trim() {
    if (db.events.length > MAX_LOG) db.events.splice(MAX_LOG)
    if (db.deliveries.length > MAX_LOG) db.deliveries.splice(MAX_LOG)
  }

  /** Публикация доменного события. Вызывается из сторов после успешного бизнес-действия. */
  function emit(type: EventType, summary: string, payload: Record<string, unknown>, opts: { skip?: IntegrationId[] } = {}): DomainEvent {
    const event: DomainEvent = { id: uid('evt'), type, createdAt: new Date().toISOString(), summary, payload }
    db.events.unshift(event)
    for (const integ of db.integrations) {
      if (!integ.enabled || !integ.subscribes.includes(type) || opts.skip?.includes(integ.id)) continue
      const key = `${event.id}:${integ.id}`
      const delivery: Delivery = {
        id: uid('dlv'),
        eventId: event.id,
        eventType: type,
        integrationId: integ.id,
        direction: 'out',
        endpoint: integ.endpoint,
        status: 'pending',
        attempts: 0,
        maxAttempts: BACKOFF_MS.length + 1,
        createdAt: event.createdAt,
        idempotencyKey: key,
        signature: hashHex(key + JSON.stringify(payload), 40),
        summary,
        payload,
      }
      db.deliveries.unshift(delivery)
      schedule(delivery.id, 500 + Math.random() * 900)
    }
    trim()
    return event
  }

  function schedule(deliveryId: ID, delay: number) {
    clearTimeout(timers.get(deliveryId))
    timers.set(deliveryId, setTimeout(() => attempt(deliveryId), delay))
  }

  function attempt(deliveryId: ID) {
    const d = db.deliveries.find((x) => x.id === deliveryId)
    if (!d || d.status === 'delivered' || d.status === 'failed') return
    const integ = db.integrations.find((x) => x.id === d.integrationId)!
    d.attempts += 1
    d.lastAttemptAt = new Date().toISOString()
    d.nextRetryAt = undefined
    const failed = Math.random() < integ.failureRate
    if (!failed) {
      d.status = 'delivered'
      d.responseCode = d.eventType.endsWith('.created') ? 201 : 200
      d.durationMs = 110 + Math.round(Math.random() * 520)
      d.error = undefined
      onDelivered(d)
      return
    }
    const [code, text] = ERRORS[Math.floor(Math.random() * ERRORS.length)]
    d.responseCode = code
    d.durationMs = 900 + Math.round(Math.random() * 2400)
    if (d.attempts >= d.maxAttempts) {
      d.status = 'failed'
      d.error = `${text} — исчерпаны попытки, событие в очереди на ручной разбор`
      useUi().toast(`${integ.title}: доставка не удалась`, d.summary, 'bad')
    } else {
      const wait = BACKOFF_MS[d.attempts - 1]
      d.status = 'retrying'
      d.error = text
      d.nextRetryAt = Date.now() + wait
      schedule(d.id, wait)
    }
  }

  /** Побочные эффекты успешной доставки: сохраняем внешние идентификаторы для сверки. */
  function onDelivered(d: Delivery) {
    if (d.integrationId === 'amocrm' && d.eventType === 'lead.created') {
      const lead = db.leads.find((l) => l.id === d.payload.lead_id)
      if (lead && !lead.amoId) lead.amoId = 48300000 + Math.floor(Math.random() * 90000)
    }
    if (d.integrationId === 'bukza' && d.eventType === 'booking.created') {
      const b = db.bookings.find((x) => x.id === d.payload.booking_id)
      if (b && !b.externalId) b.externalId = `bkz-${92000 + Math.floor(Math.random() * 7000)}`
    }
  }

  /** Ручной повтор из «мёртвой очереди» — с тем же ключом идемпотентности. */
  function retry(deliveryId: ID) {
    const d = db.deliveries.find((x) => x.id === deliveryId)
    if (!d || d.direction !== 'out') return
    d.status = 'pending'
    d.attempts = 0
    d.error = undefined
    d.nextRetryAt = undefined
    schedule(d.id, 600)
  }
  function retryAllFailed() {
    db.deliveries.filter((d) => d.status === 'failed').forEach((d) => retry(d.id))
  }

  /** Возобновление незавершённых доставок после перезагрузки страницы (как воркер очереди после рестарта). */
  function resume() {
    for (const d of db.deliveries) {
      if (d.direction === 'out' && (d.status === 'pending' || d.status === 'retrying')) {
        schedule(d.id, Math.max(400, (d.nextRetryAt ?? 0) - Date.now()))
      }
    }
  }

  function setEnabled(id: IntegrationId, enabled: boolean) {
    const i = db.integrations.find((x) => x.id === id)
    if (i) i.enabled = enabled
  }
  function setFailureRate(id: IntegrationId, rate: number) {
    const i = db.integrations.find((x) => x.id === id)
    if (i) i.failureRate = rate
  }

  /**
   * Приём входящего вебхука. Возвращает false, если это дубликат (ключ уже обработан):
   * отвечаем 200, но бизнес-действие не повторяем.
   */
  function receive(integrationId: IntegrationId, eventType: string, summary: string, payload: Record<string, unknown>, idempotencyKey: string, handler: () => void): boolean {
    const duplicate = db.inboundSeen.includes(idempotencyKey)
    const nowIso = new Date().toISOString()
    db.deliveries.unshift({
      id: uid('dlv'),
      eventId: idempotencyKey,
      eventType,
      integrationId,
      direction: 'in',
      endpoint: `POST /api/webhooks/${integrationId}`,
      status: duplicate ? 'duplicate' : 'delivered',
      attempts: 1,
      maxAttempts: 1,
      createdAt: nowIso,
      lastAttemptAt: nowIso,
      responseCode: 200,
      durationMs: 8 + Math.round(Math.random() * 30),
      idempotencyKey,
      signature: hashHex(idempotencyKey + JSON.stringify(payload), 40),
      summary: duplicate ? `${summary} — дубликат, пропущен` : summary,
      payload,
    })
    trim()
    if (duplicate) return false
    db.inboundSeen.push(idempotencyKey)
    if (db.inboundSeen.length > 500) db.inboundSeen.splice(0, 100)
    handler()
    return true
  }

  // ── Симулятор входящих вебхуков (кнопки в /admin/integrations) ──
  function simulateBukzaReservation(): string {
    const halls = useHalls()
    for (let off = 1; off <= 10; off++) {
      const date = addDays(today(), off)
      for (const hall of db.halls) {
        const start = [10, 11, 12, 13, 14, 15, 16].find((h) => halls.isRangeFree(hall.id, date, h, h + 2))
        if (start === undefined) continue
        const ext = `bkz-${93000 + Math.floor(Math.random() * 6000)}`
        const names = ['Танцевальная команда «Импульс»', 'Вокальная студия', 'Мастер-класс по танго', 'Съёмка клипа', 'Школа растяжки']
        const customerName = names[Math.floor(Math.random() * names.length)]
        receive('bukza', 'reservation.created', `Бронь из Bukza: ${customerName}`, { reservation_id: ext, resource: hall.id, date, from: `${start}:00`, to: `${start + 2}:00`, customer: customerName, paid: true }, `bukza:${ext}`, () => {
          halls.createBooking({ hallId: hall.id, date, startHour: start, endHour: start + 2, customerName, phone: '+7 (900) 555-93-00', purpose: 'Бронь через Bukza', source: 'bukza', externalId: ext, confirmed: true })
        })
        return `${customerName} · ${hall.name} · ${weekdayLabel(date)} ${start}:00–${start + 2}:00`
      }
    }
    return 'Свободных слотов не нашлось'
  }

  function simulateAmoStageChange(): string {
    const crm = useCrm()
    const order = LEAD_STAGES.map((s) => s.id)
    const lead = db.leads.find((l) => ['new', 'contacted', 'trial_booked', 'trial_done'].includes(l.stage))
    if (!lead) return 'Нет лидов в работе'
    const next = order[order.indexOf(lead.stage) + 1]
    const key = `amocrm:${lead.id}:${next}:${Math.floor(Date.now() / 1000)}`
    receive('amocrm', 'lead.status_changed', `amoCRM: ${lead.name} → ${crm.stageLabel(next)}`, { lead_id: lead.amoId, status: next, responsible: 'Администратор' }, key, () => {
      crm.moveLead(lead.id, next, 'amocrm') // origin = amocrm → обратно в amoCRM не отправляем (защита от эхо-петли)
    })
    return `${lead.name} → ${crm.stageLabel(next)}`
  }

  /** Повторная отправка последнего подтверждения платежа — показывает дедупликацию. */
  function simulatePaymentDuplicate(): string {
    const last = db.deliveries.find((d) => d.direction === 'in' && d.integrationId === 'yookassa' && d.status === 'delivered')
    if (!last) {
      const pay = [...db.payments].reverse().find((p) => p.status === 'succeeded' && p.purpose !== 'rent')
      if (!pay) return 'Нет платежей'
      const key = `yookassa:${pay.id}:succeeded`
      receive('yookassa', 'payment.succeeded', `ЮKassa: платёж ${pay.amount} ₽ подтверждён`, { object: { id: pay.id, status: 'succeeded', amount: { value: `${pay.amount}.00`, currency: 'RUB' } } }, key, () => useBilling().confirmPayment(pay.id))
      return 'Отправлено подтверждение платежа. Нажмите ещё раз — придёт дубликат.'
    }
    receive('yookassa', 'payment.succeeded', last.summary.replace(' — дубликат, пропущен', ''), last.payload, last.idempotencyKey, () => {})
    return 'Повторный вебхук распознан как дубликат — платёж не задвоился'
  }

  function weekdayLabel(date: string) {
    return ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'][weekdayOf(date) - 1]
  }

  const stats = computed(() => {
    const out = db.deliveries.filter((d) => d.direction === 'out')
    const done = out.filter((d) => d.status === 'delivered')
    const failed = out.filter((d) => d.status === 'failed').length
    const inFlight = out.filter((d) => d.status === 'pending' || d.status === 'retrying').length
    const avg = done.length ? Math.round(done.reduce((s, d) => s + (d.durationMs ?? 0), 0) / done.length) : 0
    const settled = done.length + failed
    return {
      total: db.deliveries.length,
      delivered: done.length,
      failed,
      inFlight,
      inbound: db.deliveries.filter((d) => d.direction === 'in').length,
      duplicates: db.deliveries.filter((d) => d.status === 'duplicate').length,
      retried: done.filter((d) => d.attempts > 1).length,
      avgMs: avg,
      successRate: settled ? Math.round((done.length / settled) * 1000) / 10 : 100,
    }
  })

  function statsFor(id: IntegrationId) {
    const list = db.deliveries.filter((d) => d.integrationId === id)
    return {
      total: list.length,
      failed: list.filter((d) => d.status === 'failed').length,
      inFlight: list.filter((d) => d.status === 'pending' || d.status === 'retrying').length,
      last: list[0]?.createdAt,
    }
  }

  return { emit, retry, retryAllFailed, resume, setEnabled, setFailureRate, receive, simulateBukzaReservation, simulateAmoStageChange, simulatePaymentDuplicate, stats, statsFor }
})
