<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { addDays, fmtDateShort } from '@/lib/dates'
import { money } from '@/lib/format'
import { useUi } from '@/stores/ui'

// Выручка по неделям: столбцы со стеком (абонементы / аренда / прочее). Инлайн-SVG без библиотек.
// Оттенки серий подобраны отдельно для тёмной и светлой поверхности и проверены на различимость (в т.ч. при дальтонизме).
interface Week { from: string; label: string; subscriptions: number; rent: number; other: number; total: number }
const props = defineProps<{ data: Week[] }>()
const ui = useUi()

const SERIES = computed(() => {
  const dark = ui.theme === 'dark'
  return [
    { key: 'subscriptions' as const, label: 'Абонементы', color: dark ? '#ff0096' : '#f0008d' },
    { key: 'rent' as const, label: 'Аренда залов', color: dark ? '#cf8a1f' : '#c97a00' },
    { key: 'other' as const, label: 'Пробные и сертификаты', color: dark ? '#4b8fe8' : '#2d7fe0' },
  ]
})

const box = ref<HTMLElement | null>(null)
const width = ref(640)
let ro: ResizeObserver | undefined
onMounted(() => {
  if (!box.value) return
  width.value = box.value.clientWidth
  ro = new ResizeObserver(([e]) => (width.value = Math.round(e.contentRect.width)))
  ro.observe(box.value)
})
onBeforeUnmount(() => ro?.disconnect())

const H = 250
const M = { top: 10, right: 4, bottom: 26, left: 58 }
const view = ref<'chart' | 'table'>('chart')
const active = ref<number | null>(null)

const yMax = computed(() => {
  const max = Math.max(1, ...props.data.map((d) => d.total))
  const step = [10_000, 20_000, 25_000, 50_000, 100_000, 200_000, 250_000, 500_000].find((s) => max / s <= 4) ?? 1_000_000
  return { step, top: Math.ceil(max / step) * step }
})
const ticks = computed(() => Array.from({ length: Math.round(yMax.value.top / yMax.value.step) + 1 }, (_, i) => i * yMax.value.step))
const innerW = computed(() => Math.max(120, width.value - M.left - M.right))
const innerH = H - M.top - M.bottom
const band = computed(() => innerW.value / props.data.length)
const barW = computed(() => Math.min(24, Math.max(8, band.value * 0.56)))
const y = (v: number) => M.top + innerH - (v / yMax.value.top) * innerH
const labelEvery = computed(() => (band.value < 44 ? (band.value < 26 ? 3 : 2) : 1))
const tick = (v: number) => (v === 0 ? '0' : `${v / 1000} тыс`)

const GAP = 2
const bars = computed(() =>
  props.data.map((d, i) => {
    const x = M.left + band.value * i + (band.value - barW.value) / 2
    let acc = 0
    const parts = SERIES.value.filter((s) => d[s.key] > 0)
    const segs = parts.map((s, idx) => {
      const y0 = y(acc)
      acc += d[s.key]
      const y1 = y(acc)
      const bottom = y0 - (idx === 0 ? 0 : GAP) // 2px зазор цвета поверхности между сегментами
      const h = Math.max(1, bottom - y1)
      const r = idx === parts.length - 1 ? Math.min(4, h, barW.value / 2) : 0 // скругляем только верхний (data-end) сегмент
      const w = barW.value
      const path = r ? `M${x},${y1 + h}V${y1 + r}Q${x},${y1} ${x + r},${y1}H${x + w - r}Q${x + w},${y1} ${x + w},${y1 + r}V${y1 + h}Z` : `M${x},${y1}h${w}v${h}h${-w}Z`
      return { key: s.key, color: s.color, path }
    })
    return { i, x, cx: x + barW.value / 2, segs }
  }),
)

