<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'

// Абстрактные «ленты» — метафора танца. Чистый SVG, пересчёт кривых в requestAnimationFrame.
// При prefers-reduced-motion и вне экрана анимация не запускается.
const W = 760
const H = 640
const RIBBONS = [
  { seed: 0.4, lines: 26, cy: 0.5, amp: 120, twist: 96, grad: 'rib-a', speed: 1 },
  { seed: 2.7, lines: 18, cy: 0.56, amp: 150, twist: 70, grad: 'rib-b', speed: 0.7 },
]

function build(t: number) {
  const out: { d: string; grad: string; opacity: number }[] = []
  for (const r of RIBBONS) {
    const tt = t * r.speed
    for (let i = 0; i < r.lines; i++) {
      const u = i / (r.lines - 1) - 0.5
      let d = ''
      for (let x = -20; x <= W + 20; x += 14) {
        const base = H * r.cy + r.amp * Math.sin(x * 0.0062 + tt * 0.55 + r.seed) + r.amp * 0.42 * Math.sin(x * 0.0135 - tt * 0.38 + r.seed * 2)
        const width = r.twist * Math.sin(x * 0.0078 + tt * 0.47 + r.seed * 3) + 14
        const y = base + u * width * 2
        d += `${x < 0 ? 'M' : 'L'}${x} ${y.toFixed(1)}`
      }
      out.push({ d, grad: r.grad, opacity: 0.2 + (0.5 - Math.abs(u)) * 1.3 })
    }
  }
  return out
}

const paths = shallowRef(build(1.6))
const root = ref<SVGSVGElement | null>(null)
let raf = 0
let visible = true
let last = 0
let io: IntersectionObserver | undefined

function frame(now: number) {
  raf = requestAnimationFrame(frame)
  if (!visible || document.hidden || now - last < 33) return
  last = now
  paths.value = build(1.6 + now / 1000)
}
onMounted(() => {
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
  if (root.value && 'IntersectionObserver' in window) {
    io = new IntersectionObserver(([e]) => (visible = e.isIntersecting))
    io.observe(root.value)
  }
  raf = requestAnimationFrame(frame)
})
onBeforeUnmount(() => {
  cancelAnimationFrame(raf)
  io?.disconnect()
})
</script>

<template>
  <svg ref="root" :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="xMidYMid slice" fill="none" aria-hidden="true">
    <defs>
      <linearGradient id="rib-a" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" style="stop-color: var(--brand); stop-opacity: 0" />
        <stop offset="0.25" style="stop-color: var(--brand)" />
        <stop offset="0.7" style="stop-color: var(--coral)" />
        <stop offset="1" style="stop-color: var(--sun)" />
      </linearGradient>
      <linearGradient id="rib-b" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" style="stop-color: var(--violet); stop-opacity: 0" />
        <stop offset="0.35" style="stop-color: var(--violet)" />
        <stop offset="1" style="stop-color: var(--brand)" />
      </linearGradient>
    </defs>
    <path v-for="(p, i) in paths" :key="i" :d="p.d" :stroke="`url(#${p.grad})`" stroke-width="1.25" stroke-linecap="round" :opacity="p.opacity" />
  </svg>
</template>
