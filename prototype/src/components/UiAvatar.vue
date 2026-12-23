<script setup lang="ts">
import { computed } from 'vue'
import { initials } from '@/lib/format'

// Аватар-градиент с инициалами: фотографий в демо нет намеренно (никаких чужих изображений).
const props = withDefaults(defineProps<{ name: string; hue?: number; size?: number; ring?: boolean }>(), { size: 40 })
const h = computed(() => {
  if (props.hue !== undefined) return props.hue
  let x = 0
  for (const ch of props.name) x = (x * 31 + ch.charCodeAt(0)) % 360
  return x
})
</script>

<template>
  <span
    class="inline-flex shrink-0 select-none items-center justify-center rounded-full font-display font-bold text-white"
    :class="ring ? 'ring-2 ring-surface' : ''"
    :style="{ width: `${size}px`, height: `${size}px`, fontSize: `${Math.round(size * 0.34)}px`, background: `linear-gradient(135deg, hsl(${h} 85% 58%), hsl(${(h + 42) % 360} 88% 46%))` }"
    :title="name"
    >{{ initials(name) }}</span
  >
</template>