const TIP_W = 204
const tip = computed(() => {
  if (active.value === null) return null
  const d = props.data[active.value]
  const b = bars.value[active.value]
  // тултип встаёт сбоку от столбца, чтобы не закрывать ни его, ни легенду
  const side = b.cx < width.value / 2 ? b.cx + band.value / 2 + 6 : b.cx - band.value / 2 - 6 - TIP_W
  const left = Math.min(Math.max(side, 0), Math.max(0, width.value - TIP_W))
  return { d, left, range: `${fmtDateShort(d.from)} – ${fmtDateShort(addDays(d.from, 6))}` }
})
const total = computed(() => props.data.reduce((s, d) => s + d.total, 0))
const best = computed(() => props.data.reduce((a, b) => (b.total > a.total ? b : a), props.data[0]))
const summary = computed(() => `Выручка за ${props.data.length} недель: всего ${money(total.value)}, максимум ${money(best.value.total)} за неделю с ${fmtDateShort(best.value.from)}.`)
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-2">
      <ul class="flex flex-wrap gap-x-4 gap-y-1 text-[12.5px] text-muted" aria-label="Легенда">
        <li v-for="s in SERIES" :key="s.key" class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px]" :style="{ background: s.color }" />{{ s.label }}</li>
      </ul>
      <div class="ml-auto flex rounded-lg border border-line p-0.5 text-xs font-semibold" role="tablist" aria-label="Вид">
        <button role="tab" :aria-selected="view === 'chart'" class="h-6 rounded-md px-2" :class="view === 'chart' ? 'bg-surface-3 text-ink' : 'text-muted'" @click="view = 'chart'">График</button>
        <button role="tab" :aria-selected="view === 'table'" class="h-6 rounded-md px-2" :class="view === 'table' ? 'bg-surface-3 text-ink' : 'text-muted'" @click="view = 'table'">Таблица</button>
      </div>
    </div>

    <div v-show="view === 'chart'" ref="box" class="relative" @pointerleave="active = null">
      <svg :width="width" :height="H" role="img" :aria-label="summary" class="block">
        <g v-for="t in ticks" :key="t">
          <line :x1="M.left" :x2="width - M.right" :y1="y(t)" :y2="y(t)" stroke="var(--line)" stroke-width="1" />
          <text :x="M.left - 8" :y="y(t) + 4" text-anchor="end" fill="var(--faint)" font-size="11" class="tabular">{{ tick(t) }}</text>
        </g>
        <rect v-if="active !== null" :x="M.left + band * active" :y="M.top" :width="band" :height="innerH" fill="var(--surface-2)" rx="6" />
        <g v-for="b in bars" :key="b.i">
          <path v-for="s in b.segs" :key="s.key" :d="s.path" :fill="s.color" :opacity="active === null || active === b.i ? 1 : 0.5" />
          <text v-if="(data.length - 1 - b.i) % labelEvery === 0" :x="b.cx" :y="H - 8" text-anchor="middle" :fill="active === b.i ? 'var(--text)' : 'var(--faint)'" font-size="11" class="tabular">{{ data[b.i].label }}</text>
          <!-- область наведения шире столбца: вся полоса недели -->
          <rect
            :x="M.left + band * b.i" :y="M.top" :width="band" :height="innerH + M.bottom" fill="transparent" tabindex="0" class="cursor-pointer outline-none"
            :aria-label="`Неделя с ${fmtDateShort(data[b.i].from)}: ${money(data[b.i].total)}`"
            @pointerenter="active = b.i" @pointerdown="active = b.i" @focus="active = b.i" @blur="active = null"
          />
        </g>
      </svg>
      <div v-if="tip" class="pointer-events-none absolute z-10 rounded-xl border border-line-strong bg-surface-2 p-3 shadow-pop" :style="{ left: `${tip.left}px`, top: `${M.top + 2}px`, width: `${TIP_W}px` }">
        <div class="text-[11.5px] text-muted">{{ tip.range }}</div>
        <div class="tabular mt-0.5 text-base font-bold">{{ money(tip.d.total) }}</div>
        <ul class="mt-2 space-y-1 text-[12.5px]">
          <li v-for="s in SERIES" :key="s.key" class="flex items-center gap-2 whitespace-nowrap">
            <i class="h-0.5 w-3 shrink-0 rounded-full" :style="{ background: s.color }" />
            <b class="tabular font-semibold">{{ money(tip.d[s.key]) }}</b>
            <span class="truncate text-muted">{{ s.label.split(' ')[0] }}</span>
          </li>
        </ul>
      </div>
    </div>

    <div v-if="view === 'table'" class="scroll-x max-h-[250px] overflow-y-auto">
      <table class="table">
        <thead><tr><th>Неделя с</th><th v-for="s in SERIES" :key="s.key" class="!text-right">{{ s.label }}</th><th class="!text-right">Итого</th></tr></thead>
        <tbody>
          <tr v-for="d in [...data].reverse()" :key="d.from">
            <td class="whitespace-nowrap">{{ fmtDateShort(d.from) }}</td>
            <td v-for="s in SERIES" :key="s.key" class="tabular text-right">{{ money(d[s.key]) }}</td>
            <td class="tabular text-right font-semibold">{{ money(d.total) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
