<script setup lang="ts">
import { computed } from 'vue'
import { hashHex } from '@/lib/format'

// Декоративный «QR» для входа: матрица 21×21, детерминированно построенная из идентификатора.
// В проде здесь будет настоящий QR с короткоживущим подписанным токеном.
const props = defineProps<{ value: string }>()
const N = 21
const cells = computed(() => {
  const bits = hashHex(`qr:${props.value}`, 120)
  const inFinder = (r: number, c: number) => (r < 8 && c < 8) || (r < 8 && c >= N - 8) || (r >= N - 8 && c < 8)
  const out: { x: number; y: number }[] = []
  for (let r = 0; r < N; r++) {
    for (let c = 0; c < N; c++) {
      if (inFinder(r, c)) continue
      const i = r * N + c
      const nibble = parseInt(bits[i % bits.length], 16)
      if ((nibble >> (i % 4)) & 1 || (r === 6 && c % 2 === 0) || (c === 6 && r % 2 === 0)) out.push({ x: c, y: r })
    }
  }
  return out
})
const finders = [
  [0, 0],
  [N - 7, 0],
  [0, N - 7],
]
</script>

<template>
  <svg :viewBox="`-2 -2 ${N + 4} ${N + 4}`" class="rounded-2xl bg-white" role="img" aria-label="QR-код для входа в студию" shape-rendering="crispEdges">
    <rect v-for="(c, i) in cells" :key="i" :x="c.x" :y="c.y" width="1" height="1" fill="#17101d" />
    <g v-for="([x, y], i) in finders" :key="`f${i}`">
      <rect :x="x" :y="y" width="7" height="7" fill="#17101d" />
      <rect :x="x + 1" :y="y + 1" width="5" height="5" fill="#fff" />
      <rect :x="x + 2" :y="y + 2" width="3" height="3" fill="#17101d" />
    </g>
  </svg>
</template>
