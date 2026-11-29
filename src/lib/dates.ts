import type { ISODate } from '@/domain/types'

const pad = (n: number) => String(n).padStart(2, '0')

export function toISO(d: Date): ISODate {
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}
export function fromISO(s: ISODate): Date {
  const [y, m, d] = s.split('-').map(Number)
  return new Date(y, m - 1, d)
}
export function today(): ISODate {
  return toISO(new Date())
}
export function addDays(s: ISODate, n: number): ISODate {
  const d = fromISO(s)
  d.setDate(d.getDate() + n)
  return toISO(d)
}
export function diffDays(a: ISODate, b: ISODate): number {
  return Math.round((fromISO(a).getTime() - fromISO(b).getTime()) / 86400000)
}
/** 1 = Пн … 7 = Вс */
export function weekdayOf(s: ISODate): number {
  return ((fromISO(s).getDay() + 6) % 7) + 1
}
export function startOfWeek(s: ISODate): ISODate {
  return addDays(s, 1 - weekdayOf(s))
}
export function weekDates(anyDay: ISODate): ISODate[] {
  const start = startOfWeek(anyDay)
  return Array.from({ length: 7 }, (_, i) => addDays(start, i))
}
export function timeToMin(t: string): number {
  const [h, m] = t.split(':').map(Number)
  return h * 60 + m
}
export function minToTime(m: number): string {
  return `${pad(Math.floor(m / 60) % 24)}:${pad(m % 60)}`
}
export function nowMinutes(): number {
  const d = new Date()
  return d.getHours() * 60 + d.getMinutes()
}

export const WEEKDAYS_SHORT = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс']
export const WEEKDAYS_LONG = ['Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье']

const fmtDayMonth = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'long' })
const fmtDayMonthShort = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'short' })
const fmtDateTime = new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
const fmtTime = new Intl.DateTimeFormat('ru-RU', { hour: '2-digit', minute: '2-digit', second: '2-digit' })

/** «3 декабря» */
export function fmtDate(s: ISODate): string {
  return fmtDayMonth.format(fromISO(s))
}
/** «3 дек.» */
export function fmtDateShort(s: ISODate): string {
  return fmtDayMonthShort.format(fromISO(s)).replace('.', '')
}
/** «Сегодня», «Завтра», «Ср, 3 декабря» */
export function fmtDayHuman(s: ISODate): string {
  const d = diffDays(s, today())
  if (d === 0) return 'Сегодня'
  if (d === 1) return 'Завтра'
  if (d === -1) return 'Вчера'
  return `${WEEKDAYS_SHORT[weekdayOf(s) - 1]}, ${fmtDate(s)}`
}
export function fmtDateTime_(iso: string): string {
  return fmtDateTime.format(new Date(iso)).replace('.', '')
}
export function fmtClock(iso: string): string {
  return fmtTime.format(new Date(iso))
}
export function fmtAgo(iso: string): string {
  const sec = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000))
  if (sec < 10) return 'только что'
  if (sec < 60) return `${sec} с назад`
  const min = Math.round(sec / 60)
  if (min < 60) return `${min} мин назад`
  const h = Math.round(min / 60)
  if (h < 24) return `${h} ч назад`
  const d = Math.round(h / 24)
  if (d < 30) return `${d} дн назад`
  return fmtDateShort(toISO(new Date(iso)))
}
