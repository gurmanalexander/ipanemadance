<script setup lang="ts">
import { computed, ref } from 'vue'
import { db } from '@/api/db'
import type { Plan } from '@/domain/types'
import { money, nPlural, VISITS } from '@/lib/format'
import { useUi } from '@/stores/ui'
import UiIcon from '@/components/UiIcon.vue'

// Калькулятор: «сколько раз в неделю хотите танцевать» → самый выгодный набор абонементов на месяц.
const ui = useUi()
const perWeek = ref(2)
const OPTIONS = [1, 2, 3, 4, 5]

const packs30 = computed(() => db.plans.filter((p) => p.kind === 'pack' && p.days === 30))
const longPack = computed(() => db.plans.find((p) => p.kind === 'pack' && p.days > 30))
const basePerVisit = computed(() => {
  const p = packs30.value[0]
  return p ? p.price / p.visits : 0
})

/** Самая дешёвая комбинация 30-дневных абонементов, покрывающая need занятий */
const pick = computed(() => {
  const need = perWeek.value * 4
  let best: { plans: Plan[]; price: number; visits: number } | null = null
  const walk = (i: number, plans: Plan[], price: number, visits: number) => {
    if (visits >= need) {
      if (!best || price < best.price || (price === best.price && visits > best.visits)) best = { plans: [...plans], price, visits }
      return
    }
    for (let k = i; k < packs30.value.length; k++) {
      const p = packs30.value[k]
      plans.push(p)
      walk(k, plans, price + p.price, visits + p.visits)
      plans.pop()
    }
  }
  walk(0, [], 0, 0)
  return best as { plans: Plan[]; price: number; visits: number } | null
})
const perVisit = computed(() => (pick.value ? Math.round(pick.value.price / pick.value.visits) : 0))
const saving = computed(() => (basePerVisit.value && perVisit.value ? Math.round((1 - perVisit.value / basePerVisit.value) * 100) : 0))

/** Абонемент на 90 дней выгоден тем, кто ходит около двух раз в неделю */
const longOffer = computed(() => {
  const lp = longPack.value
  if (!lp || !pick.value) return null
  const months = lp.days / 30
  const needLong = perWeek.value * 4 * months
  if (needLong > lp.visits + 2 || needLong < lp.visits * 0.75) return null
  const diff = pick.value.price * months - lp.price
  return diff > 0 ? { plan: lp, diff } : null
})
</script>

<template>
  <div class="card overflow-hidden">
    <div class="grid md:grid-cols-[1.1fr_1fr]">
      <div class="card-pad md:p-8">
        <p class="eyebrow">Калькулятор</p>
        <h3 class="mt-3 text-xl font-bold sm:text-2xl">Сколько раз в неделю хотите танцевать?</h3>
        <div class="mt-5 grid grid-cols-5 gap-2" role="radiogroup" aria-label="Занятий в неделю">
          <button
            v-for="n in OPTIONS"
            :key="n"
            role="radio"
            :aria-checked="perWeek === n"
            class="tabular h-14 rounded-2xl border font-display text-lg font-bold transition-all"
            :class="perWeek === n ? 'border-transparent text-white shadow-lg' : 'border-line bg-surface-2 text-muted hover:border-line-strong hover:text-ink'"
            :style="perWeek === n ? 'background: linear-gradient(135deg, var(--brand), var(--coral))' : ''"
            @click="perWeek = n"
          >
            {{ n }}{{ n === 5 ? '+' : '' }}
          </button>
        </div>
        <p class="mt-4 text-sm text-muted">Это примерно <b class="tabular text-ink">{{ nPlural(perWeek * 4, VISITS) }}</b> в месяц. Абонемент действует на все направления, так что можно совмещать зук, бачату и стретчинг.</p>
      </div>
      <div v-if="pick" class="border-t border-line bg-surface-2 p-5 md:border-l md:border-t-0 md:p-8">
        <p class="text-xs font-bold uppercase tracking-widest text-faint">Вам подойдёт</p>
        <div class="mt-2 font-display text-xl font-bold sm:text-2xl">{{ pick.plans.map((p) => p.title).join(' + ') }}</div>
        <div class="mt-4 flex flex-wrap items-end gap-x-6 gap-y-2">
          <div>
            <div class="tabular font-display text-3xl font-extrabold">{{ money(pick.price) }}</div>
            <div class="text-xs text-muted">в месяц</div>
          </div>
          <div>
            <div class="tabular text-lg font-bold">{{ money(perVisit) }}</div>
            <div class="text-xs text-muted">за занятие<span v-if="saving > 0" class="ml-1.5 font-semibold text-ok">−{{ saving }}%</span></div>
          </div>
        </div>
        <p v-if="longOffer" class="mt-4 flex gap-2 rounded-xl bg-ok/10 p-3 text-[13px] text-ok">
          <UiIcon name="sparkles" :size="16" class="mt-0.5" />
          <span>На три месяца выгоднее «{{ longOffer.plan.title }}» за {{ money(longOffer.plan.price) }}: экономия {{ money(longOffer.diff) }}.</span>
        </p>
        <div class="mt-5 flex flex-wrap gap-2">
          <button v-for="(p, i) in [...new Set(pick.plans)]" :key="p.id" class="btn" :class="i === 0 ? 'btn-primary' : 'btn-soft'" @click="ui.openCheckout({ kind: 'plan', planId: p.id })">Купить «{{ p.title }}»</button>
          <button v-if="longOffer" class="btn btn-soft" @click="ui.openCheckout({ kind: 'plan', planId: longOffer.plan.id })">Купить «{{ longOffer.plan.title }}»</button>
        </div>
      </div>
    </div>
  </div>
</template>
