<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { db } from '@/api/db'
import BookingForm from '@/components/ops/BookingForm.vue'
import PageHead from '@/components/PageHead.vue'
import UiIcon from '@/components/UiIcon.vue'
import UiModal from '@/components/UiModal.vue'
import type { Booking, BookingStatus, ClassTemplate, ID, ISODate } from '@/domain/types'
import { addDays, fmtAgo, fmtDate, fmtDateShort, fmtDayHuman, today, WEEKDAYS_SHORT, weekdayOf } from '@/lib/dates'
import { money, moneyShort } from '@/lib/format'
import type { Slot } from '@/stores/halls'
import { CLOSE_HOUR, OPEN_HOUR, useHalls } from '@/stores/halls'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

const halls = useHalls()
const schedule = useSchedule()
const ui = useUi()
const router = useRouter()

const STATUS: Record<BookingStatus, { label: string; badge: string }> = {
  pending: { label: 'Ждёт оплаты', badge: 'badge-warn' },
  confirmed: { label: 'Подтверждена', badge: 'badge-ok' },
  cancelled: { label: 'Отменена', badge: '' },
}
const SOURCE: Record<Booking['source'], string> = { site: 'Сайт', bukza: 'Bukza', admin: 'Администратор' }

// ── дата ──
const date = ref<ISODate>(today())
const stripStart = ref<ISODate>(today())
const strip = computed(() =>
  Array.from({ length: 14 }, (_, i) => {
    const d = addDays(stripStart.value, i)
    const list = db.bookings.filter((b) => b.date === d && b.status !== 'cancelled')
    return { date: d, rent: list.length, pending: list.some((b) => b.status === 'pending') }
  }),
)
function shift(n: number) {
  stripStart.value = addDays(stripStart.value, n * 7)
  date.value = addDays(date.value, n * 7)
}
function goToday() {
  stripStart.value = today()
  date.value = today()
}

// ── таймлайн: соседние часы одного занятия или брони сливаются в один блок ──
interface Seg {
  key: string
  hour: number
  span: number
  state: Slot['state']
  label?: string
  price: number
  peak: boolean
  booking?: Booking
  template?: ClassTemplate
}
const hours = Array.from({ length: CLOSE_HOUR - OPEN_HOUR }, (_, i) => OPEN_HOUR + i)
function segments(hallId: ID): Seg[] {
  const out: Seg[] = []
  for (const s of halls.daySlots(hallId, date.value)) {
    const prev = out[out.length - 1]
    const same = prev && prev.state === s.state && ((s.booking && prev.booking?.id === s.booking.id) || (s.template && prev.template?.id === s.template.id))
    if (same) prev.span += 1
    else out.push({ key: `${hallId}-${s.hour}`, hour: s.hour, span: 1, state: s.state, label: s.label, price: s.price, peak: s.peak, booking: s.booking, template: s.template })
  }
  return out
}
const rows = computed(() => db.halls.map((h) => ({ hall: h, segs: segments(h.id) })))
const dayStats = computed(() => {
  const all = rows.value.flatMap((r) => r.segs)
  const sum = (st: Slot['state'][]) => all.filter((s) => st.includes(s.state)).reduce((n, s) => n + s.span, 0)
  return { classes: sum(['class']), rent: sum(['booked', 'pending']), free: sum(['free']) }
})

const vertical = ref(false)
let mq: MediaQueryList | undefined
const onMq = () => (vertical.value = !mq?.matches)
onMounted(() => {
  mq = window.matchMedia('(min-width: 768px)')
  onMq()
  mq.addEventListener('change', onMq)
})
onBeforeUnmount(() => mq?.removeEventListener('change', onMq))

function segStyle(s: Seg) {
  const place = vertical.value ? { gridRow: `span ${s.span}` } : { gridColumn: `span ${s.span}` }
  if (s.state === 'class' && s.template) {
    const color = schedule.directionById.get(s.template.directionId)?.color ?? 'var(--brand)'
    return { ...place, background: `color-mix(in srgb, ${color} 16%, var(--surface))`, borderLeft: `3px solid ${color}` }
  }
  if (s.state === 'pending') return { ...place, background: 'repeating-linear-gradient(135deg, color-mix(in srgb, var(--sun) 20%, transparent) 0 6px, color-mix(in srgb, var(--sun) 7%, transparent) 6px 12px)' }
  if (s.state === 'past') return { ...place, background: 'repeating-linear-gradient(135deg, var(--line) 0 1px, transparent 1px 7px)' }
  return place
}
const range = (s: Seg) => `${s.hour}:00–${s.hour + s.span}:00`

