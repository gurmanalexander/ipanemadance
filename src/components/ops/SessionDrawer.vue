<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { db } from '@/api/db'
import { LEVELS } from '@/api/catalog'
import PairBalance from '@/components/PairBalance.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import UiModal from '@/components/UiModal.vue'
import type { ClassTemplate, Enrollment, ID } from '@/domain/types'
import { fmtDayHuman, minToTime, today } from '@/lib/dates'
import { nPlural, VISITS } from '@/lib/format'
import { useBilling } from '@/stores/billing'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

// Карточка конкретного занятия: состав группы, баланс пар, отметка посещаемости, запись ученика.
const props = defineProps<{ sessionKey: string | null }>()
const emit = defineEmits<{ close: []; edit: [tpl: ClassTemplate] }>()

const schedule = useSchedule()
const billing = useBilling()
const ui = useUi()

const session = computed(() => (props.sessionKey ? schedule.sessionByKey(props.sessionKey) : null))
const people = computed(() => (session.value ? schedule.clientsOf(session.value) : []))
const attended = computed(() => people.value.filter((p) => p.status === 'attended').length)
const missed = computed(() => people.value.filter((p) => p.status === 'missed').length)
const canMark = computed(() => !!session.value && session.value.date <= today())
const billable = computed(() => session.value?.template.kind === 'class')

const query = ref('')
const confirmDelete = ref(false)
watch(
  () => props.sessionKey,
  () => {
    query.value = ''
    confirmDelete.value = false
  },
)

const found = computed(() => {
  const q = query.value.trim().toLowerCase()
  if (q.length < 2 || !session.value) return []
  const inGroup = new Set(session.value.enrollments.map((e) => e.clientId))
  const digits = q.replace(/\D/g, '')
  return db.clients.filter((c) => !inGroup.has(c.id) && (c.name.toLowerCase().includes(q) || (digits.length >= 3 && c.phone.replace(/\D/g, '').includes(digits)))).slice(0, 5)
})

function subInfo(clientId: ID) {
  const s = billing.currentSub(clientId)
  if (!s) return { text: 'нет абонемента', tone: 'text-bad' }
  if (s.status === 'frozen') return { text: `${billing.plan(s.planId).title} · заморожен`, tone: 'text-warn' }
  const pending = s.status === 'pending' ? ' · активируется визитом' : ''
  return { text: `осталось ${nPlural(s.visitsLeft, VISITS)} из ${s.visitsTotal}${pending}`, tone: s.visitsLeft <= 1 ? 'text-sun' : 'text-muted' }
}

function mark(e: Enrollment, status: 'attended' | 'missed' | 'booked') {
  const res = schedule.setAttendance(e.id, status)
  if (!res.ok) ui.toast('Посещение отмечено без списания', res.message, 'warn')
  else if (status === 'attended' && billable.value) {
    const left = billing.currentSub(e.clientId)?.visitsLeft ?? 0
    ui.toast('Посещение отмечено', left ? `С абонемента списано занятие, осталось ${left}` : 'Списано последнее занятие — предложите продление', left ? 'ok' : 'warn')
  }
}
function add(clientId: ID, name: string) {
  if (!session.value) return
  const res = schedule.enroll(clientId, session.value.key, { byAdmin: true })
  if (res.ok) {
    ui.toast('Ученик записан', `${name} → ${session.value.template.title}`)
    query.value = ''
  } else ui.toast('Не получилось записать', res.message, 'warn')
}
function unbook(e: Enrollment) {
  schedule.cancelEnrollment(e.id)
  ui.toast('Запись отменена', 'Место в группе освободилось', 'info')
}
function remove() {
  if (!session.value) return
  if (!confirmDelete.value) {
    confirmDelete.value = true
    return
  }
  const title = session.value.template.title
  schedule.removeTemplate(session.value.template.id)
  ui.toast('Занятие удалено из сетки', `«${title}»: будущие записи отменены, слот освобождён`, 'info')
  emit('close')
}
</script>

