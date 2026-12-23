<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { db } from '@/api/db'
import type { Payment } from '@/domain/types'
import { fmtDate } from '@/lib/dates'
import { DAYS, money, nPlural } from '@/lib/format'
import { useBilling } from '@/stores/billing'
import { useHalls } from '@/stores/halls'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'
import UiIcon from './UiIcon.vue'
import UiModal from './UiModal.vue'

// Оплата (абонемент / аренда / сертификат). Демонстрирует сценарий «платёж → вебхук провайдера → выдача услуги».
const ui = useUi()
const billing = useBilling()
const halls = useHalls()
const auth = useSession()
const router = useRouter()

const method = ref<Payment['method']>('card')
const state = ref<'form' | 'creating' | 'waiting' | 'done'>('form')
const target = computed(() => ui.checkout.target)

watch(
  () => ui.checkout.open,
  (open) => {
    if (open) state.value = 'form'
  },
)

const summary = computed(() => {
  const t = target.value
  if (!t) return null
  if (t.kind === 'plan') {
    const p = billing.plan(t.planId)
    return { title: p.title, lines: [`Действует ${nPlural(p.days, DAYS)} с момента активации`, 'Все направления и открытые группы', 'Активируется первым посещением'], amount: p.price }
  }
  if (t.kind === 'booking') {
    const b = db.bookings.find((x) => x.id === t.bookingId)
    if (!b) return null
    const hall = halls.hallById.get(b.hallId)
    return { title: `Аренда · зал «${hall?.name}»`, lines: [`${fmtDate(b.date)}, ${b.startHour}:00–${b.endHour}:00`, b.purpose, 'Бесплатная отмена за 24 часа'], amount: b.price }
  }
  return { title: 'Подарочный сертификат', lines: ['Электронный сертификат придёт в Telegram и на почту', 'Действует 6 месяцев на любые услуги студии'], amount: t.amount }
})

async function pay() {
  const t = target.value
  if (!t) return
  if (!auth.clientId && t.kind === 'plan') auth.loginAs('client') // в демо покупка оформляется на ученицу Анну
  state.value = 'creating'
  setTimeout(() => state.value === 'creating' && (state.value = 'waiting'), 700)
  const base = { clientId: auth.clientId ?? undefined, method: method.value }
  if (t.kind === 'plan') await billing.pay({ ...base, planId: t.planId })
  else if (t.kind === 'booking') await billing.pay({ ...base, bookingId: t.bookingId })
  else await billing.pay({ ...base, certificate: t.amount })
  state.value = 'done'
}
function close() {
  if (state.value === 'creating' || state.value === 'waiting') return
  ui.checkout.open = false
}
function go(name: string) {
  ui.checkout.open = false
  router.push({ name })
}
</script>

<template>
  <UiModal :open="ui.checkout.open" size="sm" :title="state === 'done' ? '' : 'Оплата'" @close="close">
    <div v-if="summary && state === 'form'" class="space-y-4">
      <div class="rounded-2xl border border-line bg-surface-2 p-4">
        <div class="flex items-baseline justify-between gap-3">
          <b class="text-base">{{ summary.title }}</b>
          <b class="tabular font-display text-lg">{{ money(summary.amount) }}</b>
        </div>
        <ul class="mt-2.5 space-y-1 text-[13px] text-muted">
          <li v-for="l in summary.lines" :key="l" class="flex gap-2"><UiIcon name="check" :size="14" class="mt-0.5 text-ok" /> {{ l }}</li>
        </ul>
      </div>
      <div>
        <span class="label">Способ оплаты</span>
        <div class="grid grid-cols-2 gap-2">
          <button class="flex items-center gap-2.5 rounded-2xl border p-3.5 text-left text-sm font-semibold transition-colors" :class="method === 'card' ? 'border-brand bg-brand/10' : 'border-line bg-surface-2'" @click="method = 'card'"><UiIcon name="card" /> Картой</button>
          <button class="flex items-center gap-2.5 rounded-2xl border p-3.5 text-left text-sm font-semibold transition-colors" :class="method === 'sbp' ? 'border-brand bg-brand/10' : 'border-line bg-surface-2'" @click="method = 'sbp'"><UiIcon name="qr" /> СБП</button>
        </div>
      </div>
      <p v-if="!auth.clientId && target?.kind === 'plan'" class="flex gap-2 rounded-xl bg-sky/10 p-3 text-[13px] text-sky"><UiIcon name="info" :size="16" class="mt-0.5" /> Демо: покупка оформится на ученицу Анну — после оплаты откроется её кабинет.</p>
      <button class="btn btn-primary btn-lg w-full" @click="pay">Оплатить {{ money(summary.amount) }}</button>
      <p class="flex items-center justify-center gap-1.5 text-center text-xs text-faint"><UiIcon name="shield" :size="14" /> Тестовый платёж: деньги не списываются</p>
    </div>

    <div v-else-if="state === 'creating' || state === 'waiting'" class="py-6">
      <div class="mx-auto h-14 w-14 text-brand"><div class="spinner" style="width: 56px; height: 56px; border-width: 4px" /></div>
      <ol class="mx-auto mt-6 max-w-[300px] space-y-3 text-sm">
        <li class="flex items-center gap-2.5"><UiIcon name="check-circle" class="text-ok" /> Платёж создан в ЮKassa</li>
        <li class="flex items-center gap-2.5" :class="state === 'waiting' ? '' : 'text-faint'"><span v-if="state === 'waiting'" class="spinner text-brand" /><UiIcon v-else name="clock" /> Ждём вебхук <code class="font-mono text-xs">payment.succeeded</code></li>
        <li class="flex items-center gap-2.5 text-faint"><UiIcon name="ticket" /> Выдаём услугу</li>
      </ol>
    </div>

    <div v-else-if="summary" class="pb-1 text-center">
      <div class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-ok/15 text-ok"><UiIcon name="check" :size="30" :stroke="2.6" /></div>
      <h3 class="mt-4 text-xl font-bold">Оплата прошла</h3>
      <p class="mt-2 text-sm text-muted">{{ summary.title }} · {{ money(summary.amount) }}. Чек отправлен в Telegram.</p>
      <div class="mt-5 grid grid-cols-2 gap-2">
        <button class="btn btn-soft" @click="ui.checkout.open = false">Готово</button>
        <button v-if="target?.kind === 'plan'" class="btn btn-solid" @click="go('cabinet')">В кабинет <UiIcon name="arrow-right" :size="16" /></button>
        <button v-else class="btn btn-solid" @click="go('schedule')">К расписанию</button>
      </div>
    </div>
  </UiModal>
</template>
