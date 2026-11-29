<script setup lang="ts">
import { computed, ref } from 'vue'
import { db } from '@/api/db'
import { LEVELS } from '@/api/catalog'
import SessionDrawer from '@/components/ops/SessionDrawer.vue'
import TemplateForm from '@/components/ops/TemplateForm.vue'
import PageHead from '@/components/PageHead.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { ClassTemplate, ID } from '@/domain/types'
import { addDays, fmtDate, fmtDateShort, minToTime, timeToMin, today, weekDates, WEEKDAYS_LONG, WEEKDAYS_SHORT, weekdayOf } from '@/lib/dates'
import type { Session } from '@/stores/schedule'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

const schedule = useSchedule()
const ui = useUi()

const PX = 1.2 // пикселей на минуту
const anchor = ref(today())
const hall = ref<'all' | ID>('all')
const view = ref<'week' | 'day'>(typeof window !== 'undefined' && window.matchMedia('(min-width: 1024px)').matches ? 'week' : 'day')
const day = ref(today())

const days = computed(() => weekDates(anchor.value))
const isThisWeek = computed(() => days.value.includes(today()))
const rangeLabel = computed(() => `${fmtDateShort(days.value[0])} — ${fmtDate(days.value[6])}`)

function shift(n: number) {
  anchor.value = addDays(anchor.value, n * 7)
  day.value = addDays(day.value, n * 7)
}
function goToday() {
  anchor.value = today()
  day.value = today()
}

const visible = (s: Session) => hall.value === 'all' || s.hall.id === hall.value
const byDay = computed(() => days.value.map((d) => ({ date: d, sessions: schedule.sessionsOn(d).filter(visible) })))
const daySessions = computed(() => schedule.sessionsOn(day.value).filter(visible))

// границы оси времени подстраиваются под сетку: по умолчанию 12:00–24:00
const startMin = computed(() => Math.min(12, ...db.templates.map((t) => Math.floor(timeToMin(t.start) / 60))) * 60)
const endMin = 24 * 60
const hours = computed(() => Array.from({ length: (endMin - startMin.value) / 60 }, (_, i) => startMin.value / 60 + i))
const gridHeight = computed(() => (endMin - startMin.value) * PX)

function blockStyle(s: Session) {
  const top = (s.startMin - startMin.value) * PX
  const height = Math.max(34, Math.min(s.endMin, endMin) * PX - s.startMin * PX - 3)
  const split = hall.value === 'all'
  const idx = db.halls.findIndex((h) => h.id === s.hall.id)
  return {
    top: `${top}px`,
    height: `${height}px`,
    left: split ? `calc(${idx * 50}% + 2px)` : '3px',
    width: split ? 'calc(50% - 4px)' : 'calc(100% - 6px)',
    background: `color-mix(in srgb, ${s.direction.color} 17%, var(--surface))`,
    borderLeft: `3px solid ${s.direction.color}`,
  }
}
/** Короткая подпись для узкого блока в режиме «Все залы»: «Zouk» + «с нуля» */
function compact(s: Session) {
  const head = s.template.title.split(' · ')[0]
  const tail = s.template.kind === 'class' ? (s.template.level === 'open' ? '' : LEVELS[s.template.level].short) : s.template.kind === 'party' ? 'вечеринка' : s.template.title.split(' · ')[1] ?? ''
  return { head, tail }
}
const fill = (s: Session) => Math.round((s.booked / s.template.capacity) * 100)

const nowTop = computed(() => {
  const d = new Date(ui.now)
  const m = d.getHours() * 60 + d.getMinutes()
  return m >= startMin.value && m < endMin ? (m - startMin.value) * PX : null
})

const week = computed(() => {
  const all = byDay.value.flatMap((d) => d.sessions)
  const classes = all.filter((s) => s.template.kind === 'class')
  const cap = classes.reduce((n, s) => n + s.template.capacity, 0)
  const booked = classes.reduce((n, s) => n + s.booked, 0)
  return {
    count: all.length,
    hours: Math.round(all.reduce((n, s) => n + s.template.duration, 0) / 60),
    fill: cap ? Math.round((booked / cap) * 100) : 0,
    booked,
    intakes: new Set(all.filter((s) => s.template.newIntake).map((s) => s.template.title)).size,
    teachers: new Set(all.flatMap((s) => s.template.teacherIds)).size,
  }
})

// ── панель занятия и форма шаблона ──
const openKey = ref<string | null>(null)
const form = ref<{ open: boolean; template: ClassTemplate | null; preset: Partial<ClassTemplate> }>({ open: false, template: null, preset: {} })

