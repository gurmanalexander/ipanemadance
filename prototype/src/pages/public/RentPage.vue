<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { STUDIO } from '@/api/catalog'
import { db } from '@/api/db'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'
import type { Booking, ID } from '@/domain/types'
import { addDays, fmtDate, fmtDayHuman, today, WEEKDAYS_SHORT, weekdayOf } from '@/lib/dates'
import { maskPhone, money, nPlural, phoneValid } from '@/lib/format'
import type { Slot } from '@/stores/halls'
import { CLOSE_HOUR, LONG_RENT_DISCOUNT, LONG_RENT_HOURS, OPEN_HOUR, useHalls } from '@/stores/halls'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'

const halls = useHalls()
const auth = useSession()
const ui = useUi()
const route = useRoute()

const HOURS: [string, string, string] = ['час', 'часа', 'часов']
const PURPOSES = ['Индивидуальный урок', 'Репетиция', 'Мастер-класс', 'Тренинг', 'Фото- или видеосъёмка', 'Частное мероприятие', 'Другое']

const now = today()
const hallId = ref<ID>(db.halls.some((h) => h.id === route.query.hall) ? (route.query.hall as ID) : db.halls[0].id)
const date = ref(now)
const hall = computed(() => halls.hallById.get(hallId.value)!)
const dates = computed(() => Array.from({ length: 14 }, (_, i) => addDays(now, i)))
const slots = computed(() => halls.daySlots(hallId.value, date.value))
const freeByDate = computed(() => new Map(dates.value.map((d) => [d, halls.daySlots(hallId.value, d).filter((s) => s.state === 'free').length])))

// выбранный диапазон [from, to)
const range = ref<{ from: number; to: number } | null>(null)
watch([hallId, date], () => (range.value = null))
// если выбранные часы успели занять (например, пришла бронь из Bukza) — сбрасываем выбор
watch(slots, () => {
  if (range.value && !halls.isRangeFree(hallId.value, date.value, range.value.from, range.value.to)) range.value = null
})

function inRange(h: number) {
  return !!range.value && h >= range.value.from && h < range.value.to
}
function clickSlot(s: Slot) {
  if (s.state !== 'free') return
  const h = s.hour
  const r = range.value
  if (!r) {
    range.value = { from: h, to: h + 1 }
    return
  }
  if (r.to - r.from === 1 && r.from === h) {
    range.value = null
    return
  }
  const next = h >= r.to ? { from: r.from, to: h + 1 } : h < r.from ? { from: h, to: r.to } : { from: h, to: h + 1 }
  if (halls.isRangeFree(hallId.value, date.value, next.from, next.to)) range.value = next
  else {
    range.value = { from: h, to: h + 1 }
    ui.toast('Между этими часами зал занят', 'Выбрали новый интервал — аренда должна быть непрерывной', 'info')
  }
}
const quote = computed(() => (range.value ? halls.quote(hallId.value, date.value, range.value.from, range.value.to) : null))

// форма
const form = reactive({ name: auth.me?.name ?? '', phone: auth.me?.phone ?? '+7', purpose: PURPOSES[0] })
watch(
  () => auth.me,
  (me) => {
    if (me && !form.name) {
      form.name = me.name
      form.phone = me.phone
    }
  },
)
const touched = ref(false)
const errors = computed(() => ({
  name: form.name.trim().length < 2 ? 'Укажите имя или название команды' : '',
  phone: phoneValid(form.phone) ? '' : 'Введите номер полностью',
}))

const myIds = ref<ID[]>([])
const myBookings = computed<Booking[]>(() => {
  const mine = auth.clientId ? halls.bookingsOf(auth.clientId).map((b) => b.id) : []
  const ids = new Set([...myIds.value, ...mine])
  return db.bookings.filter((b) => ids.has(b.id) && b.date >= now && b.status !== 'cancelled').sort((a, b) => a.date.localeCompare(b.date) || a.startHour - b.startHour)
})

