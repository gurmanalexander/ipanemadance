<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { db } from '@/api/db'
import UiIcon from '@/components/UiIcon.vue'
import UiModal from '@/components/UiModal.vue'
import type { ID, ISODate } from '@/domain/types'
import { fmtDayHuman, today } from '@/lib/dates'
import { maskPhone, money, phoneValid } from '@/lib/format'
import { CLOSE_HOUR, LONG_RENT_HOURS, OPEN_HOUR, useHalls } from '@/stores/halls'
import { useUi } from '@/stores/ui'

// Бронь зала администратором (звонок, постоянный арендатор). Занятость проверяется по единому календарю.
const props = defineProps<{ open: boolean; preset?: { hallId?: ID; date?: ISODate; startHour?: number } }>()
const emit = defineEmits<{ close: [] }>()

const halls = useHalls()
const ui = useUi()
const PURPOSES = ['Репетиция', 'Индивидуальный урок', 'Групповое занятие', 'Мастер-класс', 'Фото- или видеосъёмка', 'Частное мероприятие']

const form = reactive({ hallId: 'copa' as ID, date: today(), startHour: 12, endHour: 13, customerName: '', phone: '+7', purpose: PURPOSES[0], confirmed: true })
const touched = ref(false)

watch(
  () => props.open,
  (open) => {
    if (!open) return
    touched.value = false
    const start = props.preset?.startHour ?? 12
    Object.assign(form, { hallId: props.preset?.hallId ?? 'copa', date: props.preset?.date ?? today(), startHour: start, endHour: Math.min(CLOSE_HOUR, start + 1), customerName: '', phone: '+7', purpose: PURPOSES[0], confirmed: true })
  },
  { immediate: true },
)
watch(
  () => form.startHour,
  (s) => {
    if (form.endHour <= s) form.endHour = Math.min(CLOSE_HOUR, s + 1)
  },
)

const startHours = computed(() => Array.from({ length: CLOSE_HOUR - OPEN_HOUR }, (_, i) => OPEN_HOUR + i))
const endHours = computed(() => Array.from({ length: CLOSE_HOUR - form.startHour }, (_, i) => form.startHour + 1 + i))
const free = computed(() => halls.isRangeFree(form.hallId, form.date, form.startHour, form.endHour))
const quote = computed(() => halls.quote(form.hallId, form.date, form.startHour, form.endHour))
const busy = computed(() => {
  const s = halls.daySlots(form.hallId, form.date).find((x) => x.hour >= form.startHour && x.hour < form.endHour && x.state !== 'free')
  if (!s) return ''
  if (s.state === 'past') return 'Это время уже прошло'
  return `${s.hour}:00 занято: ${s.label}${s.state === 'class' ? ' (занятие по расписанию)' : ''}`
})
const errors = computed(() => ({
  name: form.customerName.trim().length < 2 ? 'Укажите, кто арендует' : '',
  phone: phoneValid(form.phone) ? '' : 'Введите номер полностью',
}))

function save() {
  touched.value = true
  if (errors.value.name || errors.value.phone || !free.value) return
  const b = halls.createBooking({ ...form, source: 'admin' })
  if (!b) {
    ui.toast('Слот уже занят', 'Пока вы заполняли форму, время забронировали', 'warn')
    return
  }
  ui.toast(form.confirmed ? 'Бронь создана и подтверждена' : 'Бронь создана', `${b.customerName} · ${fmtDayHuman(b.date).toLowerCase()}, ${b.startHour}:00–${b.endHour}:00 · событие ушло в Bukza`)
  emit('close')
}
</script>

