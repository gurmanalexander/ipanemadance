// Доменная модель платформы. Эти же сущности лягут в таблицы БД на бэкенде (см. /admin/architecture).

export type ID = string
export type ISODate = string // 'YYYY-MM-DD'
export type ISODateTime = string // Date.toISOString()

export type Level = 'beginner' | 'continuing' | 'advanced' | 'open'
export type DanceRole = 'leader' | 'follower' // партнёр / партнёрша — важно для баланса пар в группе

export interface Direction {
  id: ID
  slug: string
  title: string
  titleRu: string
  tagline: string
  description: string[]
  facts: string[]
  color: string // CSS-переменная или hex
  solo: boolean // сольное направление — баланс пар не нужен
  public: boolean // показывать в каталоге направлений
}

export interface Teacher {
  id: ID
  name: string
  fullName?: string
  directionIds: ID[]
  styles: string
  bio: string
  hue: number
}

export interface Hall {
  id: ID
  name: string
  subtitle: string
  area: number
  capacity: number
  pricePerHour: number
  peakPricePerHour: number // будни после 18:00 и выходные
  features: string[]
  color: string
}

export interface ClassTemplate {
  id: ID
  directionId: ID
  title: string
  level: Level
  teacherIds: ID[]
  hallId: ID
  weekday: number // 1 = Пн … 7 = Вс
  start: string // 'HH:MM'
  duration: number // минуты
  capacity: number
  newIntake?: boolean // идёт набор
  kind: 'class' | 'party' | 'practice'
}

export type EnrollmentStatus = 'booked' | 'attended' | 'missed' | 'cancelled'
export interface Enrollment {
  id: ID
  templateId: ID
  date: ISODate
  clientId: ID
  status: EnrollmentStatus
  createdAt: ISODateTime
}

export interface Plan {
  id: ID
  title: string
  kind: 'trial' | 'pack'
  visits: number
  days: number
  price: number
  badge?: string
}

export type SubscriptionStatus = 'pending' | 'active' | 'frozen' | 'expired' | 'used'
export interface Subscription {
  id: ID
  clientId: ID
  planId: ID
  purchasedAt: ISODateTime
  activateBy: ISODate // правило студии: 14 дней на активацию первого абонемента, 7 — следующих
  activatedAt?: ISODate
  expiresAt?: ISODate
  visitsTotal: number
  visitsLeft: number
  status: SubscriptionStatus
  frozenAt?: ISODate
  paymentId?: ID
}

export type ClientSource = 'site' | 'telegram' | 'vk' | 'call' | 'friend' | 'walk-in'
export interface Client {
  id: ID
  name: string
  phone: string
  email?: string
  role: DanceRole
  source: ClientSource
  createdAt: ISODateTime
  tags: string[]
  note?: string
  telegram?: boolean // подключён Telegram-бот для уведомлений
}

export type LeadStage = 'new' | 'contacted' | 'trial_booked' | 'trial_done' | 'won' | 'lost'
export type LeadInterest = 'zouk' | 'bachata' | 'lambada' | 'lady' | 'rent' | 'wedding' | 'certificate' | 'individual' | 'unknown'
export interface Lead {
  id: ID
  name: string
  phone: string
  source: ClientSource
  interest: LeadInterest
  stage: LeadStage
  createdAt: ISODateTime
  updatedAt: ISODateTime
  comment?: string
  value: number // ожидаемая выручка, ₽
  clientId?: ID
  amoId?: number // id сделки в amoCRM после синхронизации
  trial?: { templateId: ID; date: ISODate }
}

export type BookingStatus = 'pending' | 'confirmed' | 'cancelled'
export interface Booking {
  id: ID
  hallId: ID
  date: ISODate
  startHour: number
  endHour: number
  customerName: string
  phone: string
  purpose: string
  status: BookingStatus
  price: number
  source: 'site' | 'bukza' | 'admin'
  createdAt: ISODateTime
  clientId?: ID
  paymentId?: ID
  externalId?: string // id брони в Bukza
}

export type PaymentStatus = 'pending' | 'succeeded' | 'refunded'
export interface Payment {
  id: ID
  amount: number
  status: PaymentStatus
  method: 'card' | 'sbp' | 'cash'
  purpose: 'subscription' | 'trial' | 'rent' | 'certificate'
  description: string
  createdAt: ISODateTime
  clientId?: ID
}

// ───── Интеграции: событийная шина + журнал доставок (transactional outbox) ─────

export type IntegrationId = 'amocrm' | 'bukza' | 'yookassa' | 'telegram'
export type EventType =
  | 'lead.created'
  | 'lead.stage_changed'
  | 'client.created'
  | 'enrollment.created'
  | 'enrollment.cancelled'
  | 'visit.checked_in'
  | 'subscription.created'
  | 'subscription.frozen'
  | 'payment.created'
  | 'payment.succeeded'
  | 'booking.created'
  | 'booking.confirmed'
  | 'booking.cancelled'
  | 'schedule.changed'

export interface DomainEvent {
  id: ID
  type: EventType
  createdAt: ISODateTime
  summary: string
  payload: Record<string, unknown>
}

export type DeliveryStatus = 'pending' | 'delivered' | 'retrying' | 'failed' | 'duplicate'
export interface Delivery {
  id: ID
  eventId: ID
  eventType: EventType | string
  integrationId: IntegrationId
  direction: 'out' | 'in'
  endpoint: string
  status: DeliveryStatus
  attempts: number
  maxAttempts: number
  createdAt: ISODateTime
  lastAttemptAt?: ISODateTime
  nextRetryAt?: number // epoch ms
  responseCode?: number
  durationMs?: number
  idempotencyKey: string
  signature: string
  summary: string
  payload: Record<string, unknown>
  error?: string
}

export interface Integration {
  id: IntegrationId
  title: string
  role: string
  description: string
  enabled: boolean
  failureRate: number // 0…1 — демо-ручка «симулировать сбои»
  subscribes: EventType[]
  accepts: string[]
  endpoint: string
  auth: string
  color: string
}

export interface DB {
  version: number
  seededAt: ISODateTime
  directions: Direction[]
  teachers: Teacher[]
  halls: Hall[]
  templates: ClassTemplate[]
  enrollments: Enrollment[]
  plans: Plan[]
  subscriptions: Subscription[]
  clients: Client[]
  leads: Lead[]
  bookings: Booking[]
  payments: Payment[]
  events: DomainEvent[]
  deliveries: Delivery[]
  integrations: Integration[]
  inboundSeen: string[] // обработанные ключи идемпотентности входящих вебхуков
}
