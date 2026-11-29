// Генератор демо-данных. Детерминированный (фиксированный seed), но привязан к сегодняшней дате,
// поэтому расписание, лиды и аналитика всегда выглядят «живыми». Все клиенты и телефоны вымышлены.
import type { Booking, Client, ClientSource, DB, Delivery, DomainEvent, Enrollment, Lead, LeadInterest, LeadStage, Payment, Subscription } from '@/domain/types'
import { addDays, diffDays, timeToMin, today, toISO, weekdayOf } from '@/lib/dates'
import { hashHex, mulberry32 } from '@/lib/format'
import { directions, halls, integrations, plans, teachers, templates } from './catalog'

export const DB_VERSION = 4
export const DEMO_CLIENT_ID = 'c_demo'

const F_NAMES = ['Анна', 'Мария', 'Екатерина', 'Ольга', 'Дарья', 'Алина', 'Ксения', 'Полина', 'Виктория', 'Елена', 'Наталья', 'Юлия', 'София', 'Вера', 'Ирина', 'Татьяна', 'Алиса', 'Кира', 'Диана', 'Валерия', 'Марина', 'Евгения', 'Надежда', 'Лилия']
const M_NAMES = ['Алексей', 'Дмитрий', 'Иван', 'Максим', 'Сергей', 'Андрей', 'Михаил', 'Никита', 'Артём', 'Павел', 'Роман', 'Егор', 'Кирилл', 'Илья', 'Денис', 'Антон', 'Олег', 'Тимур']
const SURNAMES = ['Иванов', 'Смирнов', 'Кузнецов', 'Попов', 'Васильев', 'Петров', 'Соколов', 'Михайлов', 'Новиков', 'Фёдоров', 'Морозов', 'Волков', 'Алексеев', 'Лебедев', 'Семёнов', 'Егоров', 'Павлов', 'Козлов', 'Степанов', 'Николаев', 'Орлов', 'Андреев', 'Макаров', 'Никитин', 'Захаров', 'Зайцев', 'Борисов', 'Яковлев', 'Григорьев', 'Романов']
const SOURCES: ClientSource[] = ['site', 'site', 'site', 'telegram', 'vk', 'vk', 'friend', 'friend', 'call', 'walk-in']
const TAGS = ['шоу-группа', 'конгресс', 'пара', 'студент', 'корпоратив', 'индивы']

function isoAgo(days: number, hour = 12, minute = 0): string {
  const d = new Date()
  d.setDate(d.getDate() - days)
  d.setHours(hour, minute, 0, 0)
  return d.toISOString()
}
function hoursAgo(h: number): string {
  return new Date(Date.now() - h * 3600_000).toISOString()
}

