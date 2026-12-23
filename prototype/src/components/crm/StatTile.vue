<script setup lang="ts">
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'

// KPI-плитка: подпись, значение, дельта к прошлому периоду (цвет = направление × «рост — это хорошо»).
defineProps<{ label: string; value: string; icon: IconName; delta?: number; deltaLabel?: string; hint?: string; meter?: number }>()
</script>

<template>
  <div class="card card-pad flex min-w-0 flex-col">
    <div class="flex items-center gap-2 text-[12.5px] font-semibold text-muted"><UiIcon :name="icon" :size="15" class="text-faint" /><span class="truncate">{{ label }}</span></div>
    <div class="tabular mt-3 whitespace-nowrap font-display text-[22px] font-bold leading-none tracking-tight">{{ value }}</div>
    <div v-if="meter !== undefined" class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface-3" role="img" :aria-label="`${meter}%`"><span class="block h-full rounded-full bg-brand" :style="{ width: `${Math.min(100, meter)}%` }" /></div>
    <div class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-0.5 pt-3 text-xs">
      <span v-if="delta !== undefined" class="tabular inline-flex items-center gap-0.5 font-bold" :class="delta >= 0 ? 'text-ok' : 'text-bad'">{{ delta >= 0 ? '↑' : '↓' }} {{ Math.abs(delta) }}%</span>
      <span class="text-faint">{{ delta !== undefined ? deltaLabel : hint }}</span>
    </div>
  </div>
</template>
