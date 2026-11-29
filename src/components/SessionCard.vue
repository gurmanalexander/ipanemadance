<script setup lang="ts">
import { computed } from 'vue'
import { LEVELS } from '@/api/catalog'
import { nPlural, PLACES } from '@/lib/format'
import { minToTime } from '@/lib/dates'
import { useEnroll } from '@/composables/useEnroll'
import type { Session } from '@/stores/schedule'
import { useSchedule } from '@/stores/schedule'
import { useSession } from '@/stores/session'
import PairBalance from './PairBalance.vue'
import UiAvatar from './UiAvatar.vue'
import UiIcon from './UiIcon.vue'

// Карточка занятия: используется в публичном расписании, на главной и в кабинете.
const props = withDefaults(defineProps<{ session: Session; dense?: boolean; showDate?: string }>(), {})
const schedule = useSchedule()
const auth = useSession()
const { enroll, cancel } = useEnroll()

const mine = computed(() => schedule.myEnrollment(auth.clientId, props.session))
const few = computed(() => props.session.free > 0 && props.session.free <= 3)
const kindLabel = computed(() => (props.session.template.kind === 'party' ? 'Вечеринка' : props.session.template.kind === 'practice' ? 'Практика' : LEVELS[props.session.template.level].label))
</script>

<template>
  <article class="card group relative overflow-hidden transition-colors hover:border-line-strong" :class="[dense ? 'p-3.5' : 'p-4 sm:p-5', session.isPast ? 'opacity-55' : '']">
    <span class="absolute inset-y-0 left-0 w-1" :style="{ background: session.direction.color }" />
    <div class="flex items-start gap-3 sm:gap-4">
      <div class="w-[58px] shrink-0 pl-1">
        <div class="tabular font-display text-lg font-bold leading-none">{{ session.time }}</div>
        <div class="tabular mt-1 text-xs text-faint">до {{ minToTime(session.endMin) }}</div>
        <div v-if="showDate" class="mt-1 text-[11px] font-semibold text-muted">{{ showDate }}</div>
      </div>
      <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-1.5">
          <span v-if="session.isLive" class="badge badge-bad"><i class="dot dot-live" style="width: 6px; height: 6px" /> идёт сейчас</span>
          <span v-if="session.template.newIntake" class="badge badge-brand">набор</span>
          <span class="badge">{{ kindLabel }}</span>
          <span v-if="mine" class="badge badge-ok"><UiIcon name="check" :size="12" :stroke="3" /> вы записаны</span>
        </div>
        <h3 class="mt-1.5 line-clamp-2 font-sans text-[15px] font-bold leading-snug tracking-normal sm:text-base">{{ session.template.title }}</h3>
        <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-muted">
          <span class="inline-flex items-center gap-1.5">
            <span class="flex -space-x-1.5"><UiAvatar v-for="t in session.teachers" :key="t.id" :name="t.name" :hue="t.hue" :size="20" ring /></span>
            {{ session.teachers.map((t) => t.name).join(' и ') }}
          </span>
          <span class="inline-flex items-center gap-1"><UiIcon name="door" :size="14" /> {{ session.hall.name }}</span>
        </div>
        <PairBalance v-if="!dense && session.template.kind === 'class'" class="mt-3 max-w-[340px]" :leaders="session.leaders" :followers="session.followers" :capacity="session.template.capacity" :solo="session.direction.solo" />
      </div>
      <div v-if="!session.isPast" class="flex shrink-0 flex-col items-end gap-1.5">
        <slot name="action">
          <button v-if="mine" class="btn btn-soft btn-sm" :disabled="!schedule.canCancel(mine)" :title="schedule.canCancel(mine) ? '' : 'Отмена возможна не позднее чем за 3 часа'" @click="cancel(mine.id)">Отменить</button>
          <span v-else-if="session.isLive" class="badge">уже началось</span>
          <button v-else-if="session.free > 0" class="btn btn-primary btn-sm" @click="enroll(session)">Записаться</button>
          <span v-else class="badge">мест нет</span>
        </slot>
        <span class="text-[11.5px] font-semibold" :class="few ? 'text-sun' : 'text-faint'">{{ session.free > 0 ? `${nPlural(session.free, PLACES)}` : 'лист ожидания' }}</span>
      </div>
    </div>
  </article>
</template>