<template>
  <UiModal :open="!!session" side="right" size="lg" title="Занятие" @close="emit('close')">
    <template v-if="session" #header>
      <p class="eyebrow" :style="{ color: session.direction.color }">{{ fmtDayHuman(session.date) }} · {{ session.time }}–{{ minToTime(session.endMin) }}</p>
      <h3 class="mt-2 text-xl font-bold">{{ session.template.title }}</h3>
      <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-muted">
        <span class="inline-flex items-center gap-1.5"><UiIcon name="door" :size="15" /> {{ session.hall.name }}</span>
        <span class="inline-flex items-center gap-1.5">
          <span class="flex -space-x-1.5"><UiAvatar v-for="t in session.teachers" :key="t.id" :name="t.name" :hue="t.hue" :size="20" ring /></span>
          {{ session.teachers.map((t) => t.name).join(' и ') }}
        </span>
        <span class="badge">{{ session.template.kind === 'party' ? 'Вечеринка' : session.template.kind === 'practice' ? 'Практика' : LEVELS[session.template.level].label }}</span>
        <span v-if="session.isLive" class="badge badge-bad"><i class="dot dot-live" style="width: 6px; height: 6px" /> идёт сейчас</span>
        <span v-if="session.template.newIntake" class="badge badge-brand">набор</span>
      </div>
    </template>

    <div v-if="session" class="space-y-5">
      <div class="grid grid-cols-3 gap-2">
        <div class="rounded-2xl border border-line bg-surface-2 p-3">
          <div class="text-[11.5px] font-semibold text-faint">Записано</div>
          <div class="tabular mt-1 font-display text-xl font-bold">{{ session.booked }}<span class="text-sm font-semibold text-faint"> / {{ session.template.capacity }}</span></div>
        </div>
        <div class="rounded-2xl border border-line bg-surface-2 p-3">
          <div class="text-[11.5px] font-semibold text-faint">Пришли</div>
          <div class="tabular mt-1 font-display text-xl font-bold text-ok">{{ attended }}</div>
          <div v-if="missed" class="tabular text-[11.5px] text-faint">не пришли: {{ missed }}</div>
        </div>
        <div class="rounded-2xl border border-line bg-surface-2 p-3">
          <div class="text-[11.5px] font-semibold text-faint">Свободно</div>
          <div class="tabular mt-1 font-display text-xl font-bold" :class="session.free <= 3 ? 'text-sun' : ''">{{ session.free }}</div>
        </div>
      </div>

      <PairBalance v-if="billable" :leaders="session.leaders" :followers="session.followers" :capacity="session.template.capacity" :solo="session.direction.solo" />
      <p v-else class="flex gap-2 rounded-xl bg-sky/10 p-3 text-[13px] text-sky"><UiIcon name="info" :size="16" class="mt-0.5" /> Вход по абонементу свободный — посещение не списывает занятие.</p>

      <!-- запись ученика администратором -->
      <div v-if="!session.isPast">
        <label class="label" for="sd-add">Добавить ученика</label>
        <div class="relative">
          <UiIcon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-faint" :size="16" />
          <input id="sd-add" v-model="query" class="input pl-10" placeholder="Имя или телефон — от двух символов" autocomplete="off" />
        </div>
        <ul v-if="found.length" class="mt-2 overflow-hidden rounded-2xl border border-line">
          <li v-for="c in found" :key="c.id" class="flex items-center gap-3 border-b border-line bg-surface-2 px-3 py-2.5 last:border-b-0">
            <UiAvatar :name="c.name" :size="30" />
            <div class="min-w-0 flex-1">
              <div class="truncate text-sm font-semibold">{{ c.name }}</div>
              <div class="text-xs" :class="subInfo(c.id).tone">{{ c.role === 'leader' ? 'партнёр' : 'партнёрша' }} · {{ subInfo(c.id).text }}</div>
            </div>
            <button class="btn btn-soft btn-sm" :disabled="session.free <= 0" @click="add(c.id, c.name)"><UiIcon name="plus" :size="14" /> Записать</button>
          </li>
        </ul>
        <p v-else-if="query.trim().length >= 2" class="mt-2 text-[13px] text-faint">Никого не нашли — проверьте имя или заведите клиента в разделе «Клиенты».</p>
      </div>

      <div>
        <div class="mb-2 flex flex-col gap-0.5 sm:flex-row sm:items-baseline sm:justify-between sm:gap-3">
          <h4 class="font-sans text-sm font-bold tracking-normal">Состав группы</h4>
          <span class="text-xs text-faint">{{ canMark ? 'Отметка посещения списывает занятие с абонемента' : 'Отметка откроется в день занятия' }}</span>
        </div>
        <p v-if="!people.length" class="rounded-2xl border border-dashed border-line p-6 text-center text-sm text-muted">Пока никто не записался.</p>
        <ul v-else class="divide-y divide-line overflow-hidden rounded-2xl border border-line">
          <li v-for="p in people" :key="p.id" class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2.5">
            <UiAvatar :name="p.client.name" :size="32" />
            <div class="min-w-0 flex-1 basis-40">
              <div class="flex items-center gap-2">
                <span class="truncate text-sm font-semibold">{{ p.client.name }}</span>
                <i class="dot shrink-0" :class="p.client.role === 'leader' ? 'text-sky' : 'text-brand'" style="width: 6px; height: 6px" :title="p.client.role === 'leader' ? 'партнёр' : 'партнёрша'" />
              </div>
              <div class="text-xs" :class="subInfo(p.clientId).tone">{{ p.client.role === 'leader' ? 'партнёр' : 'партнёрша' }} · {{ subInfo(p.clientId).text }}</div>
            </div>
            <div v-if="canMark" class="flex items-center gap-1">
              <button class="btn btn-sm" :class="p.status === 'attended' ? 'bg-ok/15 text-ok border-ok/30' : 'btn-soft'" :aria-pressed="p.status === 'attended'" @click="mark(p, 'attended')"><UiIcon name="check" :size="14" :stroke="2.6" /> Пришёл</button>
              <button class="btn btn-sm" :class="p.status === 'missed' ? 'bg-bad/15 text-bad border-bad/30' : 'btn-soft'" :aria-pressed="p.status === 'missed'" @click="mark(p, 'missed')">Не пришёл</button>
              <button v-if="p.status !== 'booked'" class="btn btn-ghost btn-icon btn-sm text-muted" title="Сбросить отметку" aria-label="Сбросить отметку" @click="mark(p, 'booked')"><UiIcon name="refresh" :size="14" /></button>
            </div>
            <button v-else class="btn btn-ghost btn-sm text-muted" @click="unbook(p)">Отменить запись</button>
          </li>
        </ul>
      </div>
    </div>

    <template v-if="session" #footer>
      <button class="btn btn-danger flex-1 sm:mr-auto sm:flex-none" @click="remove"><UiIcon name="trash" :size="16" /> {{ confirmDelete ? 'Точно удалить?' : 'Удалить из сетки' }}</button>
      <button class="btn btn-soft flex-1 sm:flex-none" @click="emit('edit', session.template)"><UiIcon name="edit" :size="16" /> Изменить</button>
    </template>
  </UiModal>
</template>
