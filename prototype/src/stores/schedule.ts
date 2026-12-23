import { defineStore } from 'pinia'
import { computed } from 'vue'
import { db } from '@/api/db'
import type { ClassTemplate, Client, Direction, Enrollment, Hall, ID, ISODate, Teacher } from '@/domain/types'
import { addDays, fmtDayHuman, nowMinutes, timeToMin, today, weekdayOf } from '@/lib/dates'
import { uid } from '@/lib/format'
import { useBilling } from './billing'
import { useIntegrations } from './integrations'

/** Конкретное занятие в конкретную дату = шаблон расписания × дата */
export interface Session {
  key: string // `${templateId}@${date}`
  date: ISODate
  template: ClassTemplate
  direction: Direction
  hall: Hall
  teachers: Teacher[]
  startMin: number
  endMin: number
  time: string
  enrollments: Enrollment[] // без отменённых
  booked: number
  leaders: number
  followers: number
  free: number
  isPast: boolean
  isLive: boolean
}

export type EnrollResult = { ok: true; enrollment: Enrollment } | { ok: false; reason: 'duplicate' | 'full' | 'no_subscription' | 'past'; message: string }

export const CANCEL_HOURS = 3 // бесплатная отмена не позднее чем за 3 часа

export const useSchedule = defineStore('schedule', () => {
  const directionById = computed(() => new Map(db.directions.map((d) => [d.id, d])))
  const teacherById = computed(() => new Map(db.teachers.map((t) => [t.id, t])))
  const hallById = computed(() => new Map(db.halls.map((h) => [h.id, h])))
  const templateById = computed(() => new Map(db.templates.map((t) => [t.id, t])))
  const clientRole = computed(() => new Map(db.clients.map((c) => [c.id, c.role])))

  const enrollmentsBySession = computed(() => {
    const m = new Map<string, Enrollment[]>()
    for (const e of db.enrollments) {
      if (e.status === 'cancelled') continue
      const k = `${e.templateId}@${e.date}`
      const list = m.get(k)
      if (list) list.push(e)
      else m.set(k, [e])
    }
    return m
  })

  function build(t: ClassTemplate, date: ISODate): Session {
    const key = `${t.id}@${date}`
    const list = enrollmentsBySession.value.get(key) ?? []
    const startMin = timeToMin(t.start)
    const endMin = startMin + t.duration
    const now = today()
    const nm = nowMinutes()
    let leaders = 0
    for (const e of list) if (clientRole.value.get(e.clientId) === 'leader') leaders++
    return {
      key,
      date,
      template: t,
      direction: directionById.value.get(t.directionId)!,
      hall: hallById.value.get(t.hallId)!,
      teachers: t.teacherIds.map((id) => teacherById.value.get(id)!).filter(Boolean),
      startMin,
      endMin,
      time: t.start,
      enrollments: list,
      booked: list.length,
      leaders,
      followers: list.length - leaders,
      free: Math.max(0, t.capacity - list.length),
      isPast: date < now || (date === now && endMin <= nm),
      isLive: date === now && startMin <= nm && nm < endMin,
    }
  }

  function sessionsOn(date: ISODate): Session[] {
    const wd = weekdayOf(date)
    return db.templates
      .filter((t) => t.weekday === wd)
      .map((t) => build(t, date))
      .sort((a, b) => a.startMin - b.startMin || a.hall.name.localeCompare(b.hall.name))
  }
  function sessionByKey(key: string): Session | null {
    const [tid, date] = key.split('@')
    const t = templateById.value.get(tid)
    return t ? build(t, date) : null
  }
  /** Ближайшие занятия по шаблону (для карточек «новые наборы») */
  function nextSession(templateId: ID): Session | null {
    const t = templateById.value.get(templateId)
    if (!t) return null
    for (let i = 0; i < 8; i++) {
      const s = build(t, addDays(today(), i))
      if (weekdayOf(s.date) === t.weekday && !s.isPast && !s.isLive) return s
    }
    return null
  }
  /** Ближайшие n занятий начиная с текущего момента */
  function upcoming(n: number, filter?: (s: Session) => boolean): Session[] {
    const out: Session[] = []
    for (let i = 0; i < 8 && out.length < n; i++) {
      for (const s of sessionsOn(addDays(today(), i))) {
        if (s.isPast || (filter && !filter(s))) continue
        out.push(s)
        if (out.length >= n) break
      }
    }
    return out
  }

  function myEnrollment(clientId: ID | null, s: Session): Enrollment | undefined {
    return clientId ? s.enrollments.find((e) => e.clientId === clientId) : undefined
  }
  function enrollmentsOf(clientId: ID): (Enrollment & { session: Session })[] {
    return db.enrollments
      .filter((e) => e.clientId === clientId && e.status !== 'cancelled')
      .map((e) => ({ ...e, session: sessionByKey(`${e.templateId}@${e.date}`)! }))
      .filter((e) => e.session)
      .sort((a, b) => a.date.localeCompare(b.date) || a.session.startMin - b.session.startMin)
  }

  /** Запись клиента на занятие. byAdmin — администратор может записать без абонемента (оплата на месте). */
  function enroll(clientId: ID, sessionKey: string, opts: { byAdmin?: boolean } = {}): EnrollResult {
    const s = sessionByKey(sessionKey)
    if (!s || s.isPast) return { ok: false, reason: 'past', message: 'Занятие уже прошло' }
    if (s.enrollments.some((e) => e.clientId === clientId)) return { ok: false, reason: 'duplicate', message: 'Вы уже записаны на это занятие' }
    if (s.free <= 0) return { ok: false, reason: 'full', message: 'В группе не осталось мест' }
    if (s.template.kind === 'class' && !opts.byAdmin && useBilling().visitsAvailable(clientId) <= 0) {
      return { ok: false, reason: 'no_subscription', message: 'Нужен абонемент со свободными занятиями' }
    }
    const enrollment: Enrollment = { id: uid('e'), templateId: s.template.id, date: s.date, clientId, status: 'booked', createdAt: new Date().toISOString() }
    db.enrollments.push(enrollment)
    const client = db.clients.find((c) => c.id === clientId)
    useIntegrations().emit('enrollment.created', `Запись: ${client?.name ?? clientId} → ${s.template.title}, ${fmtDayHuman(s.date).toLowerCase()} ${s.time}`, {
      enrollment_id: enrollment.id,
      client_id: clientId,
      class: s.template.title,
      date: s.date,
      time: s.time,
      hall: s.hall.name,
      notify: client?.telegram ? 'telegram' : 'none',
    })
    return { ok: true, enrollment }
  }

  function canCancel(e: Enrollment): boolean {
    const t = templateById.value.get(e.templateId)
    if (!t || e.status !== 'booked') return false
    const start = new Date(`${e.date}T${t.start}:00`).getTime()
    return start - Date.now() >= CANCEL_HOURS * 3600_000
  }
  function cancelEnrollment(enrollmentId: ID) {
    const e = db.enrollments.find((x) => x.id === enrollmentId)
    if (!e || e.status !== 'booked') return
    e.status = 'cancelled'
    const t = templateById.value.get(e.templateId)
    useIntegrations().emit('enrollment.cancelled', `Отмена записи: ${t?.title ?? ''}, ${fmtDayHuman(e.date).toLowerCase()}`, { enrollment_id: e.id, client_id: e.clientId, date: e.date })
  }

  /** Отметка посещения администратором: списывает занятие с абонемента (и активирует его при первом визите). */
  function setAttendance(enrollmentId: ID, status: 'attended' | 'missed' | 'booked'): { ok: boolean; message?: string } {
    const e = db.enrollments.find((x) => x.id === enrollmentId)
    if (!e || e.status === status) return { ok: true }
    const t = templateById.value.get(e.templateId)
    const billable = t?.kind === 'class'
    const billing = useBilling()
    if (e.status === 'attended' && billable) billing.refundVisit(e.clientId)
    if (status === 'attended') {
      if (billable && !billing.spendVisit(e.clientId)) {
        e.status = status
        useIntegrations().emit('visit.checked_in', `Посещение без абонемента: ${t?.title}`, { enrollment_id: e.id, client_id: e.clientId, paid: false })
        return { ok: false, message: 'У клиента нет действующего абонемента — оформите продажу' }
      }
      e.status = status
      const left = billing.currentSub(e.clientId)?.visitsLeft ?? 0
      useIntegrations().emit('visit.checked_in', `Посещение: ${t?.title}`, { enrollment_id: e.id, client_id: e.clientId, visits_left: left })
      return { ok: true }
    }
    e.status = status
    return { ok: true }
  }

  // ── Управление сеткой расписания ──
  function conflictsFor(draft: Omit<ClassTemplate, 'id'> & { id?: ID }): string[] {
    const out: string[] = []
    const s = timeToMin(draft.start)
    const e = s + draft.duration
    for (const t of db.templates) {
      if (t.id === draft.id || t.weekday !== draft.weekday) continue
      const ts = timeToMin(t.start)
      const te = ts + t.duration
      if (s >= te || e <= ts) continue
      if (t.hallId === draft.hallId) out.push(`Зал «${hallById.value.get(t.hallId)?.name}» занят: ${t.title} (${t.start})`)
      for (const tid of draft.teacherIds) {
        if (t.teacherIds.includes(tid)) out.push(`${teacherById.value.get(tid)?.name} в это время ведёт «${t.title}»`)
      }
    }
    // пересечения с уже подтверждёнными арендами на ближайшие 4 недели
    for (const b of db.bookings) {
      if (b.status === 'cancelled' || b.hallId !== draft.hallId || b.date < today() || weekdayOf(b.date) !== draft.weekday) continue
      if (s < b.endHour * 60 && e > b.startHour * 60) out.push(`Аренда ${fmtDayHuman(b.date).toLowerCase()} ${b.startHour}:00–${b.endHour}:00 · ${b.customerName}`)
    }
    return out
  }

  function saveTemplate(draft: Omit<ClassTemplate, 'id'> & { id?: ID }): ClassTemplate {
    let tpl: ClassTemplate
    const existing = draft.id ? db.templates.find((t) => t.id === draft.id) : undefined
    if (existing) {
      Object.assign(existing, draft)
      tpl = existing
    } else {
      tpl = { ...draft, id: uid('t') }
      db.templates.push(tpl)
    }
    useIntegrations().emit('schedule.changed', `Расписание: ${existing ? 'изменено' : 'добавлено'} «${tpl.title}»`, { template_id: tpl.id, weekday: tpl.weekday, start: tpl.start, duration: tpl.duration, hall: tpl.hallId, action: existing ? 'updated' : 'created' })
    return tpl
  }
  function removeTemplate(id: ID) {
    const i = db.templates.findIndex((t) => t.id === id)
    if (i < 0) return
    const [tpl] = db.templates.splice(i, 1)
    const now = today()
    db.enrollments.forEach((e) => {
      if (e.templateId === id && e.date >= now && e.status === 'booked') e.status = 'cancelled'
    })
    useIntegrations().emit('schedule.changed', `Расписание: удалено «${tpl.title}»`, { template_id: tpl.id, action: 'deleted' })
  }

  /** Загрузка групп за последние 7 дней, % */
  const occupancy7 = computed(() => {
    let booked = 0
    let cap = 0
    for (let i = 1; i <= 7; i++) {
      for (const s of sessionsOn(addDays(today(), -i))) {
        if (s.template.kind !== 'class') continue
        booked += s.enrollments.filter((e) => e.status === 'attended').length
        cap += s.template.capacity
      }
    }
    return cap ? Math.round((booked / cap) * 100) : 0
  })

  function clientsOf(s: Session): (Enrollment & { client: Client })[] {
    const byId = new Map(db.clients.map((c) => [c.id, c]))
    return s.enrollments.map((e) => ({ ...e, client: byId.get(e.clientId)! })).filter((e) => e.client).sort((a, b) => a.client.name.localeCompare(b.client.name))
  }

  return { directionById, teacherById, hallById, templateById, sessionsOn, sessionByKey, nextSession, upcoming, myEnrollment, enrollmentsOf, enroll, canCancel, cancelEnrollment, setAttendance, conflictsFor, saveTemplate, removeTemplate, occupancy7, clientsOf }
})