// ── действия ──
const form = ref<{ open: boolean; preset: { hallId?: ID; date?: ISODate; startHour?: number } }>({ open: false, preset: {} })
const selectedId = ref<ID | null>(null)
const selected = computed(() => db.bookings.find((b) => b.id === selectedId.value) ?? null)
const selectedPayment = computed(() => (selected.value?.paymentId ? db.payments.find((p) => p.id === selected.value?.paymentId) : undefined))

function clickSeg(s: Seg, hallId: ID) {
  if (s.state === 'free') form.value = { open: true, preset: { hallId, date: date.value, startHour: s.hour } }
  else if (s.booking) selectedId.value = s.booking.id
  else if (s.state === 'class') router.push({ name: 'admin-schedule' })
}
function newBooking() {
  form.value = { open: true, preset: { date: date.value < today() ? today() : date.value } }
}
function confirm(b: Booking) {
  halls.confirmBooking(b.id)
  ui.toast('Бронь подтверждена', `${b.customerName} · ${fmtDayHuman(b.date).toLowerCase()}, ${b.startHour}:00–${b.endHour}:00`)
}
function cancel(b: Booking) {
  halls.cancelBooking(b.id)
  ui.toast('Бронь отменена', 'Слот снова свободен, отмена отправлена в Bukza', 'info')
  selectedId.value = null
}
function show(b: Booking) {
  date.value = b.date
  if (b.date < stripStart.value || b.date > addDays(stripStart.value, 13)) stripStart.value = b.date
  selectedId.value = b.id
}

// ── KPI ──
const rent30 = computed(() => {
  const from = new Date(Date.now() - 30 * 86400000).toISOString()
  const list = db.payments.filter((p) => p.purpose === 'rent' && p.status === 'succeeded' && p.createdAt >= from)
  return { sum: list.reduce((s, p) => s + p.amount, 0), count: list.length }
})

// ── таблица ближайших броней ──
const fHall = ref<'all' | ID>('all')
const fStatus = ref<'all' | BookingStatus>('all')
const upcoming = computed(() =>
  db.bookings
    .filter((b) => b.date >= today() && (fHall.value === 'all' || b.hallId === fHall.value) && (fStatus.value === 'all' ? b.status !== 'cancelled' : b.status === fStatus.value))
    .sort((a, b) => a.date.localeCompare(b.date) || a.startHour - b.startHour),
)
</script>