function submit() {
  touched.value = true
  if (!range.value) {
    ui.toast('Выберите время', 'Нажмите на свободный час в сетке', 'warn')
    return
  }
  if (errors.value.name || errors.value.phone) return
  const booking = halls.createBooking({ hallId: hallId.value, date: date.value, startHour: range.value.from, endHour: range.value.to, customerName: form.name, phone: form.phone, purpose: form.purpose, source: 'site', clientId: auth.clientId ?? undefined })
  if (!booking) {
    range.value = null
    ui.toast('Это время только что заняли', 'Выберите другой интервал', 'warn')
    return
  }
  myIds.value.push(booking.id)
  range.value = null
  touched.value = false
  ui.openCheckout({ kind: 'booking', bookingId: booking.id })
}
function cancel(b: Booking) {
  halls.cancelBooking(b.id)
  ui.toast('Бронь отменена', 'Время снова свободно для записи', 'info')
}

const LEGEND = [
  { cls: 'slot-free', label: 'Свободно' },
  { cls: 'slot-selected', label: 'Ваш выбор' },
  { cls: 'slot-class', label: 'Занятие студии' },
  { cls: 'slot-booked', label: 'Арендовано' },
  { cls: 'slot-pending', label: 'Ожидает оплаты' },
]
const AMENITIES: { icon: IconName; title: string; text: string }[] = [
  { icon: 'eye', title: 'Зеркала и ламинат', text: 'Зеркальные стены и ровное покрытие — удобно и для танцев, и для тренингов.' },
  { icon: 'music', title: 'Звук', text: 'Музыкальное оборудование в каждом зале, подключение со своего устройства.' },
  { icon: 'snowflake', title: 'Вентиляция', text: 'Свежий воздух даже на интенсивной репетиции.' },
  { icon: 'door', title: 'Раздевалки и ресепшен', text: 'Мужская и женская раздевалки, зона ресепшена с диванами, кулер с горячей и холодной водой.' },
]

function slotLabel(s: Slot) {
  if (inRange(s.hour)) return 'выбрано'
  if (s.state === 'class') return s.label ?? 'занятие'
  if (s.state === 'booked') return 'арендовано'
  if (s.state === 'pending') return 'ждёт оплаты'
  if (s.state === 'past') return 'прошло'
  return money(s.price)
}
</script>

