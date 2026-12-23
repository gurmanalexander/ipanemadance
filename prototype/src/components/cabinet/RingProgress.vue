<script setup lang="ts">
import { computed } from 'vue'

// Кольцевой индикатор остатка занятий.
const props = withDefaults(defineProps<{ value: number; total: number; size?: number; muted?: boolean }>(), { size: 132 })
const R = 52
const C = 2 * Math.PI * R
const part = computed(() => (props.total ? Math.min(1, Math.max(0, props.value / props.total)) : 0))
</script>

<template>
  <div class="relative shrink-0" :style="{ width: `${size}px`, height: `${size}px` }" role="img" :aria-label="`Осталось ${value} из ${total}`">
    <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90">
      <defs>
        <linearGradient id="ring-grad" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="var(--brand)" /><stop offset="1" stop-color="var(--coral)" /></linearGradient>
      </defs>
      <circle cx="60" cy="60" :r="R" fill="none" stroke="var(--surface-3)" stroke-width="10" />
      <circle cx="60" cy="60" :r="R" fill="none" :stroke="muted ? 'var(--faint)' : 'url(#ring-grad)'" stroke-width="10" stroke-linecap="round" :stroke-dasharray="`${C * part} ${C}`" style="transition: stroke-dasharray 0.6s cubic-bezier(0.2, 0.7, 0.2, 1)" />
    </svg>
    <div class="absolute inset-0 flex flex-col items-center justify-center">
      <span class="tabular font-display text-[34px] font-extrabold leading-none">{{ value }}</span>
      <span class="tabular mt-1 text-[11.5px] text-muted">из {{ total }}</span>
    </div>
  </div>
</template>