export function buildSeed(): DB {
  const rnd = mulberry32(20261129)
  const pick = <T>(arr: T[]): T => arr[Math.floor(rnd() * arr.length)]
  const int = (a: number, b: number) => a + Math.floor(rnd() * (b - a + 1))
  const now = today()
  let seq = 0
  const id = (p: string) => `${p}_${(++seq).toString(36).padStart(4, '0')}`
  const fakePhone = (n: number) => `+7 (900) 555-${String(Math.floor(n / 100) % 100).padStart(2, '0')}-${String(n % 100).padStart(2, '0')}`

  // ── Клиенты ──
  const clients: Client[] = [
    { id: DEMO_CLIENT_ID, name: 'Анна Соколова', phone: '+7 (900) 555-00-01', email: 'anna@example.com', role: 'follower', source: 'site', createdAt: isoAgo(96), tags: ['демо-аккаунт'], telegram: true },
  ]
  for (let i = 0; i < 92; i++) {
    const female = rnd() < 0.6
    const first = pick(female ? F_NAMES : M_NAMES)
    const sur = pick(SURNAMES) + (female ? 'а' : '')
    clients.push({
      id: id('c'),
      name: `${first} ${sur}`,
      phone: fakePhone(100 + i),
      role: female ? (rnd() < 0.94 ? 'follower' : 'leader') : rnd() < 0.96 ? 'leader' : 'follower',
      source: pick(SOURCES),
      createdAt: isoAgo(int(3, 420), int(10, 21)),
      tags: rnd() < 0.22 ? [pick(TAGS)] : [],
      telegram: rnd() < 0.55,
    })
  }

  // ── Абонементы и платежи (история за ~4 месяца → графики выручки) ──
  const subscriptions: Subscription[] = []
  const payments: Payment[] = []
  const packs = plans.filter((p) => p.kind === 'pack')
  const weighted = [packs[0], packs[1], packs[1], packs[1], packs[2], packs[2], packs[3]]

  const addPurchase = (clientId: string, planId: string, daysAgo: number, opts: { left?: number; pending?: boolean; frozen?: boolean } = {}) => {
    const plan = plans.find((p) => p.id === planId)!
    const payId = id('pay')
    const purchasedAt = isoAgo(daysAgo, int(10, 21), int(0, 59))
    payments.push({ id: payId, amount: plan.price, status: 'succeeded', method: rnd() < 0.7 ? 'card' : rnd() < 0.8 ? 'sbp' : 'cash', purpose: plan.kind === 'trial' ? 'trial' : 'subscription', description: plan.title, createdAt: purchasedAt, clientId })
    const purchaseDay = addDays(now, -daysAgo)
    const sub: Subscription = { id: id('sub'), clientId, planId, purchasedAt, activateBy: addDays(purchaseDay, 14), visitsTotal: plan.visits, visitsLeft: plan.visits, status: 'pending', paymentId: payId }
    if (!opts.pending) {
      const activated = addDays(purchaseDay, Math.min(daysAgo, int(0, 3)))
      sub.activatedAt = activated
      sub.expiresAt = addDays(activated, plan.days)
      const elapsed = Math.min(1, diffDays(now, activated) / plan.days)
      sub.visitsLeft = opts.left ?? Math.max(0, Math.round(plan.visits * (1 - elapsed * (0.75 + rnd() * 0.35))))
      sub.status = diffDays(sub.expiresAt, now) < 0 ? 'expired' : sub.visitsLeft === 0 ? 'used' : 'active'
      if (opts.frozen && sub.status === 'active') {
        sub.status = 'frozen'
        sub.frozenAt = addDays(now, -int(2, 6))
      }
    }
    subscriptions.push(sub)
  }

  addPurchase(DEMO_CLIENT_ID, 'trial', 96, { left: 0 })
  addPurchase(DEMO_CLIENT_ID, 'p8', 74)
  addPurchase(DEMO_CLIENT_ID, 'p8', 43)
  addPurchase(DEMO_CLIENT_ID, 'p8', 13, { left: 5 })

  clients.slice(1).forEach((c) => {
    const tenure = diffDays(now, toISO(new Date(c.createdAt)))
    const r = rnd()
    if (r < 0.1) {
      addPurchase(c.id, 'trial', Math.min(tenure, int(1, 20)), { left: rnd() < 0.5 ? 0 : 1 })
      return
    }
    let daysAgo = r < 0.72 ? int(0, 27) : int(34, 80) // ~28% «спящих» — с истёкшим абонементом
    const pending = daysAgo <= 2 && rnd() < 0.6
    const frozen = rnd() < 0.05
    let first = true
    while (daysAgo <= Math.min(tenure, 125)) {
      const plan = pick(weighted)
      addPurchase(c.id, plan.id, daysAgo, first ? { pending, frozen } : {})
      first = false
      daysAgo += plan.days + int(0, 6)
    }
    if (tenure > 20 && rnd() < 0.5) addPurchase(c.id, 'trial', Math.min(tenure, 126), { left: 0 })
  })

  // ── Записи на занятия: прошедшие 10 дней и неделя вперёд ──
  const enrollments: Enrollment[] = []
  const activeIds = new Set(subscriptions.filter((s) => s.status === 'active' || s.status === 'pending').map((s) => s.clientId))
  const pool = clients.filter((c) => c.id !== DEMO_CLIENT_ID && activeIds.has(c.id))
  const leadersPool = pool.filter((c) => c.role === 'leader')
  const followersPool = pool.filter((c) => c.role === 'follower')
  const nowMin = new Date().getHours() * 60 + new Date().getMinutes()

  for (let off = -10; off <= 7; off++) {
    const date = addDays(now, off)
    const wd = weekdayOf(date)
    for (const t of templates.filter((x) => x.weekday === wd)) {
      const dir = directions.find((d) => d.id === t.directionId)!
      const fill = t.kind === 'party' ? 0.45 + rnd() * 0.3 : (off > 2 ? 0.3 : 0.5) + rnd() * 0.45
      const target = Math.min(t.capacity - (off >= 0 ? int(0, 3) : 0), Math.round(t.capacity * fill))
      const chosen = new Set<string>()
      const take = (from: Client[], n: number) => {
        let guard = 0
        while (n > 0 && guard++ < 200 && from.length) {
          const c = pick(from)
          if (!chosen.has(c.id)) {
            chosen.add(c.id)
            n--
          }
        }
      }
      if (dir.solo) take(followersPool, target)
      else {
        const leaders = Math.min(leadersPool.length, Math.round(target * (0.38 + rnd() * 0.14)))
        take(leadersPool, leaders)
        take(followersPool, target - leaders)
      }
      const isPast = off < 0 || (off === 0 && timeToMin(t.start) + t.duration < nowMin)
      for (const clientId of chosen) {
        enrollments.push({ id: id('e'), templateId: t.id, date, clientId, status: isPast ? (rnd() < 0.88 ? 'attended' : 'missed') : 'booked', createdAt: isoAgo(Math.max(0, -off) + int(0, 3), int(9, 22)) })
      }
    }
  }
  // демо-клиент: ходит на Zouk «с нуля» (Пн/Ср 20:00) + ближайшая вечеринка
  for (let off = -10; off <= 7; off++) {
    const date = addDays(now, off)
    const wd = weekdayOf(date)
    const t = templates.find((x) => x.weekday === wd && x.newIntake && x.directionId === 'zouk')
    const party = off >= 0 && templates.find((x) => x.weekday === wd && x.kind === 'party')
    for (const tpl of [t, party]) {
      if (!tpl) continue
      const isPast = off < 0 || (off === 0 && timeToMin(tpl.start) + tpl.duration < nowMin)
      enrollments.push({ id: id('e'), templateId: tpl.id, date, clientId: DEMO_CLIENT_ID, status: isPast ? 'attended' : 'booked', createdAt: isoAgo(Math.max(1, -off + 1)) })
    }
  }

  // ── Лиды ──
  const VALUE: Record<LeadInterest, number> = { zouk: 5500, bachata: 5500, lambada: 3300, lady: 3300, rent: 4200, wedding: 24000, certificate: 3000, individual: 3500, unknown: 3300 }
  const L: [string, LeadInterest, ClientSource, LeadStage, number, string?][] = [
    ['Вероника', 'zouk', 'site', 'new', 0.4, 'Заявка «Пробный урок за 199 ₽»'],
    ['Глеб Антонов', 'bachata', 'telegram', 'new', 1.5, 'Спросил в боте про набор с нуля'],
    ['Марьяна', 'wedding', 'site', 'new', 3, 'Свадьба 14 февраля, хотят бачату'],
    ['Студия «Пластика»', 'rent', 'call', 'new', 5, 'Постоянная аренда малого зала, вт/чт утро'],
    ['Тимофей', 'zouk', 'vk', 'contacted', 9, 'Перезвонить после 18:00'],
    ['Лиза Журавлёва', 'lady', 'site', 'contacted', 20],
    ['Арина', 'certificate', 'site', 'contacted', 26, 'Сертификат на 5 000 ₽ в подарок'],
    ['Ростислав', 'individual', 'call', 'contacted', 30, 'Индивидуальные с Сашей, 2 раза в неделю'],
    ['Яна и Марк', 'bachata', 'friend', 'trial_booked', 28, 'Придут вдвоём'],
    ['Эльвира', 'zouk', 'site', 'trial_booked', 40],
    ['Константин', 'zouk', 'telegram', 'trial_booked', 50],
    ['Нелли', 'lambada', 'vk', 'trial_done', 52, 'Понравилось, думает над абонементом'],
    ['Фёдор Климов', 'bachata', 'site', 'trial_done', 70],
    ['Злата', 'zouk', 'friend', 'trial_done', 75, 'Просила рассрочку'],
    ['Инга Белова', 'zouk', 'site', 'won', 80, 'Купила 8 занятий'],
    ['Савелий', 'bachata', 'vk', 'won', 100, 'Купил 12 занятий'],
    ['Мила', 'lady', 'site', 'won', 130, 'Купила 4 занятия'],
    ['HR «Северный берег»', 'rent', 'call', 'won', 150, 'Корпоративный мастер-класс, 3 часа'],
    ['Эдуард', 'zouk', 'site', 'lost', 120, 'Не подошло время'],
    ['Регина', 'bachata', 'telegram', 'lost', 170, 'Не отвечает'],
  ]
  const leads: Lead[] = L.map(([name, interest, source, stage, h, comment], i) => ({
    id: id('l'),
    name,
    phone: fakePhone(700 + i),
    source,
    interest,
    stage,
    createdAt: hoursAgo(h + (stage === 'new' ? 0 : 6)),
    updatedAt: hoursAgo(h),
    comment,
    value: VALUE[interest],
    amoId: 48213000 + i * 7,
  }))

  // ── Аренда залов ──
  const B: [number, string, number, number, string, string, Booking['status'], Booking['source']][] = [
    [0, 'copa', 11, 13, 'Школа йоги «Прана»', 'Групповое занятие', 'confirmed', 'bukza'],
    [0, 'leblon', 15, 17, 'Ирина Власова', 'Индивидуальный урок', 'confirmed', 'site'],
    [1, 'copa', 10, 12, 'Театральная студия «Маска»', 'Репетиция', 'confirmed', 'bukza'],
    [1, 'leblon', 12, 14, 'Павел Дорн', 'Фотосъёмка', 'pending', 'site'],
    [1, 'copa', 15, 18, 'HR «Северный берег»', 'Корпоративный мастер-класс', 'confirmed', 'admin'],
    [2, 'leblon', 10, 11, 'Олеся (индив)', 'Индивидуальный урок', 'confirmed', 'admin'],
    [2, 'copa', 13, 15, 'K-pop cover team', 'Репетиция', 'pending', 'bukza'],
    [3, 'leblon', 16, 18, 'Школа йоги «Прана»', 'Групповое занятие', 'confirmed', 'bukza'],
    [3, 'copa', 11, 12, 'Анна Соколова', 'Практика в паре', 'confirmed', 'site'],
    [4, 'leblon', 11, 13, 'Студия «Пластика»', 'Тренинг', 'confirmed', 'site'],
    [5, 'leblon', 10, 13, 'Дарья Мельник', 'Мастер-класс по контемпу', 'confirmed', 'bukza'],
    [5, 'copa', 18, 20, 'День рождения', 'Частное мероприятие', 'pending', 'site'],
    [6, 'copa', 10, 13, 'Театральная студия «Маска»', 'Репетиция', 'confirmed', 'bukza'],
    [-1, 'copa', 12, 14, 'Школа йоги «Прана»', 'Групповое занятие', 'confirmed', 'bukza'],
    [-2, 'leblon', 14, 16, 'Павел Дорн', 'Фотосъёмка', 'confirmed', 'site'],
    [-3, 'copa', 10, 12, 'K-pop cover team', 'Репетиция', 'confirmed', 'bukza'],
    [-4, 'leblon', 11, 12, 'Ирина Власова', 'Индивидуальный урок', 'cancelled', 'site'],
    [-5, 'copa', 14, 17, 'Корпоратив «Вектор»', 'Мастер-класс', 'confirmed', 'admin'],
    [-6, 'leblon', 15, 17, 'Школа йоги «Прана»', 'Групповое занятие', 'confirmed', 'bukza'],
  ]
  const hourPrice = (hallId: string, date: string, hour: number) => {
    const h = halls.find((x) => x.id === hallId)!
    return weekdayOf(date) >= 6 || hour >= 18 ? h.peakPricePerHour : h.pricePerHour
  }
  const bookings: Booking[] = B.map(([off, hallId, startHour, endHour, customerName, purpose, status, source], i) => {
    const date = addDays(now, off)
    let price = 0
    for (let h = startHour; h < endHour; h++) price += hourPrice(hallId, date, h)
    const b: Booking = { id: id('b'), hallId, date, startHour, endHour, customerName, phone: fakePhone(800 + i), purpose, status, price, source, createdAt: isoAgo(Math.max(0, -off) + int(1, 5), int(10, 20)), externalId: source === 'bukza' ? `bkz-${91000 + i * 13}` : undefined }
    if (customerName === 'Анна Соколова') b.clientId = DEMO_CLIENT_ID
    if (status === 'confirmed') {
      const payId = id('pay')
      payments.push({ id: payId, amount: price, status: 'succeeded', method: 'card', purpose: 'rent', description: `Аренда · ${customerName}`, createdAt: b.createdAt, clientId: b.clientId })
      b.paymentId = payId
    }
    return b
  })
  // аренда за прошлые недели — только платежи, для графика выручки
  for (let w = 1; w <= 17; w++) {
    for (let k = 0; k < int(4, 8); k++) {
      payments.push({ id: id('pay'), amount: pick([1100, 1400, 2200, 2800, 3600, 4200]), status: 'succeeded', method: 'card', purpose: 'rent', description: 'Аренда зала', createdAt: isoAgo(6 + w * 7 - int(0, 6), int(10, 20)) })
    }
  }
  payments.sort((a, b) => a.createdAt.localeCompare(b.createdAt))

  // ── История интеграций ──
  const events: DomainEvent[] = []
  const deliveries: Delivery[] = []
  const log = (h: number, type: DomainEvent['type'], integrationId: Delivery['integrationId'], summary: string, payload: Record<string, unknown>, over: Partial<Delivery> = {}) => {
    const ev: DomainEvent = { id: id('evt'), type, createdAt: hoursAgo(h), summary, payload }
    events.push(ev)
    const integ = integrations.find((x) => x.id === integrationId)!
    const key = `${ev.id}:${integrationId}`
    deliveries.push({
      id: id('dlv'), eventId: ev.id, eventType: type, integrationId, direction: 'out', endpoint: integ.endpoint, status: 'delivered', attempts: 1, maxAttempts: 4,
      createdAt: ev.createdAt, lastAttemptAt: ev.createdAt, responseCode: 200, durationMs: int(120, 640), idempotencyKey: key, signature: hashHex(key + JSON.stringify(payload), 40), summary, payload, ...over,
    })
  }
  leads.filter((l) => l.stage !== 'lost').slice(0, 9).forEach((l) => log((Date.now() - new Date(l.createdAt).getTime()) / 3600_000, 'lead.created', 'amocrm', `Новая заявка: ${l.name}`, { lead_id: l.id, name: l.name, phone: l.phone, interest: l.interest, source: l.source }, { responseCode: 201 }))
  bookings.filter((b) => b.source === 'site' && b.status !== 'cancelled').slice(0, 4).forEach((b, i) => log(8 + i * 11, 'booking.created', 'bukza', `Бронь зала: ${b.customerName}`, { booking_id: b.id, hall: b.hallId, date: b.date, from: `${b.startHour}:00`, to: `${b.endHour}:00` }, { responseCode: 201 }))
  log(2.2, 'enrollment.created', 'telegram', 'Запись на занятие: Анна Соколова', { client_id: DEMO_CLIENT_ID, class: 'Zouk · с нуля', chat_id: 500100 })
  log(3.1, 'payment.created', 'yookassa', 'Платёж 5 500 ₽ · 8 занятий', { amount: { value: '5500.00', currency: 'RUB' }, description: '8 занятий', capture: true }, { attempts: 2, durationMs: 890 })
  log(6.5, 'lead.stage_changed', 'amocrm', 'Этап: Нелли → Пробный пройден', { lead_id: leads[11].id, stage: 'trial_done' })
  log(19, 'schedule.changed', 'bukza', 'Расписание: перенос Lambada · практикум', { template_id: 't17', weekday: 3, start: '21:00', hall: 'leblon' }, { status: 'failed', attempts: 4, responseCode: 503, error: '503 Service Unavailable — исчерпаны попытки', durationMs: 3012 })
  log(27, 'subscription.created', 'amocrm', 'Абонемент: Савелий · 12 занятий', { lead_id: leads[15].id, plan: 'p12', price: 7400 })
  events.sort((a, b) => b.createdAt.localeCompare(a.createdAt))
  deliveries.sort((a, b) => b.createdAt.localeCompare(a.createdAt))

  return {
    version: DB_VERSION,
    seededAt: new Date().toISOString(),
    directions: structuredClone(directions),
    teachers: structuredClone(teachers),
    halls: structuredClone(halls),
    templates: structuredClone(templates),
    enrollments,
    plans: structuredClone(plans),
    subscriptions,
    clients,
    leads,
    bookings,
    payments,
    events,
    deliveries,
    integrations: structuredClone(integrations),
    inboundSeen: [],
  }
}
