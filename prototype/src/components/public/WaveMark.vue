<script setup lang="ts">
import { computed } from 'vue'

// Статичный декоративный «след движения» в цвете направления.
const props = withDefaults(defineProps<{ color: string; variant?: number; lines?: number }>(), { variant: 0, lines: 9 })
const paths = computed(() => {
  const out: string[] = []
  const f = 0.016 + (props.variant % 4) * 0.004
  const ph = props.variant * 1.3
  for (let i = 0; i < props.lines; i++) {
    const u = i / (props.lines - 1) - 0.5
    let d = ''
    for (let x = 0; x <= 320; x += 10) {
      const y = 80 + 34 * Math.sin(x * f + ph) + u * 2 * (26 * Math.sin(x * f * 0.8 + ph * 2) + 8)
      d += `${x === 0 ? 'M' : 'L'}${x} ${y.toFixed(1)}`
    }
    out.push(d)
  }
  return out
})
</script>

<template>
  <svg viewBox="0 0 320 160" preserveAspectRatio="none" fill="none" aria-hidden="true">
    <path v-for="(d, i) in paths" :key="i" :d="d" :stroke="color" stroke-width="1.2" stroke-linecap="round" :opacity="0.25 + (0.5 - Math.abs(i / (lines - 1) - 0.5)) * 1.1" />
  </svg>
</template>