function addClass(date?: string) {
  form.value = { open: true, template: null, preset: { weekday: weekdayOf(date ?? day.value), hallId: hall.value === 'all' ? 'copa' : hall.value } }
}
function editTemplate(tpl: ClassTemplate) {
  openKey.value = null
  form.value = { open: true, template: tpl, preset: {} }
}
const kindLabel = (s: Session) => (s.template.kind === 'party' ? 'Вечеринка' : s.template.kind === 'practice' ? 'Практика' : LEVELS[s.template.level].label)
</script>

<template>
  <div>
    <PageHead title="Расписание" subtitle="Недельная сетка групп. Клик по занятию открывает состав и отметку посещаемости; любое изменение сетки публикует событие schedule.changed и блокирует слот зала для аренды в Bukza.">
      <button class="btn btn-primary" @click="addClass()"><UiIcon name="plus" :size="17" /> Добавить занятие</button>
    </PageHead>

    <!-- сводка недели -->
    <div class="m-rail mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4" style="--rail-w: 46%">
      <div class="card card-pad">
        <div class="text-xs font-semibold text-faint">Занятий на неделе</div>
        <div class="tabular mt-1.5 font-display text-2xl font-bold">{{ week.count }}</div>
        <div class="mt-1 text-xs text-muted">{{ week.hours }} ч в залах · {{ week.teachers }} преподавателей</div>
      </div>
      <div class="card card-pad">
        <div class="text-xs font-semibold text-faint">Заполненность групп</div>
        <div class="tabular mt-1.5 font-display text-2xl font-bold">{{ week.fill }}%</div>
        <div class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-surface-3"><div class="h-full rounded-full bg-brand" :style="{ width: `${week.fill}%` }" /></div>
      </div>
      <div class="card card-pad">
        <div class="text-xs font-semibold text-faint">Записей на неделю</div>
        <div class="tabular mt-1.5 font-display text-2xl font-bold">{{ week.booked }}</div>
        <div class="mt-1 text-xs text-muted">по всем группам</div>
      </div>
      <div class="card card-pad">
        <div class="text-xs font-semibold text-faint">Идёт набор</div>
        <div class="tabular mt-1.5 font-display text-2xl font-bold">{{ week.intakes }}</div>
        <div class="mt-1 text-xs text-muted">группы для начинающих</div>
      </div>
    </div>

    <!-- панель управления -->
    <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-2.5">
      <div class="flex items-center gap-1">
        <button class="btn btn-soft btn-icon btn-sm" aria-label="Предыдущая неделя" @click="shift(-1)"><UiIcon name="chevron-left" :size="16" /></button>
        <button class="btn btn-soft btn-icon btn-sm" aria-label="Следующая неделя" @click="shift(1)"><UiIcon name="chevron-right" :size="16" /></button>
        <button class="btn btn-soft btn-sm" :disabled="isThisWeek && day === today()" @click="goToday">Сегодня</button>
      </div>
      <div class="tabular text-sm font-bold">{{ rangeLabel }}</div>
      <div class="scroll-x ml-auto flex max-w-full items-center gap-1.5">
        <button class="chip shrink-0" :class="{ 'chip-active': hall === 'all' }" @click="hall = 'all'">Все залы</button>
        <button v-for="h in db.halls" :key="h.id" class="chip shrink-0" :class="{ 'chip-active': hall === h.id }" @click="hall = h.id"><i class="dot" :style="{ color: h.color }" />{{ h.name }}</button>
        <span class="mx-1 hidden h-5 w-px bg-line sm:block" />
        <div class="flex shrink-0 rounded-full border border-line bg-surface-2 p-0.5">
          <button class="h-[30px] rounded-full px-3 text-[13px] font-semibold" :class="view === 'week' ? 'bg-ink text-bg' : 'text-muted'" @click="view = 'week'">Неделя</button>
          <button class="h-[30px] rounded-full px-3 text-[13px] font-semibold" :class="view === 'day' ? 'bg-ink text-bg' : 'text-muted'" @click="view = 'day'">День</button>
        </div>
      </div>
    </div>

    <!-- НЕДЕЛЯ: сетка-календарь -->
    <div v-if="view === 'week'" class="card overflow-hidden">
      <div class="scroll-x">
        <div class="min-w-[920px]">
          <div class="grid border-b border-line" style="grid-template-columns: 52px repeat(7, minmax(0, 1fr))">
            <div />
            <button v-for="(d, i) in days" :key="d" class="border-l border-line px-2 py-2.5 text-left transition-colors hover:bg-surface-2" :title="`Открыть ${fmtDate(d)} списком`" @click="((day = d), (view = 'day'))">
              <div class="flex items-baseline gap-1.5">
                <span class="text-xs font-bold uppercase tracking-wider" :class="d === today() ? 'text-brand-ink' : 'text-faint'">{{ WEEKDAYS_SHORT[i] }}</span>
                <span class="tabular text-sm font-bold" :class="d === today() ? 'rounded-md bg-brand px-1.5 text-white' : ''">{{ Number(d.slice(8)) }}</span>
                <span class="tabular ml-auto text-[11px] text-faint">{{ byDay[i].sessions.length }}</span>
              </div>
              <div v-if="hall === 'all'" class="mt-1.5 grid grid-cols-2 gap-1 text-[10px] font-semibold uppercase tracking-wider text-faint">
                <span v-for="h in db.halls" :key="h.id" class="flex items-center gap-1" :title="h.name"><i class="dot" :style="{ color: h.color, width: '5px', height: '5px' }" />{{ h.name.slice(0, 4) }}.</span>
              </div>
            </button>
          </div>
          <div class="relative grid" style="grid-template-columns: 52px repeat(7, minmax(0, 1fr))" :style="{ height: `${gridHeight}px` }">
            <div class="relative">
              <span v-for="h in hours" :key="h" class="tabular absolute right-2 -translate-y-1/2 text-[11px] text-faint" :style="{ top: `${(h * 60 - startMin) * PX}px` }">{{ h === hours[0] ? '' : `${h}:00` }}</span>
            </div>
            <div v-for="(d, i) in byDay" :key="d.date" class="relative border-l border-line" :class="d.date === today() ? 'bg-brand/[0.04]' : ''">
              <i v-for="h in hours" :key="h" class="pointer-events-none absolute inset-x-0 border-t border-line" :style="{ top: `${(h * 60 - startMin) * PX}px` }" />
              <i v-if="hall === 'all'" class="pointer-events-none absolute inset-y-0 left-1/2 border-l border-dashed border-line" />
              <button
                v-for="s in d.sessions"
                :key="s.key"
                class="absolute flex flex-col items-stretch justify-start overflow-hidden rounded-lg py-1 pl-[5px] pr-[3px] text-left transition-[filter,box-shadow] hover:z-10 hover:shadow-pop hover:brightness-110"
                :class="s.isPast ? 'opacity-65' : ''"
                :style="blockStyle(s)"
                :title="`${s.time} · ${s.template.title} · ${s.hall.name} · ${s.booked}/${s.template.capacity}`"
                @click="openKey = s.key"
              >
                <template v-if="hall === 'all'">
                  <div class="flex items-center gap-1">
                    <span class="tabular text-[10.5px] font-bold text-muted">{{ s.time }}</span>
                    <i v-if="s.isLive" class="dot dot-live text-bad" style="width: 5px; height: 5px" />
                  </div>
                  <div class="line-clamp-2 text-[10.5px] font-bold leading-[1.15] tracking-tight">{{ compact(s).head }}</div>
                  <div v-if="compact(s).tail" class="truncate text-[10px] leading-tight text-muted">{{ compact(s).tail }}</div>
                  <div class="tabular mb-[5px] mt-auto text-[10px] font-bold leading-none" :class="s.free <= 2 ? 'text-sun' : 'text-muted'">{{ s.booked }}/{{ s.template.capacity }}</div>
                </template>
                <template v-else>
                  <div class="flex items-center gap-1">
                    <span class="tabular text-[10.5px] font-bold">{{ s.time }}</span>
                    <i v-if="s.isLive" class="dot dot-live text-bad" style="width: 5px; height: 5px" />
                    <span class="tabular ml-auto text-[10.5px] font-bold" :class="s.free <= 2 ? 'text-sun' : 'text-muted'">{{ s.booked }}/{{ s.template.capacity }}</span>
                  </div>
                  <div class="mt-0.5 line-clamp-2 text-[11.5px] font-semibold leading-tight">{{ s.template.title }}</div>
                  <div class="mt-0.5 truncate text-[10.5px] text-muted">{{ s.teachers.map((t) => t.name).join(', ') }}</div>
                </template>
                <span class="absolute inset-x-1.5 bottom-1 h-[3px] overflow-hidden rounded-full bg-black/15"><span class="block h-full rounded-full" :style="{ width: `${fill(s)}%`, background: s.direction.color }" /></span>
              </button>
              <div v-if="d.date === today() && nowTop !== null && isThisWeek" class="pointer-events-none absolute inset-x-0 z-10 flex items-center" :style="{ top: `${nowTop}px` }">
                <i class="-ml-1 h-2 w-2 rounded-full bg-bad" /><i class="h-px flex-1 bg-bad" />
              </div>
              <span v-if="!d.sessions.length" class="absolute inset-x-0 top-6 text-center text-[11px] text-faint">{{ i < 5 ? 'нет занятий' : 'свободный день' }}</span>
            </div>
          </div>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-line px-4 py-3 text-xs text-muted">
        <span v-for="dir in db.directions" :key="dir.id" class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px]" :style="{ background: dir.color }" />{{ dir.title }}</span>
        <span class="ml-auto hidden text-faint md:inline">цифры в блоке — записано / мест</span>
      </div>
    </div>

    <!-- ДЕНЬ: список -->
    <div v-else>
      <div class="scroll-x -mx-4 mb-4 flex gap-1.5 px-4 sm:mx-0 sm:px-0">
        <button v-for="(d, i) in days" :key="d" class="flex h-14 min-w-[44px] flex-1 flex-col items-center justify-center rounded-2xl border text-xs font-semibold transition-colors" :class="day === d ? 'border-ink bg-ink text-bg' : 'border-line bg-surface text-muted'" @click="day = d">
          <span class="uppercase tracking-wider" :class="d === today() && day !== d ? 'text-brand-ink' : ''">{{ WEEKDAYS_SHORT[i] }}</span>
          <span class="tabular mt-0.5 text-[15px] font-bold" :class="day === d ? '' : 'text-ink'">{{ Number(d.slice(8)) }}</span>
        </button>
      </div>
      <div class="mb-3 flex items-baseline justify-between gap-3">
        <h2 class="font-sans text-base font-bold tracking-normal">{{ WEEKDAYS_LONG[weekdayOf(day) - 1] }}, {{ fmtDate(day) }}</h2>
        <span class="text-xs text-faint">{{ daySessions.length ? `занятий: ${daySessions.length}` : '' }}</span>
      </div>
      <div v-if="daySessions.length" class="grid gap-2">
        <button v-for="s in daySessions" :key="s.key" class="card relative flex items-center gap-3 overflow-hidden p-3.5 text-left transition-colors hover:border-line-strong" :class="s.isPast ? 'opacity-60' : ''" @click="openKey = s.key">
          <span class="absolute inset-y-0 left-0 w-1" :style="{ background: s.direction.color }" />
          <div class="w-[52px] shrink-0 pl-1">
            <div class="tabular font-display text-base font-bold leading-none">{{ s.time }}</div>
            <div class="tabular mt-1 text-[11px] text-faint">{{ minToTime(s.endMin) }}</div>
          </div>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-1.5">
              <span v-if="s.isLive" class="badge badge-bad"><i class="dot dot-live" style="width: 6px; height: 6px" /> идёт</span>
              <span class="badge">{{ kindLabel(s) }}</span>
              <span v-if="s.template.newIntake" class="badge badge-brand">набор</span>
            </div>
            <div class="mt-1 truncate text-sm font-bold">{{ s.template.title }}</div>
            <div class="mt-0.5 truncate text-xs text-muted">{{ s.hall.name }} · {{ s.teachers.map((t) => t.name).join(' и ') }}</div>
          </div>
          <div class="w-[68px] shrink-0 text-right">
            <div class="tabular text-sm font-bold" :class="s.free <= 2 ? 'text-sun' : ''">{{ s.booked }}<span class="text-faint">/{{ s.template.capacity }}</span></div>
            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-3"><div class="h-full rounded-full" :style="{ width: `${fill(s)}%`, background: s.direction.color }" /></div>
          </div>
          <UiIcon name="chevron-right" class="text-faint" :size="16" />
        </button>
      </div>
      <div v-else class="card card-pad text-center">
        <p class="text-sm text-muted">На этот день занятий нет — залы свободны для аренды.</p>
        <button class="btn btn-soft btn-sm mt-3" @click="addClass(day)"><UiIcon name="plus" :size="15" /> Добавить занятие</button>
      </div>
    </div>

    <SessionDrawer :session-key="openKey" @close="openKey = null" @edit="editTemplate" />
    <TemplateForm :open="form.open" :template="form.template" :preset="form.preset" @close="form.open = false" />
  </div>
</template>
