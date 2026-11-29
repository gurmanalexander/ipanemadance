<script setup lang="ts">
import { computed, ref } from 'vue'
import { LEVELS, STUDIO } from '@/api/catalog'
import { db } from '@/api/db'
import SessionCard from '@/components/SessionCard.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { Level } from '@/domain/types'
import { addDays, diffDays, fmtDate, fmtDateShort, fmtDayHuman, startOfWeek, today, weekDates, WEEKDAYS_LONG, WEEKDAYS_SHORT, weekdayOf } from '@/lib/dates'
import { nPlural, VISITS } from '@/lib/format'
import { useBilling } from '@/stores/billing'
import type { Session } from '@/stores/schedule'
import { useSchedule } from '@/stores/schedule'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'

const schedule = useSchedule()
const auth = useSession()
const billing = useBilling()
const ui = useUi()

const now = today()
const selected = ref(now)
const view = ref<'day' | 'week'>('day')
const moreFilters = ref(false) // на телефоне уровень, преподаватель и зал спрятаны под кнопку «Фильтры»

// фильтры
const dir = ref<string>('all')
const level = ref<Level | 'all'>('all')
const teacher = ref<string>('all')
const hall = ref<string>('all')

const dirOptions = computed(() => db.directions.filter((d) => db.templates.some((t) => t.directionId === d.id)))
const levelOptions = Object.entries(LEVELS) as [Level, { label: string; short: string }][]
const activeFilters = computed(() => [dir.value, level.value, teacher.value, hall.value].filter((v) => v !== 'all').length)
function resetFilters() {
  dir.value = 'all'
  level.value = 'all'
  teacher.value = 'all'
  hall.value = 'all'
}
function match(s: Session) {
  if (dir.value !== 'all' && s.direction.id !== dir.value) return false
  if (level.value !== 'all' && (s.template.kind !== 'class' || s.template.level !== level.value)) return false
  if (teacher.value !== 'all' && !s.template.teacherIds.includes(teacher.value)) return false
  if (hall.value !== 'all' && s.hall.id !== hall.value) return false
  return true
}

const week = computed(() =>
  weekDates(selected.value).map((date) => {
    const sessions = schedule.sessionsOn(date).filter(match)
    return { date, sessions, weekday: weekdayOf(date) }
  }),
)
const day = computed(() => week.value.find((d) => d.date === selected.value)!)
const weekLabel = computed(() => `${fmtDateShort(week.value[0].date)} — ${fmtDateShort(week.value[6].date)}`)
const weekOffset = computed(() => Math.round(diffDays(startOfWeek(selected.value), startOfWeek(now)) / 7))

function shiftWeek(n: number) {
  const target = addDays(selected.value, n * 7)
  // при возврате на текущую неделю выбираем сегодня
  selected.value = startOfWeek(target) === startOfWeek(now) ? now : n > 0 ? startOfWeek(target) : target
}
function pickDay(date: string) {
  selected.value = date
  view.value = 'day'
}

/** Занятия дня, сгруппированные по времени начала: параллельные занятия в двух залах стоят рядом */
const groups = computed(() => {
  const m = new Map<string, Session[]>()
  for (const s of day.value.sessions) {
    const list = m.get(s.time)
    if (list) list.push(s)
    else m.set(s.time, [s])
  }
  return [...m.entries()].map(([time, sessions]) => ({ time, sessions }))
})
const nextDayWithClasses = computed(() => week.value.find((d) => d.date > selected.value && d.sessions.some((s) => !s.isPast)))
const visitsLeft = computed(() => (auth.clientId ? billing.visitsAvailable(auth.clientId) : 0))
</script>

