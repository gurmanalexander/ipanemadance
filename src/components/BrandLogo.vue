<script setup lang="ts">
withDefaults(defineProps<{ compact?: boolean; sub?: string }>(), {})
</script>

<template>
  <span class="inline-flex items-center gap-2.5">
    <span class="relative grid h-9 w-9 shrink-0 place-items-center rounded-[12px] text-white" style="background: linear-gradient(135deg, var(--brand), var(--coral))">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M3 15c3.5-6 5.5-6 9 0s5.5 6 9 0" /><circle cx="12" cy="5.5" r="1.8" fill="currentColor" stroke="none" /></svg>
    </span>
    <span v-if="!compact" class="flex flex-col leading-none">
      <span class="font-display text-[17px] font-extrabold lowercase tracking-tight">ipanema</span>
      <span class="mt-1 text-[10px] font-semibold uppercase tracking-[0.2em] text-muted">{{ sub ?? 'dance studio' }}</span>
    </span>
  </span>
</template>
