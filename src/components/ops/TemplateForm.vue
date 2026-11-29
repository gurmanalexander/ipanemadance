<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { db } from '@/api/db'
import { LEVELS } from '@/api/catalog'
import UiIcon from '@/components/UiIcon.vue'
import UiModal from '@/components/UiModal.vue'
import type { ClassTemplate, ID, Level } from '@/domain/types'
import { minToTime, timeToMin, WEEKDAYS_LONG } from '@/lib/dates'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

// Форма шаблона занятия с живой проверкой конфликтов: зал, преподаватели, пересечение с арендой.
type Draft = Omit<ClassTemplate, 'id'> & { id?: ID }
const props = defineProps<{ open: boolean; template?: ClassTemplate | null; preset?: Partial<Draft> }>()
const emit = defineEmits<{ close: []; saved: [tpl: ClassTemplate] }>()

const schedule = useSchedule()
const ui = useUi()

const KINDS: { id: ClassTemplate['kind']; label: string }[] = [
  { id: 'class', label: 'Занятие' },
  { id: 'practice', label: 'Практика' },
  { id: 'party', label: 'Вечеринка' },
]
const DURATIONS = [45, 60, 90, 120, 150]

const blank = (): Draft => ({ directionId: 'zouk', title: '', level: 'beginner', teacherIds: [], hallId: 'copa', weekday: 1, start: '19:00', duration: 60, capacity: 22, kind: 'class', newIntake: false })
const draft = reactive<Draft>(blank())
const touched = ref(false)

watch(
  () => props.open,
  (open) => {
    if (!open) return
    touched.value = false
    Object.assign(draft, blank(), props.preset ?? {}, props.template ? { ...props.template, teacherIds: [...props.template.teacherIds] } : { id: undefined })
  },
  { immediate: true },
)

const isEdit = computed(() => !!draft.id)
const direction = computed(() => schedule.directionById.get(draft.directionId))
const validTime = computed(() => /^\d{2}:\d{2}$/.test(draft.start))
const endTime = computed(() => (validTime.value ? minToTime(timeToMin(draft.start) + draft.duration) : '—'))

function toggleTeacher(id: ID) {
  const i = draft.teacherIds.indexOf(id)
  if (i >= 0) draft.teacherIds.splice(i, 1)
  else draft.teacherIds.push(id)
}
function setHall(id: ID) {
  draft.hallId = id
  if (!isEdit.value && draft.kind !== 'party') draft.capacity = id === 'copa' ? 22 : 16
}
// сначала преподаватели выбранного направления, затем остальные
const teachers = computed(() => [...db.teachers].sort((a, b) => Number(b.directionIds.includes(draft.directionId)) - Number(a.directionIds.includes(draft.directionId))))

const conflicts = computed(() => (validTime.value ? schedule.conflictsFor(draft) : []))
const hard = computed(() => conflicts.value.filter((c) => !c.startsWith('Аренда')))
const soft = computed(() => conflicts.value.filter((c) => c.startsWith('Аренда')))
const errors = computed(() => ({
  title: draft.title.trim().length < 3 ? 'Дайте занятию название' : '',
  teachers: draft.teacherIds.length ? '' : 'Выберите хотя бы одного преподавателя',
  time: validTime.value ? '' : 'Укажите время начала',
  capacity: draft.capacity > 0 ? '' : 'Вместимость должна быть больше нуля',
}))
const canSave = computed(() => !Object.values(errors.value).some(Boolean) && hard.value.length === 0)

function suggestTitle() {
  if (draft.title.trim() || !direction.value) return
  draft.title = draft.kind === 'class' ? `${direction.value.title} · ${LEVELS[draft.level].label.toLowerCase()}` : draft.kind === 'party' ? 'Вечеринка' : `Практика · ${direction.value.title}`
}
function save() {
  touched.value = true
  if (!canSave.value) return
  const tpl = schedule.saveTemplate({ ...draft, title: draft.title.trim(), teacherIds: [...draft.teacherIds] })
  ui.toast(isEdit.value ? 'Занятие обновлено' : 'Занятие добавлено в сетку', 'Событие schedule.changed отправлено в Bukza — слот зала заблокирован для аренды')
  emit('saved', tpl)
  emit('close')
}
</script>