<template>
  <div class="container-x py-5 md:py-12">
    <header class="flex flex-wrap items-end justify-between gap-x-8 gap-y-4">
      <div>
        <p class="eyebrow max-md:hidden">Расписание</p>
        <h1 class="h-display text-[clamp(1.75rem,5vw,3.4rem)] md:mt-3">Выберите своё занятие</h1>
        <p class="mt-3 max-w-xl text-[15px] text-muted max-md:hidden">Свободные места и баланс пар обновляются сразу после каждой записи. Отменить запись можно не позднее чем за 3 часа.</p>
      </div>
      <div class="hidden rounded-xl border border-line bg-surface p-1 lg:flex" role="tablist" aria-label="Вид расписания">
        <button role="tab" :aria-selected="view === 'day'" class="h-9 rounded-lg px-4 text-sm font-semibold transition-colors" :class="view === 'day' ? 'bg-ink text-bg' : 'text-muted hover:text-ink'" @click="view = 'day'">День</button>
        <button role="tab" :aria-selected="view === 'week'" class="h-9 rounded-lg px-4 text-sm font-semibold transition-colors" :class="view === 'week' ? 'bg-ink text-bg' : 'text-muted hover:text-ink'" @click="view = 'week'">Неделя</button>
      </div>
    </header>

    <!-- подсказка: гостю — про пробный, ученику — про остаток на абонементе -->
    <div v-if="!auth.clientId" class="mt-6 hidden flex-wrap items-center md:flex gap-x-4 gap-y-3 rounded-2xl border border-brand/30 bg-brand/8 p-4">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand/15 text-brand-ink"><UiIcon name="sparkles" :size="20" /></span>
      <p class="min-w-0 flex-1 basis-56 text-sm"><b>Первый раз у нас?</b> <span class="text-muted">Запишитесь на любое занятие — первое посещение стоит {{ STUDIO.trialPrice }} ₽. Группы для начинающих отмечены «с нуля».</span></p>
      <button class="btn btn-primary btn-sm" @click="level = 'beginner'">Показать группы с нуля</button>
    </div>
    <div v-else class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl border border-line bg-surface p-4">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-ok/15 text-ok"><UiIcon name="ticket" :size="20" /></span>
      <p class="min-w-0 flex-1 basis-56 text-sm"><b>{{ auth.me?.name.split(' ')[0] }}, на абонементе доступно {{ nPlural(visitsLeft, VISITS) }}.</b> <span class="text-muted">Запись в один клик, подтверждение придёт в Telegram.</span></p>
      <RouterLink v-if="visitsLeft === 0" :to="{ name: 'prices' }" class="btn btn-primary btn-sm">Купить абонемент</RouterLink>
    </div>

    <!-- неделя -->
    <div class="mt-4 flex items-center justify-between gap-3 md:mt-6">
      <div class="flex items-center gap-1.5">
        <button class="btn btn-soft btn-icon btn-sm" :disabled="weekOffset <= -1" aria-label="Предыдущая неделя" @click="shiftWeek(-1)"><UiIcon name="chevron-left" :size="16" /></button>
        <button class="btn btn-soft btn-icon btn-sm" :disabled="weekOffset >= 4" aria-label="Следующая неделя" @click="shiftWeek(1)"><UiIcon name="chevron-right" :size="16" /></button>
        <span class="tabular ml-1.5 text-sm font-semibold">{{ weekLabel }}</span>
        <span v-if="weekOffset === 0" class="badge">эта неделя</span>
        <span v-else-if="weekOffset === 1" class="badge">следующая</span>
      </div>
      <button v-if="selected !== now" class="btn btn-ghost btn-sm text-brand-ink" @click="selected = now">Сегодня</button>
    </div>
    <div class="mt-3 grid grid-cols-7 gap-1.5 sm:gap-2" role="tablist" aria-label="День недели">
      <button
        v-for="d in week"
        :key="d.date"
        role="tab"
        :aria-selected="d.date === selected"
        class="relative flex min-w-0 flex-col items-center rounded-2xl border px-0.5 py-2 transition-all sm:py-2.5"
        :class="[d.date === selected ? 'border-transparent bg-ink text-bg' : 'border-line bg-surface hover:border-line-strong', d.date < now && d.date !== selected ? 'opacity-55' : '']"
        @click="selected = d.date"
      >
        <span class="text-[10.5px] font-bold uppercase tracking-wider sm:text-[11px]" :class="d.date === selected ? '' : d.weekday >= 6 ? 'text-brand-ink' : 'text-faint'">{{ WEEKDAYS_SHORT[d.weekday - 1] }}</span>
        <span class="tabular mt-0.5 font-display text-base font-bold leading-tight sm:text-lg">{{ Number(d.date.slice(8)) }}</span>
        <span class="mt-0.5 text-[10.5px] font-semibold" :class="d.date === selected ? 'opacity-70' : 'text-muted'" :title="`Занятий: ${d.sessions.length}`">{{ d.sessions.length || '—' }}</span>
        <i v-if="d.date === now" class="absolute right-1.5 top-1.5 h-1.5 w-1.5 rounded-full bg-brand" title="Сегодня" />
      </button>
    </div>

    <!-- фильтры -->
    <div class="mt-4 space-y-2.5">
      <div class="scroll-x -mx-4 px-4 md:mx-0 md:px-0">
        <div class="flex w-max gap-2">
          <button class="chip md:hidden" :class="{ 'chip-active': moreFilters }" :aria-expanded="moreFilters" @click="moreFilters = !moreFilters"><UiIcon name="filter" :size="14" /> Фильтры</button>
          <button class="chip" :class="{ 'chip-active': dir === 'all' }" @click="dir = 'all'">Все направления</button>
          <button v-for="d in dirOptions" :key="d.id" class="chip" :class="{ 'chip-active': dir === d.id }" @click="dir = dir === d.id ? 'all' : d.id"><i class="dot" :style="{ color: d.color }" />{{ d.public ? d.title : d.titleRu }}</button>
        </div>
      </div>
      <div class="flex-wrap items-center gap-2" :class="moreFilters ? 'flex' : 'hidden md:flex'">
        <div class="scroll-x -mx-4 max-w-[100vw] px-4 md:mx-0 md:px-0">
          <div class="flex w-max gap-2">
            <button v-for="[id, l] in levelOptions" :key="id" class="chip" :class="{ 'chip-active': level === id }" @click="level = level === id ? 'all' : id">{{ l.label }}</button>
          </div>
        </div>
        <select v-model="teacher" class="input input-sm w-auto min-w-[168px] flex-1 sm:flex-none" aria-label="Преподаватель">
          <option value="all">Все преподаватели</option>
          <option v-for="t in db.teachers" :key="t.id" :value="t.id">{{ t.name }}</option>
        </select>
        <select v-model="hall" class="input input-sm w-auto min-w-[130px] flex-1 sm:flex-none" aria-label="Зал">
          <option value="all">Оба зала</option>
          <option v-for="h in db.halls" :key="h.id" :value="h.id">{{ h.name }}</option>
        </select>
        <button v-if="activeFilters" class="btn btn-ghost btn-sm text-muted" @click="resetFilters"><UiIcon name="x" :size="14" /> Сбросить</button>
      </div>
    </div>

    <!-- День -->
    <section v-if="view === 'day'" class="mt-6 md:mt-8">
      <div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
        <h2 class="text-xl font-bold sm:text-2xl">{{ selected === now ? 'Сегодня' : WEEKDAYS_LONG[day.weekday - 1] }}<span class="font-sans text-base font-medium tracking-normal text-muted">, {{ fmtDate(selected) }}</span></h2>
        <p class="hidden flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted md:flex">
          Баланс пар:
          <span class="inline-flex items-center gap-1.5"><i class="dot text-sky" /> партнёры</span>
          <span class="inline-flex items-center gap-1.5"><i class="dot text-brand" /> партнёрши</span>
          <span class="inline-flex items-center gap-1.5"><i class="dot text-violet" /> соло</span>
        </p>
      </div>

      <div v-if="groups.length" class="space-y-5">
        <div v-for="g in groups" :key="g.time" class="grid gap-x-5 gap-y-2 lg:grid-cols-[64px_1fr]">
          <div class="flex items-center gap-3 lg:block lg:pt-5">
            <span class="tabular font-display text-sm font-bold text-faint">{{ g.time }}</span>
            <span class="h-px flex-1 bg-line lg:hidden" />
          </div>
          <div class="grid gap-3" :class="g.sessions.length > 1 ? 'xl:grid-cols-2' : ''">
            <SessionCard v-for="s in g.sessions" :key="s.key" :session="s" />
          </div>
        </div>
      </div>

      <div v-else class="card grid place-items-center px-6 py-16 text-center">
        <span class="grid h-14 w-14 place-items-center rounded-2xl bg-surface-2 text-muted"><UiIcon name="calendar" :size="26" /></span>
        <h3 class="mt-4 text-lg font-bold">{{ activeFilters ? 'По этим фильтрам занятий нет' : 'В этот день занятий нет' }}</h3>
        <p class="mt-2 max-w-sm text-sm text-muted">{{ activeFilters ? 'Попробуйте другой день или снимите часть фильтров.' : 'Загляните в соседние дни — занятия идут почти каждый вечер.' }}</p>
        <div class="mt-5 flex flex-wrap justify-center gap-2">
          <button v-if="activeFilters" class="btn btn-soft" @click="resetFilters">Сбросить фильтры</button>
          <button v-if="nextDayWithClasses" class="btn btn-solid" @click="selected = nextDayWithClasses.date">{{ fmtDayHuman(nextDayWithClasses.date) }} <UiIcon name="arrow-right" :size="16" /></button>
        </div>
      </div>
    </section>

    <!-- Неделя (десктоп) -->
    <section v-else class="mt-8">
      <div class="mb-4 flex items-baseline justify-between">
        <h2 class="text-xl font-bold sm:text-2xl">Неделя<span class="font-sans text-base font-medium tracking-normal text-muted">, {{ weekLabel }}</span></h2>
        <p class="text-xs text-muted">Нажмите на занятие, чтобы открыть день и записаться</p>
      </div>
      <div class="grid grid-cols-7 gap-2">
        <div v-for="d in week" :key="d.date" class="min-w-0 rounded-2xl border p-2" :class="d.date === now ? 'border-brand/40 bg-brand/5' : 'border-line bg-surface'">
          <button class="mb-2 flex w-full items-baseline justify-between rounded-lg px-1.5 py-1 text-left hover:bg-surface-2" @click="pickDay(d.date)">
            <span class="text-xs font-bold uppercase tracking-wider" :class="d.weekday >= 6 ? 'text-brand-ink' : 'text-muted'">{{ WEEKDAYS_SHORT[d.weekday - 1] }}</span>
            <span class="tabular font-display text-sm font-bold">{{ Number(d.date.slice(8)) }}</span>
          </button>
          <div class="space-y-1.5">
            <button
              v-for="s in d.sessions"
              :key="s.key"
              class="relative block w-full overflow-hidden rounded-xl bg-surface-2 py-2 pl-3 pr-2 text-left transition-colors hover:bg-surface-3"
              :class="s.isPast ? 'opacity-60' : ''"
              :title="`${s.template.title} · ${s.teachers.map((t) => t.name).join(', ')} · ${s.hall.name}`"
              @click="pickDay(d.date)"
            >
              <span class="absolute inset-y-0 left-0 w-1" :style="{ background: s.direction.color }" />
              <span class="flex items-center justify-between gap-1">
                <b class="tabular text-xs">{{ s.time }}</b>
                <span v-if="schedule.myEnrollment(auth.clientId, s)" class="text-ok"><UiIcon name="check" :size="12" :stroke="3" /></span>
                <span v-else-if="!s.isPast" class="tabular text-[10.5px] font-semibold" :class="s.free === 0 ? 'text-faint' : s.free <= 3 ? 'text-sun' : 'text-faint'">{{ s.free === 0 ? 'нет мест' : s.free }}</span>
              </span>
              <span class="mt-0.5 block truncate text-[11.5px] font-semibold leading-snug">{{ s.template.title }}</span>
              <span class="block truncate text-[10.5px] text-muted">{{ s.hall.name }}</span>
            </button>
            <p v-if="!d.sessions.length" class="px-1.5 py-4 text-center text-[11px] text-faint">нет занятий</p>
          </div>
        </div>
      </div>
    </section>

    <div class="mt-10 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-line bg-surface p-5">
      <p class="min-w-0 flex-1 basis-64 text-sm text-muted"><b class="text-ink">Не уверены, с чего начать?</b> Оставьте заявку — администратор подберёт группу по уровню и удобному времени.</p>
      <button class="btn btn-soft" @click="ui.openTrial({ interest: 'unknown' })">Помочь с выбором</button>
    </div>
  </div>
</template>
