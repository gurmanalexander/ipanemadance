<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { db } from '@/api/db'
import SessionCard from '@/components/SessionCard.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import UiModal from '@/components/UiModal.vue'
import type { Teacher } from '@/domain/types'
import { fmtDayHuman } from '@/lib/dates'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

const schedule = useSchedule()
const ui = useUi()
const route = useRoute()
const router = useRouter()

const filter = ref('all')
const directions = computed(() => db.directions.filter((d) => d.public))
const list = computed(() => db.teachers.filter((t) => filter.value === 'all' || t.directionIds.includes(filter.value)))
const dirsOf = (t: Teacher) => t.directionIds.map((id) => schedule.directionById.get(id)).filter((d) => !!d)

// открытый преподаватель хранится в query (?t=id): карточкой можно поделиться ссылкой
const openId = computed(() => (typeof route.query.t === 'string' ? route.query.t : null))
const current = computed(() => db.teachers.find((t) => t.id === openId.value) ?? null)
const lastShown = ref<Teacher | null>(current.value)
watch(current, (t) => t && (lastShown.value = t))
const sessions = computed(() => (current.value ? schedule.upcoming(4, (s) => s.template.teacherIds.includes(current.value!.id)) : []))
const perWeek = (t: Teacher) => db.templates.filter((x) => x.teacherIds.includes(t.id)).length

function open(t: Teacher) {
  router.replace({ query: { t: t.id } })
}
function close() {
  router.replace({ query: {} })
}
function individual(t: Teacher) {
  close()
  ui.openTrial({ interest: 'individual', title: `Индивидуальный урок · ${t.name}`, note: `Преподаватель: ${t.fullName ?? t.name}` })
}
</script>

<template>
  <div class="container-x py-8 md:py-12">
    <header class="max-w-3xl">
      <p class="eyebrow max-md:hidden">Команда</p>
      <h1 class="h-display text-[clamp(1.75rem,5vw,3.4rem)] md:mt-3">Преподаватели</h1>
      <p class="mt-4 text-[15px] text-muted max-md:hidden sm:text-base">Молодая команда харизматичных педагогов: сильные танцоры России и профессионалы из Бразилии. Группы ведут парами, чтобы и партнёры, и партнёрши получали внимание.</p>
    </header>

    <div class="scroll-x -mx-4 mt-7 px-4 md:mx-0 md:px-0">
      <div class="flex w-max gap-2">
        <button class="chip" :class="{ 'chip-active': filter === 'all' }" @click="filter = 'all'">Все · {{ db.teachers.length }}</button>
        <button v-for="d in directions" :key="d.id" class="chip" :class="{ 'chip-active': filter === d.id }" @click="filter = d.id"><i class="dot" :style="{ color: d.color }" />{{ d.title }}</button>
      </div>
    </div>

    <div class="mt-5 grid grid-cols-2 gap-2.5 sm:gap-4 lg:grid-cols-3 xl:grid-cols-4">
      <button v-for="t in list" :key="t.id" class="card group relative flex flex-col overflow-hidden p-3.5 text-left sm:p-5 transition-all hover:-translate-y-1 hover:border-line-strong" @click="open(t)">
        <div class="absolute inset-x-0 top-0 h-24 opacity-60" aria-hidden="true" :style="{ background: `linear-gradient(180deg, hsl(${t.hue} 85% 55% / 0.22), transparent)` }" />
        <div class="relative flex items-end justify-between">
          <UiAvatar :name="t.name" :hue="t.hue" :size="88" class="max-sm:!h-14 max-sm:!w-14 max-sm:!text-lg" />
          <span class="hidden h-9 w-9 place-items-center rounded-full bg-surface-2 text-muted transition-colors group-hover:bg-ink group-hover:text-bg sm:grid"><UiIcon name="arrow-up-right" :size="16" /></span>
        </div>
        <h2 class="relative mt-3 text-base font-extrabold sm:mt-4 sm:text-xl">{{ t.name }}</h2>
        <p v-if="t.fullName" class="relative text-xs text-faint max-sm:hidden">{{ t.fullName }}</p>
        <p class="relative mt-1 text-xs text-muted sm:hidden">{{ t.styles }}</p>
        <p class="relative mt-2 flex-1 text-sm text-muted max-sm:hidden">{{ t.bio }}</p>
        <div class="relative mt-4 hidden flex-wrap gap-1.5 sm:flex">
          <span v-for="d in dirsOf(t)" :key="d.id" class="badge" :style="{ color: d.color, background: `color-mix(in srgb, ${d.color} 14%, transparent)` }">{{ d.public ? d.title : d.titleRu }}</span>
        </div>
      </button>
    </div>

    <div class="mt-10 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-line bg-surface p-5">
      <p class="min-w-0 flex-1 basis-64 text-sm text-muted"><b class="text-ink">Хотите заниматься один на один?</b> Любой преподаватель проводит индивидуальные уроки — подберём время и зал.</p>
      <button class="btn btn-soft" @click="ui.openTrial({ interest: 'individual' })">Оставить заявку</button>
    </div>

    <UiModal :open="!!current" size="lg" @close="close">
      <template #header>
        <div v-if="lastShown" class="flex items-center gap-4">
          <UiAvatar :name="lastShown.name" :hue="lastShown.hue" :size="64" />
          <div class="min-w-0">
            <h3 class="text-xl font-bold sm:text-2xl">{{ lastShown.fullName ?? lastShown.name }}</h3>
            <p class="mt-1 text-sm font-semibold text-brand-ink">{{ lastShown.styles }}</p>
          </div>
        </div>
      </template>
      <div v-if="lastShown">
        <p class="text-[15px] leading-relaxed text-muted">{{ lastShown.bio }}</p>
        <div class="mt-4 flex flex-wrap gap-2">
          <span class="badge"><UiIcon name="calendar" :size="12" /> {{ perWeek(lastShown) }} занятий в неделю</span>
          <span v-for="d in dirsOf(lastShown)" :key="d.id" class="badge" :style="{ color: d.color, background: `color-mix(in srgb, ${d.color} 14%, transparent)` }">{{ d.public ? d.title : d.titleRu }}</span>
        </div>
        <h4 class="mt-7 font-sans text-xs font-bold uppercase tracking-widest text-faint">Ближайшие занятия</h4>
        <div v-if="sessions.length" class="mt-3 grid gap-2.5">
          <SessionCard v-for="s in sessions" :key="s.key" :session="s" dense :show-date="fmtDayHuman(s.date)" />
        </div>
        <p v-else class="mt-3 text-sm text-muted">На этой неделе групповых занятий нет — можно записаться на индивидуальный урок.</p>
      </div>
      <template #footer>
        <RouterLink :to="{ name: 'schedule' }" class="btn btn-soft">Расписание</RouterLink>
        <button v-if="lastShown" class="btn btn-primary" @click="individual(lastShown)">Индивидуальный урок</button>
      </template>
    </UiModal>
  </div>
</template>