<template>
  <div class="container-x py-8 md:py-12">
    <header class="max-w-3xl">
      <p class="eyebrow max-md:hidden">Аренда залов</p>
      <h1 class="h-display text-[clamp(1.75rem,5vw,3.4rem)] md:mt-3">Забронируйте зал онлайн</h1>
      <p class="mt-4 text-[15px] text-muted max-md:hidden sm:text-base">Два просторных светлых зала на {{ STUDIO.address }} — почасово или на постоянной основе. Свободные часы видны сразу: выберите время, оплатите, и зал ваш.</p>
    </header>

    <!-- 1. зал -->
    <section class="mt-6 md:mt-8">
      <h2 class="step"><span>1</span> Зал</h2>
      <div class="mt-4 grid grid-cols-2 gap-2.5 md:gap-3" role="radiogroup" aria-label="Зал">
        <button v-for="h in db.halls" :key="h.id" role="radio" :aria-checked="hallId === h.id" class="card relative flex flex-col gap-4 p-3.5 text-left transition-all sm:flex-row sm:items-center sm:p-5" :class="hallId === h.id ? 'hall-active' : 'hover:border-line-strong'" :style="{ '--c': h.color }" @click="hallId = h.id">
          <div class="relative hidden h-24 w-full shrink-0 place-items-center overflow-hidden rounded-2xl bg-surface-2 sm:grid sm:h-28 sm:w-36" aria-hidden="true">
            <div class="grid h-[72%] place-items-center rounded-xl border-[1.5px] border-dashed" :style="{ width: `${(h.area / 75) * 80}%`, borderColor: h.color, background: `color-mix(in srgb, ${h.color} 14%, transparent)` }">
              <span class="tabular font-display text-base font-extrabold">{{ h.area }} м²</span>
            </div>
          </div>
          <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
              <p class="text-xs font-bold uppercase tracking-widest text-faint">{{ h.subtitle }}</p>
              <span v-if="hallId === h.id" class="badge badge-brand"><UiIcon name="check" :size="12" :stroke="3" /><span class="max-sm:hidden"> выбран</span></span>
            </div>
            <h3 class="mt-1 text-lg font-extrabold sm:text-xl">{{ h.name }}</h3>
            <p class="mt-1 text-[13px] text-muted sm:hidden">{{ h.area }} м² · до {{ h.capacity }} чел.</p>
            <p class="mt-1.5 text-[13px] text-muted max-sm:hidden">до {{ h.capacity }} человек · {{ h.features.join(' · ').toLowerCase() }}</p>
            <p class="mt-2.5 text-sm max-sm:hidden"><b>{{ money(h.pricePerHour) }}</b><span class="text-muted">/час днём · </span><b>{{ money(h.peakPricePerHour) }}</b><span class="text-muted">/час вечером и в выходные</span></p>
            <p class="mt-1.5 text-[13px] sm:hidden"><b>от {{ money(h.pricePerHour) }}</b><span class="text-muted">/час</span></p>
          </div>
        </button>
      </div>
    </section>

    <!-- 2. дата -->
    <section class="mt-6 md:mt-8">
      <h2 class="step"><span>2</span> Дата</h2>
      <div class="scroll-x -mx-4 mt-4 px-4 md:mx-0 md:px-0">
        <div class="flex w-max gap-2" role="radiogroup" aria-label="Дата">
          <button
            v-for="d in dates"
            :key="d"
            role="radio"
            :aria-checked="date === d"
            class="flex w-[68px] shrink-0 flex-col items-center rounded-2xl border py-2.5 transition-all"
            :class="date === d ? 'border-transparent bg-ink text-bg' : 'border-line bg-surface hover:border-line-strong'"
            @click="date = d"
          >
            <span class="text-[11px] font-bold uppercase" :class="[d === now ? 'text-[10px] tracking-normal' : 'tracking-wider', date === d ? '' : weekdayOf(d) >= 6 ? 'text-brand-ink' : 'text-faint']">{{ d === now ? 'сегодня' : WEEKDAYS_SHORT[weekdayOf(d) - 1] }}</span>
            <span class="tabular mt-0.5 font-display text-lg font-bold leading-tight">{{ Number(d.slice(8)) }}</span>
            <span class="mt-0.5 text-[10.5px] font-semibold" :class="date === d ? 'opacity-70' : freeByDate.get(d) ? 'text-ok' : 'text-faint'">{{ freeByDate.get(d) ? `${freeByDate.get(d)} ч` : 'занято' }}</span>
          </button>
        </div>
      </div>
    </section>

    <!-- 3. время + оформление -->
    <section class="mt-8 grid gap-6 lg:grid-cols-[1.35fr_1fr] lg:items-start">
      <div>
        <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
          <h2 class="step"><span>3</span> Время</h2>
          <p class="text-sm text-muted">{{ fmtDayHuman(date) }}{{ date === now || date === addDays(now, 1) ? `, ${fmtDate(date)}` : '' }} · зал «{{ hall.name }}» · {{ OPEN_HOUR }}:00–{{ CLOSE_HOUR }}:00</p>
        </div>
        <div class="mt-4 grid grid-cols-3 gap-2 sm:grid-cols-4 xl:grid-cols-5">
          <button
            v-for="s in slots"
            :key="s.hour"
            class="slot"
            :class="[inRange(s.hour) ? 'slot-selected' : `slot-${s.state}`]"
            :disabled="s.state !== 'free'"
            :aria-pressed="inRange(s.hour)"
            :aria-label="`${s.hour}:00–${s.hour + 1}:00, ${slotLabel(s)}`"
            @click="clickSlot(s)"
          >
            <span class="flex items-center justify-between gap-1">
              <b class="tabular font-display text-[15px]">{{ s.hour }}:00</b>
              <span v-if="s.peak && s.state === 'free' && !inRange(s.hour)" class="text-[9.5px] font-bold uppercase tracking-wider text-sun">пик</span>
              <UiIcon v-else-if="inRange(s.hour)" name="check" :size="14" :stroke="3" />
            </span>
            <span class="mt-1 block truncate text-[11.5px] font-semibold opacity-80">{{ slotLabel(s) }}</span>
          </button>
        </div>
        <ul class="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-xs text-muted">
          <li v-for="l in LEGEND" :key="l.label" class="inline-flex items-center gap-1.5"><i class="slot-key" :class="l.cls" />{{ l.label }}</li>
        </ul>
        <p class="mt-4 flex gap-2.5 rounded-2xl border border-line bg-surface p-4 text-[13px] leading-relaxed text-muted">
          <UiIcon name="swap" class="mt-0.5 text-brand-ink" :size="17" />
          <span>Календарь единый: групповые занятия студии и аренда занимают одни и те же слоты, двойная бронь невозможна. Занятость синхронизируется с Bukza в обе стороны.</span>
        </p>
      </div>

      <form class="card p-5 sm:p-6 lg:sticky lg:top-24" novalidate @submit.prevent="submit">
        <h2 class="text-lg font-bold">Ваша бронь</h2>
        <div v-if="range && quote" class="mt-4 rounded-2xl border border-line bg-surface-2 p-4">
          <div class="flex items-baseline justify-between gap-3">
            <b class="tabular font-display text-xl">{{ range.from }}:00–{{ range.to }}:00</b>
            <span class="text-sm text-muted">{{ nPlural(quote.hours, HOURS) }}</span>
          </div>
          <p class="mt-1 text-[13px] text-muted">{{ fmtDayHuman(date) }}, {{ fmtDate(date) }} · зал «{{ hall.name }}», {{ hall.area }} м²</p>
          <dl class="mt-3 space-y-1.5 border-t border-line pt-3 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Аренда</dt><dd class="tabular">{{ money(quote.base) }}</dd></div>
            <div v-if="quote.discount" class="flex justify-between text-ok"><dt>Скидка {{ LONG_RENT_DISCOUNT * 100 }}% от {{ LONG_RENT_HOURS }} часов</dt><dd class="tabular">−{{ money(quote.discount) }}</dd></div>
            <div class="flex items-baseline justify-between pt-1"><dt class="font-semibold">Итого</dt><dd class="tabular font-display text-xl font-extrabold">{{ money(quote.total) }}</dd></div>
          </dl>
          <p v-if="!quote.discount && quote.hours === LONG_RENT_HOURS - 1" class="mt-2.5 text-xs text-sun">Добавьте ещё час — и получите скидку {{ LONG_RENT_DISCOUNT * 100 }}% на всю бронь</p>
        </div>
        <div v-else class="mt-4 rounded-2xl border border-dashed border-line-strong p-5 text-center text-sm text-muted">
          <UiIcon name="clock" :size="22" class="mx-auto text-faint" />
          <p class="mt-2">Нажмите на свободный час, затем на последний час аренды — выберется весь интервал.</p>
        </div>

        <div class="mt-5 space-y-4">
          <div>
            <label class="label" for="rent-name">Имя или название команды</label>
            <input id="rent-name" v-model="form.name" class="input" autocomplete="name" placeholder="Например, Студия «Импульс»" />
            <p v-if="touched && errors.name" class="mt-1.5 text-xs text-bad">{{ errors.name }}</p>
          </div>
          <div>
            <label class="label" for="rent-phone">Телефон</label>
            <input id="rent-phone" :value="form.phone" class="input tabular" inputmode="tel" autocomplete="tel" placeholder="+7 (___) ___-__-__" @input="form.phone = maskPhone(($event.target as HTMLInputElement).value)" />
            <p v-if="touched && errors.phone" class="mt-1.5 text-xs text-bad">{{ errors.phone }}</p>
          </div>
          <div>
            <label class="label" for="rent-purpose">Что планируете</label>
            <select id="rent-purpose" v-model="form.purpose" class="input">
              <option v-for="p in PURPOSES" :key="p">{{ p }}</option>
            </select>
          </div>
        </div>
        <button class="btn btn-primary btn-lg mt-5 w-full" :disabled="!range">{{ quote ? `Забронировать и оплатить · ${money(quote.total)}` : 'Выберите время' }}</button>
        <p class="mt-3 text-center text-xs text-faint">Бесплатная отмена за 24 часа. До оплаты время удерживается за вами.</p>
      </form>
    </section>

    <!-- мои брони -->
    <section v-if="myBookings.length" class="mt-10">
      <h2 class="text-xl font-bold sm:text-2xl">Ваши брони</h2>
      <div class="mt-4 grid gap-3 md:grid-cols-2">
        <article v-for="b in myBookings" :key="b.id" class="card flex flex-wrap items-center gap-x-4 gap-y-3 p-4">
          <div class="min-w-0 flex-1 basis-48">
            <div class="flex flex-wrap items-center gap-2">
              <b class="tabular">{{ fmtDayHuman(b.date) }}, {{ b.startHour }}:00–{{ b.endHour }}:00</b>
              <span class="badge" :class="b.status === 'confirmed' ? 'badge-ok' : 'badge-warn'">{{ b.status === 'confirmed' ? 'оплачено' : 'ожидает оплаты' }}</span>
            </div>
            <p class="mt-1 text-[13px] text-muted">Зал «{{ halls.hallById.get(b.hallId)?.name }}» · {{ b.purpose }} · {{ money(b.price) }}</p>
          </div>
          <div class="flex gap-2">
            <button v-if="b.status === 'pending'" class="btn btn-primary btn-sm" @click="ui.openCheckout({ kind: 'booking', bookingId: b.id })">Оплатить</button>
            <button class="btn btn-soft btn-sm" @click="cancel(b)">Отменить</button>
          </div>
        </article>
      </div>
    </section>

    <!-- оснащение и дорога -->
    <section class="mt-9 md:mt-16">
      <h2 class="text-2xl font-extrabold sm:text-3xl">Что есть в залах</h2>
      <div class="m-rail mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" style="--rail-w: 62%">
        <div v-for="a in AMENITIES" :key="a.title" class="card p-5">
          <span class="grid h-10 w-10 place-items-center rounded-xl bg-surface-2 text-brand-ink"><UiIcon :name="a.icon" :size="19" /></span>
          <h3 class="mt-4 font-sans text-[15px] font-bold tracking-normal">{{ a.title }}</h3>
          <p class="mt-1.5 text-[13px] leading-relaxed text-muted">{{ a.text }}</p>
        </div>
      </div>
    </section>

    <section class="mt-6 grid gap-3 md:grid-cols-[1.2fr_1fr]">
      <div class="card p-6">
        <h2 class="text-xl font-bold">Как добраться</h2>
        <p class="mt-2 text-[15px] text-muted">{{ STUDIO.city }}, {{ STUDIO.address }} — в самом центре города.</p>
        <ul class="mt-4 space-y-2.5">
          <li v-for="m in STUDIO.metro" :key="m" class="flex items-center gap-3 text-[15px] font-semibold"><span class="grid h-8 w-8 place-items-center rounded-full bg-sky/15 text-xs font-extrabold text-sky">М</span>{{ m }}</li>
        </ul>
        <a :href="STUDIO.mapUrl" target="_blank" rel="noopener" class="btn btn-soft mt-5"><UiIcon name="pin" :size="16" /> Построить маршрут</a>
      </div>
      <div class="card flex flex-col p-6">
        <h2 class="text-xl font-bold">Постоянная аренда</h2>
        <p class="mt-2 flex-1 text-[15px] text-muted">Ведёте свои группы или репетируете каждую неделю? Закрепим за вами время на постоянной основе и обсудим условия.</p>
        <button class="btn btn-soft mt-5 self-start" @click="ui.openTrial({ interest: 'rent', note: 'Постоянная аренда' })">Обсудить условия</button>
      </div>
    </section>
  </div>
