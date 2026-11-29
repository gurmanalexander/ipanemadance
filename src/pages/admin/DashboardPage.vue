<script setup lang="ts">
import { computed, reactive } from 'vue'
import { db } from '@/api/db'
import PageHead from '@/components/PageHead.vue'
import PairBalance from '@/components/PairBalance.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'
import RevenueChart from '@/components/crm/RevenueChart.vue'
import StatTile from '@/components/crm/StatTile.vue'
import type { EventType } from '@/domain/types'
import { diffDays, fmtAgo, fmtDate, fmtDateShort, minToTime, today, weekdayOf, WEEKDAYS_LONG } from '@/lib/dates'
import { money, moneyShort, nPlural, VISITS } from '@/lib/format'
import { useBilling } from '@/stores/billing'
import { useCrm } from '@/stores/crm'
import { useHalls } from '@/stores/halls'
import { useIntegrations } from '@/stores/integrations'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

const billing = useBilling()
const crm = useCrm()
const schedule = useSchedule()
const halls = useHalls()
const integ = useIntegrations()
const ui = useUi()

const weeks = computed(() => billing.weeklyRevenue(12))
const revenue12 = computed(() => weeks.value.reduce((s, w) => s + w.total, 0))
const todaySessions = computed(() => schedule.sessionsOn(today()))
const todayBooked = computed(() => todaySessions.value.reduce((s, x) => s + x.booked, 0))

// Воронка: каждая ступень — доля от предыдущей
const funnel = computed(() => {
  const steps = crm.funnel.steps
  const max = Math.max(1, steps[0].value)
  return steps.map((s, i) => ({ ...s, width: (s.value / max) * 100, rate: i === 0 ? null : steps[i - 1].value ? Math.round((s.value / steps[i - 1].value) * 100) : 0 }))
})

const expiring = computed(() =>
  billing.kpi.expiring.slice(0, 5).map((s) => ({
    sub: s,
    client: crm.clientById.get(s.clientId),
    days: s.expiresAt ? diffDays(s.expiresAt, today()) : null,
  })),
)
const reminded = reactive(new Set<string>())
function remind(id: string, name: string) {
  reminded.add(id)
  ui.toast('Напоминание отправлено', `${name} получит сообщение в Telegram с предложением продлить абонемент`)
}

const EVENT_ICON: Partial<Record<EventType, IconName>> = {
  'lead.created': 'inbox',
  'lead.stage_changed': 'kanban',
  'client.created': 'user',
  'enrollment.created': 'calendar',
  'enrollment.cancelled': 'x',
  'visit.checked_in': 'check-circle',
  'subscription.created': 'ticket',
  'subscription.frozen': 'snowflake',
  'payment.created': 'card',
  'payment.succeeded': 'wallet',
  'booking.created': 'door',
  'booking.confirmed': 'door',
  'booking.cancelled': 'door',
  'schedule.changed': 'edit',
}
const events = computed(() => db.events.slice(0, 8))
const attentionCount = computed(() => billing.kpi.expiring.length + halls.pending.length + integ.stats.failed)
</script>

