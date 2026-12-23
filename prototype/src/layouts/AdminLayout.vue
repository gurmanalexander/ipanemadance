<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { db } from '@/api/db'
import BrandLogo from '@/components/BrandLogo.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'
import { useHalls } from '@/stores/halls'
import { useIntegrations } from '@/stores/integrations'

const route = useRoute()
const integ = useIntegrations()
const halls = useHalls()

const newLeads = computed(() => db.leads.filter((l) => l.stage === 'new').length)
const NAV = computed<{ name: string; label: string; icon: IconName; badge?: number; tone?: string }[]>(() => [
  { name: 'admin', label: 'Обзор', icon: 'chart' },
  { name: 'admin-leads', label: 'Заявки', icon: 'kanban', badge: newLeads.value, tone: 'bg-sky text-white' },
  { name: 'admin-clients', label: 'Клиенты', icon: 'users' },
  { name: 'admin-schedule', label: 'Расписание', icon: 'calendar' },
  { name: 'admin-halls', label: 'Залы и аренда', icon: 'door', badge: halls.pending.length, tone: 'bg-sun text-black' },
  { name: 'admin-integrations', label: 'Интеграции', icon: 'plug', badge: integ.stats.failed, tone: 'bg-bad text-white' },
  { name: 'admin-architecture', label: 'Под капотом', icon: 'layers' },
])
</script>

<template>
  <div class="mx-auto flex min-h-[calc(100dvh-40px)] w-full max-w-[1440px]">
    <aside class="sticky top-0 hidden h-[calc(100dvh-40px)] w-[236px] shrink-0 flex-col border-r border-line p-4 lg:flex">
      <RouterLink :to="{ name: 'admin' }" class="px-2 py-1"><BrandLogo sub="platform" /></RouterLink>
      <nav class="mt-6 grid gap-0.5" aria-label="Разделы CRM">
        <RouterLink v-for="n in NAV" :key="n.name" :to="{ name: n.name }" class="flex h-10 items-center gap-3 rounded-xl px-3 text-sm font-semibold text-muted transition-colors hover:bg-surface-2 hover:text-ink" :class="{ '!bg-surface-2 !text-ink': route.name === n.name }">
          <UiIcon :name="n.icon" :class="route.name === n.name ? 'text-brand-ink' : ''" />
          <span class="flex-1">{{ n.label }}</span>
          <span v-if="n.badge" class="tabular grid h-5 min-w-5 place-items-center rounded-full px-1.5 text-[11px] font-bold" :class="n.tone">{{ n.badge }}</span>
        </RouterLink>
      </nav>
      <div class="mt-auto">
        <div class="rounded-2xl border border-line bg-surface p-3">
          <div class="flex items-center gap-2 text-xs font-semibold" :class="integ.stats.inFlight ? 'text-sun' : integ.stats.failed ? 'text-bad' : 'text-ok'">
            <i class="dot dot-live" /> {{ integ.stats.inFlight ? `Доставляется: ${integ.stats.inFlight}` : integ.stats.failed ? `Сбоев: ${integ.stats.failed}` : 'Интеграции в норме' }}
          </div>
          <div class="tabular mt-1.5 text-[11.5px] text-faint">Успешность {{ integ.stats.successRate }}% · ср. {{ integ.stats.avgMs }} мс</div>
        </div>
        <div class="mt-3 flex items-center gap-2.5 px-1">
          <UiAvatar name="Ольга Админ" :hue="200" :size="34" />
          <div class="min-w-0 leading-tight"><div class="truncate text-sm font-semibold">Ольга</div><div class="text-[11.5px] text-faint">Администратор</div></div>
        </div>
      </div>
    </aside>

    <div class="min-w-0 flex-1">
      <!-- мобильная навигация CRM -->
      <nav class="scroll-x sticky top-0 z-30 flex gap-1 border-b border-line bg-bg/90 px-3 py-2 backdrop-blur lg:hidden" aria-label="Разделы CRM">
        <RouterLink v-for="n in NAV" :key="n.name" :to="{ name: n.name }" class="chip shrink-0" :class="{ 'chip-active': route.name === n.name }">
          <UiIcon :name="n.icon" :size="15" />{{ n.label }}
          <span v-if="n.badge" class="tabular grid h-[18px] min-w-[18px] place-items-center rounded-full px-1 text-[10.5px] font-bold" :class="n.tone">{{ n.badge }}</span>
        </RouterLink>
      </nav>
      <main class="p-4 pb-16 sm:p-6 lg:p-8">
        <slot />
      </main>
    </div>
  </div>
</template>