</template>

<style scoped>
.step {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 20px;
  font-weight: 700;
}
.step span {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 999px;
  background: var(--surface-2);
  border: 1px solid var(--line);
  font-size: 12px;
  color: var(--muted);
}
.hall-active {
  border-color: color-mix(in srgb, var(--c) 70%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--c) 16%, transparent);
}
.slot {
  min-width: 0;
  padding: 11px 12px;
  border-radius: 16px;
  border: 1px solid var(--line);
  text-align: left;
  transition: transform 0.12s, border-color 0.12s, background 0.12s;
}
.slot-free {
  background: var(--surface);
  color: var(--text);
}
.slot-free:hover {
  border-color: var(--brand);
  transform: translateY(-1px);
}
.slot-selected {
  background: linear-gradient(135deg, var(--brand), var(--coral));
  border-color: transparent;
  color: #fff;
}
.slot-class {
  background: repeating-linear-gradient(135deg, var(--surface-2) 0 6px, transparent 6px 12px);
  color: var(--faint);
}
.slot-booked {
  background: var(--surface-2);
  color: var(--faint);
}
.slot-pending {
  background: color-mix(in srgb, var(--warn) 12%, transparent);
  border-color: color-mix(in srgb, var(--warn) 35%, transparent);
  color: var(--warn);
}
.slot-past {
  background: transparent;
  border-style: dashed;
  color: var(--faint);
  opacity: 0.6;
}
.slot-key {
  width: 14px;
  height: 14px;
  border-radius: 5px;
  border: 1px solid var(--line-strong);
  padding: 0;
}
</style>
