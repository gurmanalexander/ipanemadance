import { defineStore } from 'pinia'
import { computed } from 'vue'
import { db, latency } from '@/api/db'
import type { ID, Payment, Plan, Subscription } from '@/domain/types'
import { addDays, diffDays, today, toISO } from '@/lib/dates'
import { uid } from '@/lib/format'
import { useHalls } from './halls'
import { useIntegrations } from './integrations'

export const SUB_STATUS: Record<Subscription['status'], { label: string; badge: string }> = {
  pending: { label: 'Ждёт активации', badge: 'badge-info' },
  active: { label: 'Активен', badge: 'badge-ok' },
  frozen: { label: 'Заморожен', badge: 'badge-warn' },
  expired: { label: 'Истёк', badge: '' },
  used: { label: 'Израсходован', badge: '' },
}

export const useBilling = defineStore('billing', () => {
  const planById = computed(() => new Map(db.plans.map((p) => [p.id, p])))
  const plan = (id: ID): Plan => planById.value.get(id)!

  /** Действующий абонемент клиента: сначала активный с остатком, затем ожидающий активации */
  function currentSub(clientId: ID): Subscription | null {
    const subs = db.subscriptions.filter((s) => s.clientId === clientId)
    return subs.find((s) => s.status === 'active' && s.visitsLeft > 0) ?? subs.find((s) => s.status === 'pending') ?? subs.find((s) => s.status === 'frozen') ?? null
  }
  function subsOf(clientId: ID): Subscription[] {
    return db.subscriptions.filter((s) => s.clientId === clientId).sort((a, b) => b.purchasedAt.localeCompare(a.purchasedAt))
  }
  /** Сколько занятий можно ещё забронировать: остаток минус уже записанные будущие занятия */
  function visitsAvailable(clientId: ID): number {
    const total = db.subscriptions.filter((s) => s.clientId === clientId && (s.status === 'active' || s.status === 'pending')).reduce((sum, s) => sum + s.visitsLeft, 0)
    const reserved = db.enrollments.filter((e) => {
      if (e.clientId !== clientId || e.status !== 'booked') return false
      return db.templates.find((t) => t.id === e.templateId)?.kind === 'class'
    }).length
    return Math.max(0, total - reserved)
  }

  /** Пересчёт статусов по датам (на бэкенде — ежедневная задача планировщика) */
  function refreshStatuses() {
    const now = today()
    for (const s of db.subscriptions) {
      if (s.status === 'active' && s.expiresAt && s.expiresAt < now) s.status = 'expired'
      if (s.status === 'pending' && s.activateBy < now) activate(s)
    }
  }
  function activate(s: Subscription) {
    s.activatedAt = today()
    s.expiresAt = addDays(s.activatedAt, plan(s.planId).days)
    s.status = 'active'
  }

  /** Списание занятия при отметке посещения. Возвращает false, если списывать не с чего. */
  function spendVisit(clientId: ID): boolean {
    const s = currentSub(clientId)
    if (!s || s.status === 'frozen' || s.visitsLeft <= 0) return false
    if (s.status === 'pending') activate(s) // правило студии: абонемент активируется первым посещением
    s.visitsLeft -= 1
    if (s.visitsLeft === 0) s.status = 'used'
    return true
  }
  function refundVisit(clientId: ID) {
    const s = subsOf(clientId).find((x) => (x.status === 'active' || x.status === 'used') && x.visitsLeft < x.visitsTotal)
    if (!s) return
    s.visitsLeft += 1
    if (s.status === 'used') s.status = 'active'
  }

  function toggleFreeze(subId: ID) {
    const s = db.subscriptions.find((x) => x.id === subId)
    if (!s) return
    if (s.status === 'active') {
      s.status = 'frozen'
      s.frozenAt = today()
      useIntegrations().emit('subscription.frozen', `Заморозка абонемента`, { subscription_id: s.id, client_id: s.clientId })
    } else if (s.status === 'frozen') {
      // срок действия продлевается на время заморозки
      if (s.expiresAt && s.frozenAt) s.expiresAt = addDays(s.expiresAt, diffDays(today(), s.frozenAt))
      s.status = 'active'
      s.frozenAt = undefined
    }
  }

  function createPayment(input: Pick<Payment, 'amount' | 'purpose' | 'description' | 'method' | 'clientId'>): Payment {
    const p: Payment = { id: uid('pay'), status: 'pending', createdAt: new Date().toISOString(), ...input }
    db.payments.push(p)
    useIntegrations().emit('payment.created', `Платёж ${p.amount} ₽ · ${p.description}`, {
      payment_id: p.id,
      amount: { value: `${p.amount}.00`, currency: 'RUB' },
      description: p.description,
      capture: true,
      confirmation: { type: p.method === 'sbp' ? 'qr' : 'redirect' },
    })
    return p
  }

  /** Идемпотентно: повторное подтверждение уже проведённого платежа ничего не меняет. */
  function confirmPayment(paymentId: ID): boolean {
    const p = db.payments.find((x) => x.id === paymentId)
    if (!p || p.status !== 'pending') return false
    p.status = 'succeeded'
    useIntegrations().emit('payment.succeeded', `Оплата ${p.amount} ₽ получена`, { payment_id: p.id, amount: p.amount, purpose: p.purpose })
    return true
  }

  /**
   * Полный сценарий оплаты: создаём платёж → «провайдер» присылает вебхук → только после него
   * создаём абонемент или подтверждаем бронь. Так статус не зависит от того, вернулся ли пользователь на сайт.
   */
  async function pay(input: { clientId?: ID; method: Payment['method'] } & ({ planId: ID } | { bookingId: ID } | { certificate: number })): Promise<{ payment: Payment; subscription?: Subscription }> {
    const integ = useIntegrations()
    let payment: Payment
    let after: () => Subscription | void
    if ('planId' in input) {
      const pl = plan(input.planId)
      payment = createPayment({ amount: pl.price, purpose: pl.kind === 'trial' ? 'trial' : 'subscription', description: pl.title, method: input.method, clientId: input.clientId })
      after = () => (input.clientId ? grant(input.clientId, pl.id, payment.id) : undefined)
    } else if ('bookingId' in input) {
      const b = db.bookings.find((x) => x.id === input.bookingId)!
      payment = createPayment({ amount: b.price, purpose: 'rent', description: `Аренда зала · ${b.customerName}`, method: input.method, clientId: input.clientId })
      after = () => useHalls().confirmBooking(b.id, payment.id)
    } else {
      payment = createPayment({ amount: input.certificate, purpose: 'certificate', description: 'Подарочный сертификат', method: input.method, clientId: input.clientId })
      after = () => {}
    }
    await latency(1200, 2000)
    let subscription: Subscription | undefined
    integ.receive('yookassa', 'payment.succeeded', `ЮKassa: платёж ${payment.amount} ₽ подтверждён`, { type: 'notification', event: 'payment.succeeded', object: { id: payment.id, status: 'succeeded', paid: true, amount: { value: `${payment.amount}.00`, currency: 'RUB' } } }, `yookassa:${payment.id}:succeeded`, () => {
      if (confirmPayment(payment.id)) subscription = after() ?? undefined
    })
    return { payment, subscription }
  }

  /** Выдача абонемента (после оплаты или вручную администратором при оплате наличными) */
  function grant(clientId: ID, planId: ID, paymentId?: ID): Subscription {
    const pl = plan(planId)
    const isFirst = !db.subscriptions.some((s) => s.clientId === clientId && plan(s.planId).kind === 'pack')
    const sub: Subscription = {
      id: uid('sub'),
      clientId,
      planId,
      purchasedAt: new Date().toISOString(),
      activateBy: addDays(today(), isFirst ? 14 : 7), // правило с сайта: 14 дней на первый абонемент, 7 — на следующие
      visitsTotal: pl.visits,
      visitsLeft: pl.visits,
      status: 'pending',
      paymentId,
    }
    db.subscriptions.push(sub)
    const client = db.clients.find((c) => c.id === clientId)
    useIntegrations().emit('subscription.created', `Абонемент: ${client?.name ?? 'клиент'} · ${pl.title}`, { subscription_id: sub.id, client_id: clientId, plan: pl.id, visits: pl.visits, price: pl.price, activate_by: sub.activateBy })
    return sub
  }

  /** Продажа администратором на ресепшене (наличные/терминал) — без онлайн-платежа */
  function sellAtDesk(clientId: ID, planId: ID, method: Payment['method'] = 'cash'): Subscription {
    const pl = plan(planId)
    const p: Payment = { id: uid('pay'), amount: pl.price, status: 'succeeded', method, purpose: pl.kind === 'trial' ? 'trial' : 'subscription', description: pl.title, createdAt: new Date().toISOString(), clientId }
    db.payments.push(p)
    return grant(clientId, planId, p.id)
  }

  // ── Аналитика ──
  const paid = computed(() => db.payments.filter((p) => p.status === 'succeeded'))

  function revenueBetween(fromIso: string, toIso: string): number {
    return paid.value.filter((p) => p.createdAt >= fromIso && p.createdAt < toIso).reduce((s, p) => s + p.amount, 0)
  }

  /** Выручка по неделям за последние n недель, разбивка: абонементы / аренда / прочее */
  function weeklyRevenue(weeks = 12) {
    const end = new Date()
    end.setHours(24, 0, 0, 0)
    const out: { from: string; label: string; subscriptions: number; rent: number; other: number; total: number }[] = []
    for (let i = weeks - 1; i >= 0; i--) {
      const to = new Date(end.getTime() - i * 7 * 86400000)
      const from = new Date(to.getTime() - 7 * 86400000)
      const list = paid.value.filter((p) => p.createdAt >= from.toISOString() && p.createdAt < to.toISOString())
      const sum = (f: (p: Payment) => boolean) => list.filter(f).reduce((s, p) => s + p.amount, 0)
      const subscriptions = sum((p) => p.purpose === 'subscription')
      const rent = sum((p) => p.purpose === 'rent')
      const other = sum((p) => p.purpose === 'trial' || p.purpose === 'certificate')
      const d = toISO(from)
      out.push({ from: d, label: `${Number(d.slice(8))}.${d.slice(5, 7)}`, subscriptions, rent, other, total: subscriptions + rent + other })
    }
    return out
  }

  const kpi = computed(() => {
    const now = Date.now()
    const day = 86400000
    const iso = (t: number) => new Date(t).toISOString()
    const month = revenueBetween(iso(now - 30 * day), iso(now + day))
    const prev = revenueBetween(iso(now - 60 * day), iso(now - 30 * day))
    const activeSubs = db.subscriptions.filter((s) => s.status === 'active' || s.status === 'pending')
    const expiring = db.subscriptions.filter((s) => s.status === 'active' && ((s.expiresAt && diffDays(s.expiresAt, today()) <= 5) || s.visitsLeft <= 1))
    const month30 = paid.value.filter((p) => p.createdAt >= iso(now - 30 * day) && p.purpose === 'subscription')
    return {
      revenue30: month,
      revenueDelta: prev ? Math.round(((month - prev) / prev) * 100) : 0,
      activeSubs: activeSubs.length,
      expiring: expiring.sort((a, b) => (a.expiresAt ?? '').localeCompare(b.expiresAt ?? '')),
      avgCheck: month30.length ? Math.round(month30.reduce((s, p) => s + p.amount, 0) / month30.length) : 0,
    }
  })

  return { plan, planById, currentSub, subsOf, visitsAvailable, refreshStatuses, spendVisit, refundVisit, toggleFreeze, confirmPayment, pay, grant, sellAtDesk, weeklyRevenue, revenueBetween, kpi }
})
