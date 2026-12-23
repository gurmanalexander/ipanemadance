import { defineStore } from 'pinia'
import { computed } from 'vue'
import { db } from '@/api/db'
import type { Booking, ClassTemplate, ID, ISODate } from '@/domain/types'
import { addDays, nowMinutes, timeToMin, today, weekdayOf } from '@/lib/dates'
import { uid } from '@/lib/format'
import { useIntegrations } from './integrations'

export const OPEN_HOUR = 10
export const CLOSE_HOUR = 23
export const LONG_RENT_HOURS = 3
export const LONG_RENT_DISCOUNT = 0.1

export interface Slot {
  hour: number
  state: 'free' | 'class' | 'booked' | 'pending' | 'past'
  price: number
  peak: boolean
  label?: string
  booking?: Booking
  template?: ClassTemplate
}
export interface Quote {
  hours: number
  base: number
  discount: number
  total: number
}

/** Единый календарь занятости залов: групповые занятия + аренда. Исключает двойные брони. */
export const useHalls = defineStore('halls', () => {
  const hallById = computed(() => new Map(db.halls.map((h) => [h.id, h])))

  function isPeak(date: ISODate, hour: number): boolean {
    return weekdayOf(date) >= 6 || hour >= 18
  }
  function hourPrice(hallId: ID, date: ISODate, hour: number): number {
    const h = hallById.value.get(hallId)!
    return isPeak(date, hour) ? h.peakPricePerHour : h.pricePerHour
  }

  function daySlots(hallId: ID, date: ISODate): Slot[] {
    const wd = weekdayOf(date)
    const classes = db.templates.filter((t) => t.hallId === hallId && t.weekday === wd)
    const bookings = db.bookings.filter((b) => b.hallId === hallId && b.date === date && b.status !== 'cancelled')
    const now = today()
    const nm = nowMinutes()
    const out: Slot[] = []
    for (let hour = OPEN_HOUR; hour < CLOSE_HOUR; hour++) {
      const from = hour * 60
      const to = from + 60
      const base = { hour, price: hourPrice(hallId, date, hour), peak: isPeak(date, hour) }
      const tpl = classes.find((t) => timeToMin(t.start) < to && timeToMin(t.start) + t.duration > from)
      const booking = bookings.find((b) => b.startHour <= hour && hour < b.endHour)
      if (tpl) out.push({ ...base, state: 'class', label: tpl.title, template: tpl })
      else if (booking) out.push({ ...base, state: booking.status === 'pending' ? 'pending' : 'booked', label: booking.customerName, booking })
      else if (date < now || (date === now && from <= nm)) out.push({ ...base, state: 'past' })
      else out.push({ ...base, state: 'free' })
    }
    return out
  }

  function isRangeFree(hallId: ID, date: ISODate, startHour: number, endHour: number): boolean {
    if (startHour < OPEN_HOUR || endHour > CLOSE_HOUR || endHour <= startHour) return false
    const slots = daySlots(hallId, date)
    for (let h = startHour; h < endHour; h++) {
      if (slots.find((s) => s.hour === h)?.state !== 'free') return false
    }
    return true
  }

  function quote(hallId: ID, date: ISODate, startHour: number, endHour: number): Quote {
    let base = 0
    for (let h = startHour; h < endHour; h++) base += hourPrice(hallId, date, h)
    const hours = endHour - startHour
    const discount = hours >= LONG_RENT_HOURS ? Math.round(base * LONG_RENT_DISCOUNT) : 0
    return { hours, base, discount, total: base - discount }
  }

  function createBooking(input: { hallId: ID; date: ISODate; startHour: number; endHour: number; customerName: string; phone: string; purpose: string; source?: Booking['source']; clientId?: ID; externalId?: string; confirmed?: boolean }): Booking | null {
    if (!isRangeFree(input.hallId, input.date, input.startHour, input.endHour)) return null
    const booking: Booking = {
      id: uid('b'),
      hallId: input.hallId,
      date: input.date,
      startHour: input.startHour,
      endHour: input.endHour,
      customerName: input.customerName.trim(),
      phone: input.phone,
      purpose: input.purpose,
      status: input.confirmed ? 'confirmed' : 'pending',
      price: quote(input.hallId, input.date, input.startHour, input.endHour).total,
      source: input.source ?? 'site',
      createdAt: new Date().toISOString(),
      clientId: input.clientId,
      externalId: input.externalId,
    }
    db.bookings.push(booking)
    // бронь, пришедшая из Bukza, обратно в Bukza не отправляется
    useIntegrations().emit(
      'booking.created',
      `Бронь зала: ${booking.customerName} · ${hallById.value.get(booking.hallId)?.name}`,
      { booking_id: booking.id, hall: booking.hallId, date: booking.date, from: `${booking.startHour}:00`, to: `${booking.endHour}:00`, price: booking.price, source: booking.source },
      { skip: booking.source === 'bukza' ? ['bukza'] : [] },
    )
    return booking
  }

  function confirmBooking(id: ID, paymentId?: ID) {
    const b = db.bookings.find((x) => x.id === id)
    if (!b || b.status !== 'pending') return
    b.status = 'confirmed'
    if (paymentId) b.paymentId = paymentId
    useIntegrations().emit('booking.confirmed', `Бронь подтверждена: ${b.customerName}`, { booking_id: b.id, external_id: b.externalId ?? null, hall: b.hallId, date: b.date, from: `${b.startHour}:00`, to: `${b.endHour}:00` })
  }
  function cancelBooking(id: ID) {
    const b = db.bookings.find((x) => x.id === id)
    if (!b || b.status === 'cancelled') return
    b.status = 'cancelled'
    useIntegrations().emit('booking.cancelled', `Бронь отменена: ${b.customerName}`, { booking_id: b.id, external_id: b.externalId ?? null, hall: b.hallId, date: b.date })
  }

  function bookingsOf(clientId: ID): Booking[] {
    return db.bookings.filter((b) => b.clientId === clientId).sort((a, b) => b.date.localeCompare(a.date))
  }

  /** Загрузка залов за ближайшие 7 дней, %: занятые часы (занятия + аренда) / доступные часы */
  const utilization = computed(() => {
    let busy = 0
    let total = 0
    let rentHours = 0
    for (let i = 0; i < 7; i++) {
      const date = addDays(today(), i)
      for (const hall of db.halls) {
        for (const s of daySlots(hall.id, date)) {
          total++
          if (s.state === 'class' || s.state === 'booked' || s.state === 'pending') busy++
          if (s.state === 'booked' || s.state === 'pending') rentHours++
        }
      }
    }
    return { percent: total ? Math.round((busy / total) * 100) : 0, rentHours, freeHours: total - busy }
  })

  const pending = computed(() => db.bookings.filter((b) => b.status === 'pending' && b.date >= today()).sort((a, b) => a.date.localeCompare(b.date)))

  return { hallById, isPeak, hourPrice, daySlots, isRangeFree, quote, createBooking, confirmBooking, cancelBooking, bookingsOf, utilization, pending }
})
