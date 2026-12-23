<script setup lang="ts">
import { computed, onMounted, ref, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { STUDIO } from '@/api/catalog'
import { db } from '@/api/db'
import WaveMark from '@/components/public/WaveMark.vue'
import SessionCard from '@/components/SessionCard.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { LeadInterest } from '@/domain/types'
import { fmtDayHuman, WEEKDAYS_SHORT } from '@/lib/dates'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

const route = useRoute()
const router = useRouter()
const schedule = useSchedule()
const ui = useUi()

const directions = computed(() => db.directions.filter((d) => d.public))
const direction = computed(() => directions.value.find((d) => d.slug === route.params.slug) ?? null)
watchEffect(() => {
  if (route.name === 'direction' && !direction.value) router.replace({ name: 'direction', params: { slug: directions.value[0].slug } })
})

const index = computed(() => (direction.value ? directions.value.indexOf(direction.value) : 0))
const teachers = computed(() => (direction.value ? db.teachers.filter((t) => t.directionIds.includes(direction.value!.id)) : []))
const sessions = computed(() => (direction.value ? schedule.upcoming(6, (s) => s.direction.id === direction.value!.id) : []))
const interest = computed<LeadInterest>(() => {
  const known: LeadInterest[] = ['zouk', 'bachata', 'lambada', 'lady']
  return known.find((k) => k === direction.value?.id) ?? 'unknown'
})
/** В какие дни недели идут занятия направления */
const days = computed(() => {
  if (!direction.value) return []
  const set = new Set(db.templates.filter((t) => t.directionId === direction.value!.id).map((t) => t.weekday))
  return WEEKDAYS_SHORT.map((label, i) => ({ label, on: set.has(i + 1) }))
})
// на телефоне активная вкладка может оказаться за краем ленты — прокручиваем к ней
const tabs = ref<HTMLElement | null>(null)
onMounted(() => {
  const el = tabs.value?.querySelector<HTMLElement>('[data-active="true"]')
  const box = tabs.value
  if (el && box) box.scrollLeft = el.offsetLeft - (box.clientWidth - el.offsetWidth) / 2
})
const hasBeginner = computed(() => !!direction.value && db.templates.some((t) => t.directionId === direction.value!.id && t.level === 'beginner'))
</script>

<template>
  <div v-if="direction" :style="{ '--c': direction.color }">
    <section class="relative isolate overflow-hidden border-b border-line">
      <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
        <div class="absolute -right-40 -top-56 h-[640px] w-[640px] rounded-full blur-3xl" style="background: radial-gradient(circle, color-mix(in srgb, var(--c) 30%, transparent), transparent 65%)" />
        <WaveMark :color="direction.color" :variant="index" :lines="16" class="absolute bottom-0 right-0 h-[70%] w-full opacity-60 md:w-[62%]" style="-webkit-mask-image: linear-gradient(90deg, transparent, #000 45%); mask-image: linear-gradient(90deg, transparent, #000 45%)" />
      </div>
      <div class="container-x pb-12 pt-6 md:pb-20 md:pt-8">
        <div ref="tabs" class="scroll-x relative -mx-4 px-4 md:mx-0 md:px-0">
          <nav class="flex w-max gap-2" aria-label="Направления">
            <RouterLink v-for="d in directions" :key="d.id" :to="{ name: 'direction', params: { slug: d.slug } }" class="chip" :class="{ 'chip-active': d.id === direction.id }" :data-active="d.id === direction.id"><i class="dot" :style="{ color: d.color }" />{{ d.title }}</RouterLink>
          </nav>
        </div>
        <p class="mt-10 text-xs font-bold uppercase tracking-[0.18em] md:mt-14" style="color: var(--c)">{{ direction.titleRu }}</p>
        <h1 class="h-display mt-4 max-w-4xl text-[clamp(2.4rem,8vw,5.6rem)]">{{ direction.title }}</h1>
        <p class="mt-6 max-w-2xl text-base text-muted sm:text-lg">{{ direction.tagline }}</p>
        <div class="mt-8 flex flex-wrap gap-3">
          <button class="btn btn-primary btn-lg" @click="ui.openTrial({ interest })">Пробный урок · {{ STUDIO.trialPrice }} ₽</button>
          <a href="#classes" class="btn btn-outline btn-lg">Ближайшие занятия</a>
        </div>
      </div>
    </section>

    <section class="container-x grid gap-8 py-8 md:gap-10 md:py-16 lg:grid-cols-[1.25fr_0.75fr]">
      <div>
        <h2 class="text-2xl font-extrabold sm:text-3xl">О танце</h2>
        <div class="mt-5 space-y-4 text-base leading-relaxed text-muted sm:text-[17px]">
          <p v-for="p in direction.description" :key="p">{{ p }}</p>
        </div>
        <p v-if="direction.id === 'zouk'" class="mt-6 flex gap-3 rounded-2xl border border-line bg-surface p-4 text-sm">
          <UiIcon name="star" class="mt-0.5 text-sun" :size="20" />
          <span>Студия не раз признавалась лучшей школой бразильского зука в России по версии премии Russian Zouk Awards, а преподаватели и ученики занимают призовые места на рейтинговых соревнованиях.</span>
        </p>
      </div>
      <aside class="space-y-3">
        <div class="card p-5">
          <p class="text-xs font-bold uppercase tracking-widest text-faint">Коротко</p>
          <ul class="mt-3 space-y-2.5">
            <li v-for="f in direction.facts" :key="f" class="flex items-start gap-2.5 text-[15px] font-semibold"><span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full text-white" style="background: var(--c)"><UiIcon name="check" :size="12" :stroke="3" /></span>{{ f }}</li>
            <li v-if="!direction.solo" class="flex items-start gap-2.5 text-[15px] font-semibold"><span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full text-white" style="background: var(--c)"><UiIcon name="check" :size="12" :stroke="3" /></span>Можно приходить без партнёра</li>
          </ul>
        </div>
        <div class="card p-5">
          <p class="text-xs font-bold uppercase tracking-widest text-faint">Дни занятий</p>
          <div class="mt-3 grid grid-cols-7 gap-1.5">
            <span v-for="d in days" :key="d.label" class="grid h-10 place-items-center rounded-xl text-xs font-bold" :class="d.on ? 'text-white' : 'bg-surface-2 text-faint'" :style="d.on ? 'background: var(--c)' : ''">{{ d.label }}</span>
          </div>
          <p class="mt-3 text-[13px] text-muted">{{ hasBeginner ? 'Есть группы для начинающих — можно стартовать с нуля.' : 'Открытый уровень: подойдёт и новичкам, и продолжающим.' }}</p>
        </div>
      </aside>
    </section>

    <section class="container-x py-6 md:py-10">
      <h2 class="text-2xl font-extrabold sm:text-3xl">Преподаватели направления</h2>
      <div class="m-rail mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" style="--rail-w: 72%">
        <RouterLink v-for="t in teachers" :key="t.id" :to="{ name: 'teachers', query: { t: t.id } }" class="card flex items-center gap-4 p-4 transition-colors hover:border-line-strong">
          <UiAvatar :name="t.name" :hue="t.hue" :size="60" />
          <div class="min-w-0">
            <b class="text-base">{{ t.fullName ?? t.name }}</b>
            <p class="mt-0.5 text-xs font-semibold" style="color: var(--c)">{{ t.styles }}</p>
            <p class="mt-1 line-clamp-2 text-[13px] text-muted">{{ t.bio }}</p>
          </div>
        </RouterLink>
      </div>
    </section>

    <section id="classes" class="container-x scroll-mt-24 py-8 md:py-16">
      <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <h2 class="text-2xl font-extrabold sm:text-3xl">Ближайшие занятия</h2>
        <RouterLink :to="{ name: 'schedule' }" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-ink hover:underline">Всё расписание <UiIcon name="chevron-right" :size="16" /></RouterLink>
      </div>
      <div v-if="sessions.length" class="grid gap-3 max-md:[&>*:nth-child(n+4)]:hidden xl:grid-cols-2">
        <SessionCard v-for="s in sessions" :key="s.key" :session="s" :show-date="fmtDayHuman(s.date)" />
      </div>
      <p v-else class="card p-8 text-center text-sm text-muted">На ближайшую неделю занятий по этому направлению нет — оставьте заявку, и мы сообщим о новом наборе.</p>
    </section>

    <section class="container-x">
      <div class="card relative overflow-hidden p-7 sm:p-10">
        <div class="absolute -left-24 -top-24 h-72 w-72 rounded-full blur-3xl" aria-hidden="true" style="background: color-mix(in srgb, var(--c) 24%, transparent)" />
        <div class="relative flex flex-wrap items-center justify-between gap-6">
          <div class="max-w-xl">
            <h2 class="text-2xl font-extrabold sm:text-3xl">Попробуйте {{ direction.title }} на пробном уроке</h2>
            <p class="mt-3 text-[15px] text-muted">{{ STUDIO.trialPrice }} ₽ за первое занятие. Подберём группу по уровню и напомним о занятии в Telegram.</p>
          </div>
          <button class="btn btn-primary btn-lg" @click="ui.openTrial({ interest })">Записаться</button>
        </div>
      </div>
    </section>
  </div>
</template>