<template>
  <UiModal :open="open" title="Новая бронь" subtitle="Занятость сверяется с расписанием групп и бронями из Bukza — двойная бронь невозможна." @close="emit('close')">
    <form class="grid gap-4" novalidate @submit.prevent="save">
      <div>
        <span class="label">Зал</span>
        <div class="grid grid-cols-2 gap-2">
          <button v-for="h in db.halls" :key="h.id" type="button" class="flex items-center gap-3 rounded-2xl border p-3 text-left transition-colors" :class="form.hallId === h.id ? 'border-brand bg-brand/10' : 'border-line bg-surface-2 hover:border-line-strong'" @click="form.hallId = h.id">
            <span class="h-8 w-1.5 rounded-full" :style="{ background: h.color }" />
            <span class="min-w-0"><b class="block truncate text-sm">{{ h.name }}</b><span class="text-xs text-muted">{{ h.area }} м² · от {{ money(h.pricePerHour) }}/ч</span></span>
          </button>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-[1.3fr_1fr_1fr]">
        <div class="col-span-2 sm:col-span-1">
          <label class="label" for="bf-date">Дата</label>
          <input id="bf-date" v-model="form.date" type="date" :min="today()" class="input tabular" />
        </div>
        <div>
          <label class="label" for="bf-from">С</label>
          <select id="bf-from" v-model.number="form.startHour" class="input tabular"><option v-for="h in startHours" :key="h" :value="h">{{ h }}:00</option></select>
        </div>
        <div>
          <label class="label" for="bf-to">До</label>
          <select id="bf-to" v-model.number="form.endHour" class="input tabular"><option v-for="h in endHours" :key="h" :value="h">{{ h }}:00</option></select>
        </div>
      </div>

      <div v-if="free" class="rounded-2xl border border-line bg-surface-2 p-4">
        <div class="flex items-baseline justify-between gap-3">
          <span class="text-sm text-muted">{{ quote.hours }} ч · {{ fmtDayHuman(form.date).toLowerCase() }}</span>
          <b class="tabular font-display text-lg">{{ money(quote.total) }}</b>
        </div>
        <p v-if="quote.discount" class="mt-1 text-xs text-ok">Скидка 10% за аренду от {{ LONG_RENT_HOURS }} часов: −{{ money(quote.discount) }}</p>
        <p v-else class="mt-1 text-xs text-faint">Вечер будней и выходные — пиковый тариф. От {{ LONG_RENT_HOURS }} часов скидка 10%.</p>
      </div>
      <div v-else class="flex items-start gap-2 rounded-2xl border border-bad/30 bg-bad/10 p-3.5 text-[13px] text-bad" role="alert">
        <UiIcon name="alert" :size="17" class="mt-0.5" /> <span><b>Время недоступно.</b> {{ busy }}</span>
      </div>

      <div class="grid gap-3 sm:grid-cols-2">
        <div>
          <label class="label" for="bf-name">Клиент</label>
          <input id="bf-name" v-model="form.customerName" class="input" placeholder="Имя или название команды" />
          <p v-if="touched && errors.name" class="mt-1.5 text-xs text-bad">{{ errors.name }}</p>
        </div>
        <div>
          <label class="label" for="bf-phone">Телефон</label>
          <input id="bf-phone" :value="form.phone" class="input tabular" inputmode="tel" placeholder="+7 (___) ___-__-__" @input="form.phone = maskPhone(($event.target as HTMLInputElement).value)" />
          <p v-if="touched && errors.phone" class="mt-1.5 text-xs text-bad">{{ errors.phone }}</p>
        </div>
      </div>
      <div>
        <label class="label" for="bf-purpose">Цель</label>
        <select id="bf-purpose" v-model="form.purpose" class="input"><option v-for="p in PURPOSES" :key="p">{{ p }}</option></select>
      </div>
      <label class="flex cursor-pointer items-start gap-2.5 text-sm">
        <input v-model="form.confirmed" type="checkbox" class="mt-0.5 h-4 w-4 accent-[var(--brand)]" />
        <span>Сразу подтвердить <span class="text-muted">— оплата на месте или по счёту. Иначе бронь будет ждать оплаты.</span></span>
      </label>
    </form>
    <template #footer>
      <button class="btn btn-soft" @click="emit('close')">Отмена</button>
      <button class="btn btn-primary" :disabled="!free" @click="save">Забронировать · {{ money(quote.total) }}</button>
    </template>
  </UiModal>
</template>