<template>
  <div>
    <PageHead title="Обзор" :subtitle="`${WEEKDAYS_LONG[weekdayOf(today()) - 1]}, ${fmtDate(today())}. В расписании ${nPlural(todaySessions.length, VISITS)}, записано ${todayBooked} чел.`">
      <RouterLink :to="{ name: 'admin-leads' }" class="btn btn-soft btn-sm"><UiIcon name="kanban" :size="15" /> Заявки</RouterLink>
      <RouterLink :to="{ name: 'admin-schedule' }" class="btn btn-solid btn-sm"><UiIcon name="calendar" :size="15" /> Расписание</RouterLink>
    </PageHead>

    <!-- KPI -->
    <section class="m-rail grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5" style="--rail-w: 46%" aria-label="Ключевые показатели">
      <StatTile class="col-span-2 md:col-span-1" label="Выручка, 30 дней" icon="wallet" :value="moneyShort(billing.kpi.revenue30)" :delta="billing.kpi.revenueDelta" delta-label="к прошлым 30 дням" />
      <StatTile label="Абонементы" icon="ticket" :value="String(billing.kpi.activeSubs)" :hint="`ср. чек ${money(billing.kpi.avgCheck)}`" />
      <StatTile label="Заявки в работе" icon="inbox" :value="String(crm.funnel.inWork)" :hint="`конверсия в покупку ${crm.funnel.conversion}%`" />
      <StatTile label="Загрузка групп" icon="users" :value="`${schedule.occupancy7}%`" :meter="schedule.occupancy7" hint="за 7 дней" />
      <StatTile label="Загрузка залов" icon="door" :value="`${halls.utilization.percent}%`" :meter="halls.utilization.percent" :hint="`свободно ${halls.utilization.freeHours} ч`" />
    </section>

    <section class="mt-3 grid gap-3 xl:grid-cols-[1.65fr_1fr]">
      <!-- Выручка -->
      <div class="card card-pad min-w-0">
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
          <h2 class="font-sans text-base font-bold tracking-normal">Выручка по неделям</h2>
          <span class="text-[13px] text-muted">за 12 недель <b class="tabular font-semibold text-ink">{{ money(revenue12) }}</b></span>
        </div>
        <RevenueChart :data="weeks" />
      </div>

      <!-- Воронка -->
      <div class="card card-pad min-w-0">
        <div class="mb-4 flex items-baseline justify-between gap-3">
          <h2 class="font-sans text-base font-bold tracking-normal">Воронка заявок</h2>
          <RouterLink :to="{ name: 'admin-leads' }" class="text-[13px] font-semibold text-brand-ink">Открыть доску</RouterLink>
        </div>
        <ol class="space-y-4">
          <li v-for="s in funnel" :key="s.label">
            <div class="flex items-baseline justify-between gap-3 text-[13px]">
              <span class="text-muted">{{ s.label }}</span>
              <span v-if="s.rate !== null" class="tabular text-xs text-faint">{{ s.rate }}% от предыдущего</span>
            </div>
            <div class="mt-1.5 flex items-center gap-2.5">
              <div class="h-5 rounded-r-[4px] bg-brand" :style="{ width: `max(4px, calc(${s.width}% - 36px))` }" />
              <b class="tabular text-sm font-bold">{{ s.value }}</b>
            </div>
          </li>
        </ol>
        <div class="mt-5 grid grid-cols-2 gap-3 border-t border-line pt-4">
          <div><div class="text-xs text-faint">Конверсия в покупку</div><div class="tabular mt-1 font-display text-lg font-bold">{{ crm.funnel.conversion }}%</div></div>
          <div><div class="text-xs text-faint">Потенциал в работе</div><div class="tabular mt-1 font-display text-lg font-bold">{{ moneyShort(crm.funnel.pipeline) }}</div></div>
        </div>
      </div>
    </section>

    <section class="mt-3 grid gap-3 xl:grid-cols-[1.65fr_1fr]">
      <div class="grid min-w-0 content-start gap-3">
      <!-- Сегодня в студии -->
      <div class="card min-w-0">
        <div class="flex items-baseline justify-between gap-3 px-[18px] pt-[18px] md:px-[22px] md:pt-[22px]">
          <h2 class="font-sans text-base font-bold tracking-normal">Сегодня в студии</h2>
          <RouterLink :to="{ name: 'admin-schedule' }" class="text-[13px] font-semibold text-brand-ink">Всё расписание</RouterLink>
        </div>
        <ul v-if="todaySessions.length" class="mt-3 divide-y divide-line">
          <li v-for="s in todaySessions" :key="s.key" class="flex items-center gap-3 px-[18px] py-3 md:px-[22px]" :class="s.isPast ? 'opacity-55' : ''">
            <span class="h-9 w-1 shrink-0 rounded-full" :style="{ background: s.direction.color }" />
            <div class="w-[50px] shrink-0">
              <div class="tabular text-sm font-bold">{{ s.time }}</div>
              <div class="tabular text-[11px] text-faint">{{ minToTime(s.endMin) }}</div>
            </div>
            <div class="min-w-0 flex-1">
              <div class="flex items-center gap-2">
                <span class="truncate text-sm font-semibold">{{ s.template.title }}</span>
                <span v-if="s.isLive" class="badge badge-bad shrink-0"><i class="dot dot-live" style="width: 6px; height: 6px" /> идёт</span>
              </div>
              <div class="truncate text-xs text-muted">{{ s.hall.name }} · {{ s.teachers.map((t) => t.name).join(' и ') }}</div>
            </div>
            <div class="w-[92px] shrink-0 sm:w-[150px]">
              <div class="tabular mb-1.5 text-right text-xs"><b class="font-semibold">{{ s.booked }}</b><span class="text-faint"> / {{ s.template.capacity }}</span></div>
              <PairBalance compact :leaders="s.leaders" :followers="s.followers" :capacity="s.template.capacity" :solo="s.direction.solo" />
            </div>
          </li>
        </ul>
        <p v-else class="px-[22px] py-8 text-sm text-muted">Сегодня занятий нет.</p>
        <div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-line px-[18px] py-3 text-[11.5px] text-muted md:px-[22px]">
          <span class="inline-flex items-center gap-1.5"><i class="dot text-sky" style="width: 6px; height: 6px" /> партнёры</span>
          <span class="inline-flex items-center gap-1.5"><i class="dot text-brand" style="width: 6px; height: 6px" /> партнёрши</span>
          <span class="inline-flex items-center gap-1.5"><i class="dot text-violet" style="width: 6px; height: 6px" /> сольные группы</span>
        </div>
      </div>

        <!-- Лента событий -->
      <div class="card card-pad min-w-0">
        <div class="flex items-baseline justify-between gap-3">
          <h2 class="font-sans text-base font-bold tracking-normal">Лента событий</h2>
          <RouterLink :to="{ name: 'admin-integrations' }" class="text-[13px] font-semibold text-brand-ink">Журнал</RouterLink>
        </div>
        <ul class="mt-3 space-y-3">
          <li v-for="e in events" :key="e.id" class="flex items-start gap-2.5">
            <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-surface-2 text-muted"><UiIcon :name="EVENT_ICON[e.type] ?? 'bolt'" :size="14" /></span>
            <div class="min-w-0 flex-1">
              <div class="line-clamp-2 text-[13px] leading-snug">{{ e.summary }}</div>
              <div class="mt-0.5 text-[11.5px] text-faint"><code class="font-mono">{{ e.type }}</code> · {{ fmtAgo(e.createdAt) }}</div>
            </div>
          </li>
        </ul>
      </div>
      </div>

      <div class="grid min-w-0 content-start gap-3">
        <!-- Требуют внимания -->
        <div class="card card-pad min-w-0">
          <div class="flex items-center gap-2">
            <h2 class="font-sans text-base font-bold tracking-normal">Требуют внимания</h2>
            <span v-if="attentionCount" class="tabular badge badge-warn">{{ attentionCount }}</span>
          </div>

          <p class="mt-4 text-[11px] font-bold uppercase tracking-widest text-faint">Абонементы заканчиваются</p>
          <ul v-if="expiring.length" class="mt-2 space-y-2.5">
            <li v-for="e in expiring" :key="e.sub.id" class="flex items-center gap-2.5">
              <UiAvatar :name="e.client?.name ?? '?'" :size="30" />
              <div class="min-w-0 flex-1">
                <div class="truncate text-[13px] font-semibold">{{ e.client?.name }}</div>
                <div class="tabular truncate text-xs text-muted">осталось {{ nPlural(e.sub.visitsLeft, VISITS) }}<template v-if="e.sub.expiresAt"> · до {{ fmtDateShort(e.sub.expiresAt) }}</template></div>
              </div>
              <button class="btn btn-soft btn-sm" :disabled="reminded.has(e.sub.id)" @click="remind(e.sub.id, e.client?.name ?? 'Клиент')">Напомнить</button>
            </li>
          </ul>
          <p v-else class="mt-2 text-[13px] text-muted">Все абонементы в порядке.</p>
          <RouterLink v-if="billing.kpi.expiring.length > expiring.length" :to="{ name: 'admin-clients' }" class="mt-3 inline-block text-[13px] font-semibold text-brand-ink">Ещё {{ billing.kpi.expiring.length - expiring.length }} в базе клиентов</RouterLink>

          <div class="mt-4 grid gap-2 border-t border-line pt-4">
            <RouterLink :to="{ name: 'admin-halls' }" class="flex items-center gap-2.5 rounded-xl border border-line bg-surface-2 p-3 text-[13px] transition-colors hover:border-line-strong">
              <UiIcon name="door" :class="halls.pending.length ? 'text-warn' : 'text-ok'" />
              <span class="flex-1">{{ halls.pending.length ? `Брони ждут подтверждения: ${halls.pending.length}` : 'Все брони подтверждены' }}</span>
              <UiIcon name="chevron-right" class="text-faint" :size="16" />
            </RouterLink>
            <RouterLink :to="{ name: 'admin-integrations' }" class="flex items-center gap-2.5 rounded-xl border border-line bg-surface-2 p-3 text-[13px] transition-colors hover:border-line-strong">
              <UiIcon :name="integ.stats.failed ? 'alert' : 'plug'" :class="integ.stats.failed ? 'text-bad' : 'text-ok'" />
              <span class="flex-1">{{ integ.stats.failed ? `Сбои доставки вебхуков: ${integ.stats.failed}` : 'Интеграции работают штатно' }}</span>
              <UiIcon name="chevron-right" class="text-faint" :size="16" />
            </RouterLink>
          </div>
        </div>

      </div>
    </section>
  </div>
</template>
