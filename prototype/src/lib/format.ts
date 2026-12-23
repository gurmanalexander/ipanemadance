const rub = new Intl.NumberFormat('ru-RU')

export function money(n: number): string {
  return `${rub.format(Math.round(n))} ₽`
}
export function num(n: number): string {
  return rub.format(n)
}
export function moneyShort(n: number): string {
  if (n >= 1_000_000) return `${(n / 1_000_000).toFixed(1).replace('.0', '').replace('.', ',')} млн ₽`
  if (n >= 10_000) return `${Math.round(n / 1000)} тыс ₽`
  return money(n)
}
/** plural(5, ['занятие', 'занятия', 'занятий']) → 'занятий' */
export function plural(n: number, forms: [string, string, string]): string {
  const a = Math.abs(n) % 100
  const b = a % 10
  if (a > 10 && a < 20) return forms[2]
  if (b > 1 && b < 5) return forms[1]
  if (b === 1) return forms[0]
  return forms[2]
}
export function nPlural(n: number, forms: [string, string, string]): string {
  return `${n} ${plural(n, forms)}`
}
export const VISITS: [string, string, string] = ['занятие', 'занятия', 'занятий']
export const DAYS: [string, string, string] = ['день', 'дня', 'дней']
export const PLACES: [string, string, string] = ['место', 'места', 'мест']

export function initials(name: string): string {
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0] ?? '')
    .join('')
    .toUpperCase()
}

/** Маска телефона РФ: +7 (999) 123-45-67 */
export function maskPhone(raw: string): string {
  let d = raw.replace(/\D/g, '')
  if (d.startsWith('8')) d = '7' + d.slice(1)
  if (!d.startsWith('7')) d = '7' + d
  d = d.slice(0, 11)
  let out = '+7'
  if (d.length > 1) out += ` (${d.slice(1, 4)}`
  if (d.length >= 4) out += ')'
  if (d.length > 4) out += ` ${d.slice(4, 7)}`
  if (d.length > 7) out += `-${d.slice(7, 9)}`
  if (d.length > 9) out += `-${d.slice(9, 11)}`
  return out
}
export function phoneValid(masked: string): boolean {
  return masked.replace(/\D/g, '').length === 11
}

let counter = 0
export function uid(prefix: string): string {
  counter += 1
  return `${prefix}_${Date.now().toString(36)}${counter.toString(36)}${Math.random().toString(36).slice(2, 6)}`
}

/** Детерминированный хеш строки (FNV-1a) → hex. В демо заменяет HMAC-SHA256 подпись вебхука. */
export function hashHex(input: string, len = 32): string {
  let out = ''
  let seed = 0x811c9dc5
  while (out.length < len) {
    let h = seed
    for (let i = 0; i < input.length; i++) {
      h ^= input.charCodeAt(i)
      h = Math.imul(h, 0x01000193)
    }
    out += (h >>> 0).toString(16).padStart(8, '0')
    seed = (h ^ 0x9e3779b9) >>> 0
  }
  return out.slice(0, len)
}

export function mulberry32(seed: number): () => number {
  let a = seed >>> 0
  return () => {
    a = (a + 0x6d2b79f5) >>> 0
    let t = a
    t = Math.imul(t ^ (t >>> 15), t | 1)
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61)
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}
