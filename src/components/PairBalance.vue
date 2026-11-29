<script setup lang="ts">
import { computed } from 'vue'

// Баланс партнёров и партнёрш в группе — ключевая метрика для парных танцев.
const props = defineProps<{ leaders: number; followers: number; capacity: number; solo?: boolean; compact?: boolean }>()
const booked = computed(() => props.leaders + props.followers)
const pctL = computed(() => (props.capacity ? (props.leaders / props.capacity) * 100 : 0))
const pctF = computed(() => (props.capacity ? (props.followers / props.capacity) * 100 : 0))
const need = computed(() => {
  if (props.solo) return null
  const d = props.followers - props.leaders
  if (Math.abs(d) < 3) return null
  return d > 0 ? 'нужны партнёры' : 'нужны партнёрши'
})
</script>

<template>
  <div>
    <div class="flex h-1.5 overflow-hidden rounded-full bg-surface-3" role="img" :aria-label="solo ? `Занято ${booked} из ${capacity}` : `Партнёров ${leaders}, партнёрш ${followers}, всего мест ${capacity}`">
      <template v-if="solo">
        <span class="h-full bg-violet" :style="{ width: `${pctL + pctF}%` }" />
      </template>
      <template v-else>
        <span class="h-full bg-sky" :style="{ width: `${pctL}%` }" />
        <span class="h-full bg-brand" :style="{ width: `${pctF}%`, marginLeft: leaders && followers ? '2px' : 0 }" />
      </template>
    </div>
    <div v-if="!compact" class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11.5px] text-muted">
      <template v-if="solo"><span class="tabular">{{ booked }} из {{ capacity }}</span></template>
      <template v-else>
        <span class="inline-flex items-center gap-1"><i class="dot text-sky" style="width: 6px; height: 6px" /> партнёры <b class="tabular font-semibold text-ink">{{ leaders }}</b></span>
        <span class="inline-flex items-center gap-1"><i class="dot text-brand" style="width: 6px; height: 6px" /> партнёрши <b class="tabular font-semibold text-ink">{{ followers }}</b></span>
        <span v-if="need" class="font-semibold text-sun">{{ need }}</span>
      </template>
    </div>
  </div>
</template>