<template>
  <UiModal :open="open" size="lg" :title="isEdit ? 'Изменить занятие' : 'Новое занятие в сетке'" subtitle="Шаблон повторяется каждую неделю. Конфликты проверяются сразу, пока вы заполняете форму." @close="emit('close')">
    <form class="grid gap-4" novalidate @submit.prevent="save">
      <div class="grid gap-4 sm:grid-cols-2">
        <div>
          <label class="label" for="tf-dir">Направление</label>
          <select id="tf-dir" v-model="draft.directionId" class="input">
            <option v-for="d in db.directions" :key="d.id" :value="d.id">{{ d.title }}</option>
          </select>
        </div>
        <div>
          <span class="label">Формат</span>
          <div class="grid grid-cols-3 gap-1 rounded-[14px] border border-line bg-surface-2 p-1">
            <button v-for="k in KINDS" :key="k.id" type="button" class="h-9 rounded-[10px] text-[13px] font-semibold transition-colors" :class="draft.kind === k.id ? 'bg-ink text-bg' : 'text-muted hover:text-ink'" @click="draft.kind = k.id">{{ k.label }}</button>
          </div>
        </div>
      </div>

      <div>
        <label class="label" for="tf-title">Название</label>
        <input id="tf-title" v-model="draft.title" class="input" placeholder="Например, Zouk · с нуля" @focus="suggestTitle" />
        <p v-if="touched && errors.title" class="mt-1.5 text-xs text-bad">{{ errors.title }}</p>
      </div>

      <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="col-span-2">
          <label class="label" for="tf-level">Уровень</label>
          <select id="tf-level" v-model="draft.level" class="input">
            <option v-for="(l, key) in LEVELS" :key="key" :value="key as Level">{{ l.label }}</option>
          </select>
        </div>
        <div class="col-span-2">
          <label class="label" for="tf-day">День недели</label>
          <select id="tf-day" v-model.number="draft.weekday" class="input">
            <option v-for="(d, i) in WEEKDAYS_LONG" :key="d" :value="i + 1">{{ d }}</option>
          </select>
        </div>
        <div>
          <label class="label" for="tf-start">Начало</label>
          <input id="tf-start" v-model="draft.start" type="time" step="300" class="input tabular" />
        </div>
        <div>
          <label class="label" for="tf-dur">Длительность</label>
          <select id="tf-dur" v-model.number="draft.duration" class="input">
            <option v-for="d in DURATIONS" :key="d" :value="d">{{ d }} мин</option>
          </select>
        </div>
        <div>
          <span class="label">Окончание</span>
          <div class="input tabular flex items-center text-muted">{{ endTime }}</div>
        </div>
        <div>
          <label class="label" for="tf-cap">Мест</label>
          <input id="tf-cap" v-model.number="draft.capacity" type="number" min="1" max="120" class="input tabular" />
        </div>
      </div>

      <div>
        <span class="label">Зал</span>
        <div class="grid grid-cols-2 gap-2">
          <button v-for="h in db.halls" :key="h.id" type="button" class="flex items-center gap-3 rounded-2xl border p-3 text-left transition-colors" :class="draft.hallId === h.id ? 'border-brand bg-brand/10' : 'border-line bg-surface-2 hover:border-line-strong'" @click="setHall(h.id)">
            <span class="h-8 w-1.5 rounded-full" :style="{ background: h.color }" />
            <span class="min-w-0"><b class="block truncate text-sm">{{ h.name }}</b><span class="text-xs text-muted">{{ h.area }} м² · до {{ h.capacity }} чел</span></span>
          </button>
        </div>
      </div>

      <div>
        <span class="label">Преподаватели</span>
        <div class="flex flex-wrap gap-1.5">
          <button v-for="t in teachers" :key="t.id" type="button" class="chip" :class="{ 'chip-active': draft.teacherIds.includes(t.id), 'opacity-60': !t.directionIds.includes(draft.directionId) && !draft.teacherIds.includes(t.id) }" :aria-pressed="draft.teacherIds.includes(t.id)" @click="toggleTeacher(t.id)">
            <UiIcon v-if="draft.teacherIds.includes(t.id)" name="check" :size="13" :stroke="3" />{{ t.name }}
          </button>
        </div>
        <p v-if="touched && errors.teachers" class="mt-1.5 text-xs text-bad">{{ errors.teachers }}</p>
      </div>

      <label class="flex cursor-pointer items-center gap-2.5 text-sm">
        <input v-model="draft.newIntake" type="checkbox" class="h-4 w-4 accent-[var(--brand)]" />
        Идёт набор — показывать на сайте в блоке «Новые наборы»
      </label>

      <!-- живая проверка конфликтов -->
      <div v-if="hard.length" class="rounded-2xl border border-bad/30 bg-bad/10 p-3.5" role="alert">
        <div class="flex items-center gap-2 text-sm font-bold text-bad"><UiIcon name="alert" :size="17" /> Конфликт в сетке — сохранить нельзя</div>
        <ul class="mt-2 space-y-1 text-[13px]">
          <li v-for="c in hard" :key="c" class="flex gap-2"><i class="dot mt-1.5 text-bad" style="width: 5px; height: 5px" />{{ c }}</li>
        </ul>
      </div>
      <div v-if="soft.length" class="rounded-2xl border border-warn/30 bg-warn/10 p-3.5">
        <div class="flex items-center gap-2 text-sm font-bold text-warn"><UiIcon name="info" :size="17" /> Пересечение с арендой — бронь придётся перенести</div>
        <ul class="mt-2 space-y-1 text-[13px]">
          <li v-for="c in soft" :key="c" class="flex gap-2"><i class="dot mt-1.5 text-warn" style="width: 5px; height: 5px" />{{ c }}</li>
        </ul>
      </div>
      <div v-if="!conflicts.length && validTime" class="flex items-center gap-2 rounded-2xl border border-ok/25 bg-ok/10 p-3 text-[13px] font-semibold text-ok">
        <UiIcon name="check-circle" :size="17" /> Зал и преподаватели свободны: {{ WEEKDAYS_LONG[draft.weekday - 1].toLowerCase() }}, {{ draft.start }}–{{ endTime }}
      </div>
    </form>
    <template #footer>
      <span class="mr-auto hidden items-center gap-1.5 text-xs text-faint sm:inline-flex"><UiIcon name="plug" :size="14" /> schedule.changed → Bukza</span>
      <button class="btn btn-soft" @click="emit('close')">Отмена</button>
      <button class="btn btn-primary" :disabled="hard.length > 0 || (touched && !canSave)" @click="save">{{ isEdit ? 'Сохранить' : 'Добавить в сетку' }}</button>
    </template>
  </UiModal>
</template>
