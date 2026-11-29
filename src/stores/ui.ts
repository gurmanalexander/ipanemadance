import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import type { ID, ISODate, LeadInterest } from '@/domain/types'

export interface Toast {
  id: number
  kind: 'ok' | 'info' | 'warn' | 'bad'
  title: string
  text?: string
}
export interface TrialPreset {
  interest?: LeadInterest
  templateId?: ID
  date?: ISODate
  title?: string
  note?: string
}
export type CheckoutTarget = { kind: 'plan'; planId: ID } | { kind: 'booking'; bookingId: ID } | { kind: 'certificate'; amount: number }

// Ключ с версией: смена темы по умолчанию не должна упираться в старое сохранённое значение
const THEME_KEY = 'ipanema-theme-v2'
function readTheme(): 'dark' | 'light' {
  try {
    const t = localStorage.getItem(THEME_KEY)
    if (t === 'light' || t === 'dark') return t
  } catch {
    /* ignore */
  }
  return 'light'
}

export const useUi = defineStore('ui', () => {
  // ── тема ──
  const theme = ref<'dark' | 'light'>(readTheme())
  watch(
    theme,
    (t) => {
      document.documentElement.dataset.theme = t
      document.querySelector('meta[name="theme-color"]')?.setAttribute('content', t === 'dark' ? '#0b0710' : '#faf6f4')
      try {
        localStorage.setItem(THEME_KEY, t)
      } catch {
        /* ignore */
      }
    },
    { immediate: true },
  )
  const toggleTheme = () => (theme.value = theme.value === 'dark' ? 'light' : 'dark')

  // ── тосты ──
  const toasts = ref<Toast[]>([])
  let n = 0
  function toast(title: string, text?: string, kind: Toast['kind'] = 'ok') {
    const id = ++n
    toasts.value.push({ id, kind, title, text })
    setTimeout(() => dismiss(id), 4200)
  }
  function dismiss(id: number) {
    toasts.value = toasts.value.filter((t) => t.id !== id)
  }

  // ── глобальные модалки: заявка на пробный и оплата ──
  const trial = ref<{ open: boolean; preset: TrialPreset }>({ open: false, preset: {} })
  function openTrial(preset: TrialPreset = {}) {
    trial.value = { open: true, preset }
  }
  const checkout = ref<{ open: boolean; target: CheckoutTarget | null }>({ open: false, target: null })
  function openCheckout(target: CheckoutTarget) {
    checkout.value = { open: true, target }
  }

  // ── «часы» для таймеров ретраев и «идёт сейчас» ──
  const now = ref(Date.now())
  setInterval(() => (now.value = Date.now()), 1000)

  return { theme, toggleTheme, toasts, toast, dismiss, trial, openTrial, checkout, openCheckout, now }
})