<template>
  <div>
    <PageHead title="Залы и аренда" subtitle="Единый календарь занятости: групповые занятия и аренда в одной сетке. Брони с сайта, из Bukza и от администратора проверяются по одним и тем же слотам — двойных броней не бывает.">
      <button class="btn btn-primary" @click="newBooking"><UiIcon name="plus" :size="17" /> Новая бронь</button>
    </PageHead>

    <div class="m-rail mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4" style="--rail-w: 46%">
      <div class="card card-pad">
        <div class="text-xs font-semibold text-faint">Загрузка залов · 7 дней</div>
        <div class="tabular mt-1.5 font-display text-2xl font-bold">{{ halls.utilization.percent }}%</div>
        <div class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-surface-3"><div class="h-full rounded-full bg-brand" :style="{ width: `${halls.utilization.percent}%` }" /></div>
      </div>
      <div class="card card-pad">
        <div class="text-xs font-semibold text-faint">Часов аренды · 7 дней</div>
        <div class="tabular mt-1.5 font-display text-2xl font-bold">{{ halls.utilization.rentHours }}</div>
        <div class="mt-1 text-xs text-muted">свободно ещё {{ halls.utilization.freeHours }} ч</div>
      </div>
      <div class="card card-pad">
        <div class="text-xs font-semibold text-faint">Выручка аренды · 30 дней</div>
        <div class="tabular mt-1.5 font-display text-2xl font-bold">{{ moneyShort(rent30.sum) }}</div>
        <div class="mt-1 text-xs text-muted">оплаченных броней: {{ rent30.count }}</div>
      </div>
      <div class="card card-pad">
        <div class="text-xs font-semibold text-faint">Ждут подтверждения</div>
        <div class="tabular mt-1.5 font-display text-2xl font-bold" :class="halls.pending.length ? 'text-sun' : ''">{{ halls.pending.length }}</div>
        <div class="mt-1 text-xs text-muted">{{ halls.pending.length ? 'слот удерживается до оплаты' : 'всё разобрано' }}</div>
      </div>
    </div>

    <!-- очередь на подтверждение -->
    <section v-if="halls.pending.length" class="mb-5">
      <div class="mb-2.5 flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <h2 class="font-sans text-base font-bold tracking-normal">Ждут подтверждения</h2>
        <span class="text-xs text-muted">Слот удерживается за клиентом. После онлайн-оплаты бронь подтверждается вебхуком автоматически.</span>
      </div>
      <TransitionGroup name="list" tag="ul" class="m-rail relative grid gap-3 sm:grid-cols-2 xl:grid-cols-3" style="--rail-w: 84%">
        <li v-for="b in halls.pending" :key="b.id" class="card border-sun/30 p-3.5">
          <button class="block w-full text-left" @click="show(b)">
            <div class="flex items-start justify-between gap-2">
              <b class="min-w-0 truncate text-sm">{{ b.customerName }}</b>
              <b class="tabular shrink-0 text-sm">{{ money(b.price) }}</b>
            </div>
            <div class="tabular mt-0.5 text-xs text-muted">{{ fmtDayHuman(b.date) }} · {{ b.startHour }}:00–{{ b.endHour }}:00 · {{ halls.hallById.get(b.hallId)?.name }}</div>
            <div class="mt-0.5 text-xs text-faint">{{ b.purpose }} · {{ SOURCE[b.source] }}</div>
          </button>
          <div class="mt-3 grid grid-cols-2 gap-1.5">
            <button class="btn btn-soft btn-sm" @click="cancel(b)">Отклонить</button>
            <button class="btn btn-solid btn-sm" @click="confirm(b)"><UiIcon name="check" :size="14" :stroke="2.6" /> Подтвердить</button>
          </div>
        </li>
      </TransitionGroup>
    </section>

    <div>
      <!-- календарь дня -->
      <section class="card min-w-0 overflow-hidden">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-line p-3 sm:p-4">
          <div class="flex items-center gap-1">
            <button class="btn btn-soft btn-icon btn-sm" aria-label="Неделя назад" @click="shift(-1)"><UiIcon name="chevron-left" :size="16" /></button>
            <button class="btn btn-soft btn-icon btn-sm" aria-label="Неделя вперёд" @click="shift(1)"><UiIcon name="chevron-right" :size="16" /></button>
            <button class="btn btn-soft btn-sm" :disabled="date === today() && stripStart === today()" @click="goToday">Сегодня</button>
          </div>
          <h2 class="font-sans text-base font-bold tracking-normal">{{ fmtDayHuman(date) }}<span v-if="['Сегодня', 'Завтра', 'Вчера'].includes(fmtDayHuman(date))" class="font-normal text-muted">, {{ fmtDate(date) }}</span></h2>
          <span class="tabular ml-auto text-xs text-muted">занятия {{ dayStats.classes }} ч · аренда {{ dayStats.rent }} ч · свободно {{ dayStats.free }} ч</span>
        </div>
        <div class="scroll-x flex gap-1.5 border-b border-line p-3 sm:px-4">
          <button v-for="d in strip" :key="d.date" class="relative flex h-[54px] min-w-[46px] flex-1 shrink-0 flex-col items-center justify-center rounded-xl border text-[11px] font-semibold transition-colors" :class="date === d.date ? 'border-ink bg-ink text-bg' : 'border-line bg-surface-2 text-muted hover:border-line-strong'" :aria-pressed="date === d.date" @click="date = d.date">
            <span class="uppercase tracking-wider" :class="weekdayOf(d.date) >= 6 && date !== d.date ? 'text-brand-ink' : ''">{{ WEEKDAYS_SHORT[weekdayOf(d.date) - 1] }}</span>
            <span class="tabular text-sm font-bold" :class="date === d.date ? '' : 'text-ink'">{{ Number(d.date.slice(8)) }}</span>
            <i v-if="d.rent" class="absolute right-1.5 top-1.5 h-1.5 w-1.5 rounded-full" :class="d.pending ? 'bg-sun' : 'bg-teal'" :title="d.pending ? 'Есть неподтверждённые брони' : 'Есть аренда'" />
          </button>
        </div>

        <!-- горизонтальный таймлайн (планшет и шире) -->
        <div v-if="!vertical" class="scroll-x p-3 sm:p-4">
          <div class="min-w-[760px]">
            <div class="grid" style="grid-template-columns: 124px minmax(0, 1fr)">
              <div />
              <div class="grid" :style="{ gridTemplateColumns: `repeat(${hours.length}, minmax(0, 1fr))` }">
                <span v-for="h in hours" :key="h" class="tabular pb-1.5 pl-1 text-[11px]" :class="halls.isPeak(date, h) ? 'text-sun' : 'text-faint'">{{ h }}:00</span>
              </div>
            </div>
            <div v-for="r in rows" :key="r.hall.id" class="mt-1.5 grid first:mt-0" style="grid-template-columns: 124px minmax(0, 1fr)">
              <div class="flex items-center gap-2.5 pr-3">
                <span class="h-9 w-1.5 rounded-full" :style="{ background: r.hall.color }" />
                <div class="min-w-0 leading-tight"><b class="block truncate text-sm">{{ r.hall.name }}</b><span class="text-[11.5px] text-faint">{{ r.hall.area }} м² · {{ r.hall.capacity }} чел</span></div>
              </div>
              <div class="grid gap-1" :style="{ gridTemplateColumns: `repeat(${hours.length}, minmax(0, 1fr))` }">
                <button
                  v-for="s in r.segs"
                  :key="s.key"
                  class="group relative h-[78px] overflow-hidden rounded-xl px-2 py-1.5 text-left transition-colors"
                  :class="{
                    'border border-dashed border-line hover:border-brand hover:bg-brand/10': s.state === 'free',
                    'border border-teal/40 bg-teal/15 hover:border-teal': s.state === 'booked',
                    'border border-dashed border-sun/60 hover:border-sun': s.state === 'pending',
                    'cursor-default rounded-xl opacity-60': s.state === 'past',
                    'hover:brightness-110': s.state === 'class',
                  }"
                  :style="segStyle(s)"
                  :disabled="s.state === 'past'"
                  :aria-label="s.state === 'free' ? `${r.hall.name}, ${s.hour}:00 свободно, ${s.price} ₽ в час — забронировать` : `${r.hall.name}, ${range(s)}: ${s.label ?? 'прошло'}`"
                  @click="clickSeg(s, r.hall.id)"
                >
                  <template v-if="s.state === 'free'">
                    <UiIcon name="plus" :size="15" class="text-faint transition-colors group-hover:text-brand-ink" />
                    <span class="tabular absolute bottom-1.5 left-2 text-[11px] font-semibold" :class="s.peak ? 'text-sun' : 'text-muted'">{{ s.price }}</span>
                  </template>
                  <template v-else-if="s.state !== 'past'">
                    <div class="tabular text-[10.5px] font-bold" :class="s.state === 'pending' ? 'text-sun' : s.state === 'booked' ? 'text-teal' : 'text-muted'">{{ s.state === 'class' ? (s.span > 1 ? `${s.template?.start} · занятие` : s.template?.start) : s.span > 1 ? range(s) : `${s.hour}:00` }}</div>
                    <div class="mt-0.5 line-clamp-3 text-[11.5px] font-semibold leading-[1.2]">{{ s.label }}</div>
                    <div v-if="s.state === 'pending' && s.span > 1" class="mt-0.5 text-[10.5px] text-sun">ждёт оплаты</div>
                  </template>
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- вертикальный таймлайн (телефон) -->
        <div v-else class="p-3">
          <div class="grid gap-1.5" style="grid-template-columns: 38px minmax(0, 1fr) minmax(0, 1fr)">
            <div />
            <div v-for="r in rows" :key="r.hall.id" class="flex items-center gap-1.5 pb-1 text-xs font-bold"><i class="dot" :style="{ color: r.hall.color }" />{{ r.hall.name }}</div>
            <div class="grid gap-1" :style="{ gridTemplateRows: `repeat(${hours.length}, 46px)` }">
              <span v-for="h in hours" :key="h" class="tabular pt-0.5 text-[11px]" :class="halls.isPeak(date, h) ? 'text-sun' : 'text-faint'">{{ h }}:00</span>
            </div>
            <div v-for="r in rows" :key="r.hall.id" class="grid gap-1" :style="{ gridTemplateRows: `repeat(${hours.length}, 46px)` }">
              <button
                v-for="s in r.segs"
                :key="s.key"
                class="relative overflow-hidden rounded-xl px-2 py-1 text-left"
                :class="{
                  'border border-dashed border-line active:bg-brand/10': s.state === 'free',
                  'border border-teal/40 bg-teal/15': s.state === 'booked',
                  'border border-dashed border-sun/60': s.state === 'pending',
                  'opacity-60': s.state === 'past',
                }"
                :style="segStyle(s)"
                :disabled="s.state === 'past'"
                :aria-label="s.state === 'free' ? `${r.hall.name}, ${s.hour}:00 свободно — забронировать` : `${r.hall.name}, ${range(s)}: ${s.label ?? 'прошло'}`"
                @click="clickSeg(s, r.hall.id)"
              >
                <template v-if="s.state === 'free'">
                  <span class="flex items-center justify-between"><UiIcon name="plus" :size="14" class="text-faint" /><span class="tabular text-[11px] font-semibold" :class="s.peak ? 'text-sun' : 'text-muted'">{{ s.price }} ₽</span></span>
                </template>
                <template v-else-if="s.state !== 'past'">
                  <div class="tabular text-[10px] font-bold" :class="s.state === 'pending' ? 'text-sun' : s.state === 'booked' ? 'text-teal' : 'text-muted'">{{ s.state === 'class' ? 'занятие' : s.state === 'pending' ? 'ждёт оплаты' : range(s) }}</div>
                  <div class="line-clamp-2 text-[11.5px] font-semibold leading-tight">{{ s.label }}</div>
                </template>
              </button>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-line px-4 py-3 text-xs text-muted">
          <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px] bg-brand" />занятие группы</span>
          <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px] bg-teal" />аренда подтверждена</span>
          <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px] border border-dashed border-sun bg-sun/25" />ждёт оплаты</span>
          <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px] border border-dashed border-line-strong" />свободно, цена за час</span>
          <span class="inline-flex items-center gap-1.5 text-sun">пиковый тариф</span>
        </div>
      </section>

    </div>

    <!-- ближайшие брони -->
    <section class="card mt-5 overflow-hidden">
      <div class="flex flex-wrap items-center gap-x-3 gap-y-2.5 p-4">
        <h2 class="font-sans text-base font-bold tracking-normal">Ближайшие брони</h2>
        <span class="tabular text-xs text-faint">{{ upcoming.length }}</span>
        <div class="scroll-x ml-auto flex max-w-full gap-1.5">
          <button class="chip shrink-0" :class="{ 'chip-active': fHall === 'all' }" @click="fHall = 'all'">Все залы</button>
          <button v-for="h in db.halls" :key="h.id" class="chip shrink-0" :class="{ 'chip-active': fHall === h.id }" @click="fHall = h.id">{{ h.name }}</button>
          <select v-model="fStatus" class="input input-sm w-auto shrink-0 rounded-full" aria-label="Статус брони">
            <option value="all">Активные</option>
            <option value="pending">Ждут оплаты</option>
            <option value="confirmed">Подтверждены</option>
            <option value="cancelled">Отменены</option>
          </select>
        </div>
      </div>
      <ul class="divide-y divide-line border-t border-line md:hidden">
        <li v-for="b in upcoming" :key="b.id">
          <button class="flex w-full items-center gap-3 px-4 py-3 text-left" @click="show(b)">
            <span class="h-9 w-1 shrink-0 rounded-full" :style="{ background: halls.hallById.get(b.hallId)?.color }" />
            <span class="min-w-0 flex-1">
              <span class="block truncate text-sm font-semibold">{{ b.customerName }}</span>
              <span class="tabular block truncate text-xs text-muted">{{ fmtDayHuman(b.date) }} · {{ b.startHour }}:00–{{ b.endHour }}:00 · {{ halls.hallById.get(b.hallId)?.name }}</span>
            </span>
            <span class="shrink-0 text-right">
              <span class="tabular block text-sm font-semibold">{{ money(b.price) }}</span>
              <span class="badge mt-0.5" :class="STATUS[b.status].badge">{{ STATUS[b.status].label }}</span>
            </span>
          </button>
        </li>
        <li v-if="!upcoming.length" class="px-4 py-8 text-center text-sm text-muted">По этим фильтрам броней нет</li>
      </ul>
      <div class="scroll-x hidden border-t border-line md:block">
        <table class="table min-w-[720px]">
          <thead>
            <tr><th>Когда</th><th>Зал</th><th>Клиент</th><th>Источник</th><th class="text-right">Сумма</th><th>Статус</th><th /></tr>
          </thead>
          <tbody>
            <tr v-for="b in upcoming" :key="b.id" class="cursor-pointer" @click="show(b)">
              <td class="tabular whitespace-nowrap"><b>{{ fmtDayHuman(b.date) }}</b><span class="text-muted"> · {{ b.startHour }}:00–{{ b.endHour }}:00</span></td>
              <td class="whitespace-nowrap"><span class="inline-flex items-center gap-1.5"><i class="dot" :style="{ color: halls.hallById.get(b.hallId)?.color }" />{{ halls.hallById.get(b.hallId)?.name }}</span></td>
              <td class="max-w-[240px]"><div class="truncate font-semibold">{{ b.customerName }}</div><div class="truncate text-xs text-muted">{{ b.purpose }}</div></td>
              <td class="whitespace-nowrap text-muted">{{ SOURCE[b.source] }}</td>
              <td class="tabular whitespace-nowrap text-right font-semibold">{{ money(b.price) }}</td>
              <td><span class="badge" :class="STATUS[b.status].badge">{{ STATUS[b.status].label }}</span></td>
              <td class="text-right"><UiIcon name="chevron-right" class="inline text-faint" :size="16" /></td>
            </tr>
            <tr v-if="!upcoming.length"><td colspan="7" class="py-8 text-center text-muted">По этим фильтрам броней нет</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <BookingForm :open="form.open" :preset="form.preset" @close="form.open = false" />

    <UiModal :open="!!selected" size="sm" title="Бронь зала" @close="selectedId = null">
      <div v-if="selected" class="space-y-4">
        <div class="rounded-2xl border border-line bg-surface-2 p-4">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <b class="block text-base">{{ selected.customerName }}</b>
              <span class="tabular text-sm text-muted">{{ selected.phone }}</span>
            </div>
            <span class="badge shrink-0" :class="STATUS[selected.status].badge">{{ STATUS[selected.status].label }}</span>
          </div>
          <div class="divider my-3" />
          <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-[13px]">
            <dt class="text-muted">Зал</dt><dd class="text-right font-semibold">{{ halls.hallById.get(selected.hallId)?.name }} · {{ halls.hallById.get(selected.hallId)?.area }} м²</dd>
            <dt class="text-muted">Когда</dt><dd class="tabular text-right font-semibold">{{ fmtDateShort(selected.date) }}, {{ selected.startHour }}:00–{{ selected.endHour }}:00</dd>
            <dt class="text-muted">Цель</dt><dd class="text-right">{{ selected.purpose }}</dd>
            <dt class="text-muted">Сумма</dt><dd class="tabular text-right font-semibold">{{ money(selected.price) }}</dd>
            <dt class="text-muted">Оплата</dt><dd class="text-right">{{ selectedPayment ? `получена · ${selectedPayment.method === 'cash' ? 'наличные' : selectedPayment.method === 'sbp' ? 'СБП' : 'карта'}` : selected.status === 'confirmed' ? 'на месте / по счёту' : 'не оплачено' }}</dd>
            <dt class="text-muted">Источник</dt><dd class="text-right">{{ SOURCE[selected.source] }}</dd>
            <dt class="text-muted">ID в Bukza</dt><dd class="text-right font-mono text-xs">{{ selected.externalId ?? 'ещё не синхронизировано' }}</dd>
            <dt class="text-muted">Создана</dt><dd class="text-right">{{ fmtAgo(selected.createdAt) }}</dd>
          </dl>
        </div>
        <p v-if="selected.status === 'pending'" class="flex gap-2 rounded-xl bg-sun/10 p-3 text-[13px] text-sun"><UiIcon name="clock" :size="16" class="mt-0.5" /> Слот удерживается. Подтвердите вручную, если клиент оплатит на месте.</p>
      </div>
      <template v-if="selected && selected.status !== 'cancelled'" #footer>
        <button class="btn btn-danger mr-auto" @click="cancel(selected)">Отменить бронь</button>
        <button v-if="selected.status === 'pending'" class="btn btn-primary" @click="confirm(selected)"><UiIcon name="check" :size="16" :stroke="2.6" /> Подтвердить</button>
      </template>
    </UiModal>
  </div>
</template>
