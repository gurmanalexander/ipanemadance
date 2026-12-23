<script setup lang="ts">
import { computed, ref } from 'vue'
import { STUDIO } from '@/api/catalog'
import { db } from '@/api/db'
import PlanCalculator from '@/components/public/PlanCalculator.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'
import { diffDays, fmtDate, today } from '@/lib/dates'
import { DAYS, money, nPlural, plural, VISITS } from '@/lib/format'
import { SUB_STATUS, useBilling } from '@/stores/billing'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'

const ui = useUi()
const auth = useSession()
const billing = useBilling()

const trial = computed(() => db.plans.find((p) => p.kind === 'trial'))
const packs = computed(() => db.plans.filter((p) => p.kind === 'pack'))
const basePerVisit = computed(() => (packs.value[0] ? packs.value[0].price / packs.value[0].visits : 0))
const cards = computed(() =>
  packs.value.map((p) => {
    const perVisit = Math.round(p.price / p.visits)
    return { plan: p, perVisit, saving: basePerVisit.value ? Math.round((1 - perVisit / basePerVisit.value) * 100) : 0, perWeek: Math.max(1, Math.round((p.visits / p.days) * 7)), hit: p.badge === 'Хит' }
  }),
)

// текущий абонемент ученика
const sub = computed(() => (auth.clientId ? billing.currentSub(auth.clientId) : null))
const subInfo = computed(() => {
  const s = sub.value
  if (!s) return null
  const plan = billing.plan(s.planId)
  const until = s.status === 'pending' ? `активировать до ${fmtDate(s.activateBy)}` : s.expiresAt ? `действует до ${fmtDate(s.expiresAt)}` : ''
  const daysLeft = s.expiresAt ? diffDays(s.expiresAt, today()) : null
  return { plan, until, daysLeft, pct: Math.round((s.visitsLeft / s.visitsTotal) * 100), status: SUB_STATUS[s.status] }
})

const RULES: { icon: IconName; title: string; text: string }[] = [
  { icon: 'layers', title: 'Все направления', text: 'Абонемент действует на все направления и открытые группы студии: зук, бачата, ламбада, женский стиль, стретчинг.' },
  { icon: 'bolt', title: 'Активация посещением', text: 'Срок начинает идти с первого занятия. На активацию первого абонемента есть 14 дней, следующих — 7.' },
  { icon: 'user', title: 'Только для вас', text: 'Абонемент именной. При необходимости его можно переоформить на другого человека — по правилам студии.' },
  { icon: 'refresh', title: 'Занятия не сгорают по вине студии', text: 'Если занятие отменено по инициативе студии, оно автоматически возвращается на баланс.' },
  { icon: 'wallet', title: 'Рассрочка', text: 'Абонемент можно оплатить частями. Подробности подскажет администратор.' },
  { icon: 'clock', title: 'Отмена записи', text: 'Отмените запись в кабинете не позднее чем за 3 часа до начала — занятие вернётся на баланс.' },
]

// подарочный сертификат
const NOMINALS = [1000, 3000, 5000, 10000]
const MIN_CERT = 500
const nominal = ref<number | 'custom'>(3000)
const custom = ref<number | null>(2000)
const certAmount = computed(() => (nominal.value === 'custom' ? Math.floor(custom.value ?? 0) : nominal.value))
const certValid = computed(() => certAmount.value >= MIN_CERT && certAmount.value <= 100000)
function buyCertificate() {
  if (certValid.value) ui.openCheckout({ kind: 'certificate', amount: certAmount.value })
}
</script>

<template>
  <div class="container-x py-8 md:py-12">
    <header class="max-w-3xl">
      <p class="eyebrow max-md:hidden">Абонементы</p>
      <h1 class="h-display text-[clamp(1.75rem,5vw,3.4rem)] md:mt-3">Один абонемент — все танцы</h1>
      <p class="mt-4 text-[15px] text-muted max-md:hidden sm:text-base">Никаких отдельных цен за направления: покупаете занятия и ходите в любые группы. Оплата онлайн, абонемент сразу появляется в личном кабинете.</p>
    </header>

    <!-- текущий абонемент ученика -->
    <section v-if="auth.me && subInfo && sub" class="card mt-7 flex flex-wrap items-center gap-x-8 gap-y-4 p-5">
      <div class="relative grid h-16 w-16 shrink-0 place-items-center rounded-full" :style="{ background: `conic-gradient(var(--brand) ${subInfo.pct}%, var(--surface-3) 0)` }">
        <span class="tabular grid h-12 w-12 place-items-center rounded-full bg-surface font-display text-base font-extrabold">{{ sub.visitsLeft }}</span>
      </div>
      <div class="min-w-0 flex-1 basis-56">
        <div class="flex flex-wrap items-center gap-2"><b class="text-base">Ваш абонемент · {{ subInfo.plan.title }}</b><span class="badge" :class="subInfo.status.badge">{{ subInfo.status.label }}</span></div>
        <p class="mt-1 text-sm text-muted">Осталось {{ nPlural(sub.visitsLeft, VISITS) }} из {{ sub.visitsTotal }}<template v-if="subInfo.until">, {{ subInfo.until }}</template><template v-if="subInfo.daysLeft !== null && subInfo.daysLeft <= 5 && subInfo.daysLeft >= 0"> — <span class="font-semibold text-sun">осталось {{ nPlural(subInfo.daysLeft, DAYS) }}</span></template>.</p>
      </div>
      <RouterLink :to="{ name: 'cabinet' }" class="btn btn-soft">В кабинет</RouterLink>
    </section>

    <!-- пробный -->
    <section v-if="trial && !sub" class="relative mt-7 overflow-hidden rounded-[28px] p-6 text-white sm:p-8" style="background: linear-gradient(120deg, #ff0096 0%, #ff6a3d 70%, #ffb23e 120%)">
      <div class="relative flex flex-wrap items-center justify-between gap-x-10 gap-y-5">
        <div class="max-w-xl">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-white/80">Для новых учеников</p>
          <h2 class="mt-2 text-2xl font-extrabold sm:text-3xl">{{ trial.title }} за {{ trial.price }} ₽</h2>
          <p class="mt-2.5 text-[15px] text-white/85">Одно занятие в любой группе для начинающих. Использовать можно в течение {{ nPlural(trial.days, DAYS) }} — партнёр и опыт не нужны.</p>
        </div>
        <div class="flex flex-wrap gap-2.5">
          <button class="btn btn-lg bg-white text-[#1b1222] hover:bg-white/90" @click="ui.openTrial()">Записаться на пробный</button>
          <RouterLink :to="{ name: 'schedule' }" class="btn btn-lg border-white/50 text-white hover:bg-white/10">Выбрать занятие</RouterLink>
        </div>
      </div>
    </section>

    <!-- тарифы -->
    <section class="m-rail mt-5 grid gap-4 max-md:pt-1 sm:grid-cols-2 xl:grid-cols-4" style="--rail-w: 70%">
      <article v-for="c in cards" :key="c.plan.id" class="card relative flex flex-col p-6" :class="c.hit ? 'plan-hit' : ''">
        <span v-if="c.plan.badge" class="absolute right-5 top-5 badge" :class="c.hit ? 'badge-brand' : 'badge-ok'">{{ c.plan.badge }}</span>
        <p class="tabular font-display text-5xl font-extrabold leading-none">{{ c.plan.visits }}</p>
        <p class="mt-1.5 text-sm font-semibold text-muted">{{ nPlural(c.plan.visits, VISITS).replace(/^\d+\s/, '') }} · {{ nPlural(c.plan.days, DAYS) }}</p>
        <div class="mt-6">
          <span class="tabular font-display text-[26px] font-extrabold">{{ money(c.plan.price) }}</span>
        </div>
        <p class="mt-1 text-sm text-muted"><b class="tabular text-ink">{{ money(c.perVisit) }}</b> за занятие <span v-if="c.saving > 0" class="font-semibold text-ok">−{{ c.saving }}%</span></p>
        <ul class="mt-5 flex-1 space-y-2 text-[13px] text-muted">
          <li class="flex gap-2"><UiIcon name="check" :size="15" class="mt-0.5 text-ok" /> Все направления и открытые группы</li>
          <li class="flex gap-2"><UiIcon name="check" :size="15" class="mt-0.5 text-ok" /> Примерно {{ c.perWeek }} {{ plural(c.perWeek, ['раз', 'раза', 'раз']) }} в неделю</li>
          <li class="flex gap-2"><UiIcon name="check" :size="15" class="mt-0.5 text-ok" /> Практики и вечеринки по абонементу</li>
        </ul>
        <button class="btn mt-6 w-full" :class="c.hit ? 'btn-primary' : 'btn-soft'" @click="ui.openCheckout({ kind: 'plan', planId: c.plan.id })">Купить</button>
      </article>
    </section>
    <p class="mt-3 text-xs text-faint">Цены действуют для студии в Санкт-Петербурге. Скидка указана относительно цены занятия в абонементе на {{ packs[0]?.visits }} занятия.</p>

    <section class="mt-9 md:mt-16">
      <PlanCalculator />
    </section>

    <!-- правила -->
    <section class="mt-9 md:mt-16">
      <h2 class="text-2xl font-extrabold sm:text-3xl">Правила абонементов</h2>
      <div class="m-rail mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" style="--rail-w: 76%">
        <div v-for="r in RULES" :key="r.title" class="card flex gap-4 p-5">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-surface-2 text-brand-ink"><UiIcon :name="r.icon" :size="19" /></span>
          <div><h3 class="font-sans text-[15px] font-bold tracking-normal">{{ r.title }}</h3><p class="mt-1.5 text-[13px] leading-relaxed text-muted">{{ r.text }}</p></div>
        </div>
      </div>
    </section>

    <!-- сертификат -->
    <section id="certificate" class="mt-9 scroll-mt-24 md:mt-16">
      <div class="card grid overflow-hidden lg:grid-cols-[1fr_1.1fr]">
        <div class="relative hidden min-h-[240px] place-items-center overflow-hidden bg-surface-2 p-6 sm:p-10 lg:grid" aria-hidden="true">
          <div class="absolute -left-20 -top-20 h-64 w-64 rounded-full blur-3xl" style="background: color-mix(in srgb, var(--brand) 28%, transparent)" />
          <div class="absolute -bottom-24 -right-16 h-64 w-64 rounded-full blur-3xl" style="background: color-mix(in srgb, var(--sun) 24%, transparent)" />
          <div class="cert relative flex aspect-[1.62] w-full max-w-[360px] flex-col justify-between rounded-3xl p-5 text-white shadow-pop sm:p-6">
            <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-[0.2em] text-white/80"><span>ipanema</span><UiIcon name="gift" :size="20" /></div>
            <div>
              <div class="text-xs text-white/75">Подарочный сертификат</div>
              <div class="tabular mt-1 font-display text-[34px] font-extrabold leading-none sm:text-[40px]">{{ certValid ? money(certAmount) : '— ₽' }}</div>
            </div>
            <div class="text-[11px] text-white/75">На любые занятия и услуги студии</div>
          </div>
        </div>
        <div class="p-6 sm:p-10">
          <p class="eyebrow">Подарок</p>
          <h2 class="mt-3 text-2xl font-extrabold sm:text-3xl">Подарочный сертификат</h2>
          <p class="mt-3 text-[15px] text-muted">Танцы любят все, просто некоторые стесняются в этом признаться. Номинал выбираете сами — от {{ money(MIN_CERT) }}.</p>
          <div class="mt-6 flex flex-wrap gap-2" role="radiogroup" aria-label="Номинал сертификата">
            <button v-for="n in NOMINALS" :key="n" role="radio" :aria-checked="nominal === n" class="chip tabular h-11 px-4 text-sm" :class="{ 'chip-active': nominal === n }" @click="nominal = n">{{ money(n) }}</button>
            <button role="radio" :aria-checked="nominal === 'custom'" class="chip h-11 px-4 text-sm" :class="{ 'chip-active': nominal === 'custom' }" @click="nominal = 'custom'">Своя сумма</button>
          </div>
          <div v-if="nominal === 'custom'" class="mt-4 max-w-[240px]">
            <label class="label" for="cert-sum">Сумма, ₽</label>
            <input id="cert-sum" v-model.number="custom" type="number" inputmode="numeric" :min="MIN_CERT" step="100" class="input tabular" />
            <p v-if="!certValid" class="mt-1.5 text-xs text-bad">Сумма от {{ money(MIN_CERT) }} до {{ money(100000) }}</p>
          </div>
          <div class="mt-6 flex flex-wrap items-center gap-3">
            <button class="btn btn-primary btn-lg" :disabled="!certValid" @click="buyCertificate">Оформить{{ certValid ? ` · ${money(certAmount)}` : '' }}</button>
            <button class="btn btn-ghost" @click="ui.openTrial({ interest: 'certificate' })">Нужна консультация</button>
          </div>
        </div>
      </div>
    </section>

    <p class="mt-10 text-center text-sm text-muted">Остались вопросы по оплате? Позвоните: <a :href="STUDIO.phoneHref" class="tabular font-semibold text-ink hover:underline">{{ STUDIO.phone }}</a>, {{ STUDIO.hours }}.</p>
  </div>
</template>

<style scoped>
.plan-hit {
  border-color: color-mix(in srgb, var(--brand) 55%, transparent);
  background: linear-gradient(180deg, color-mix(in srgb, var(--brand) 12%, var(--surface)) 0%, var(--surface) 60%);
  box-shadow: 0 24px 60px -30px color-mix(in srgb, var(--brand) 70%, transparent);
}
.cert {
  background: linear-gradient(130deg, #ff0096 0%, #ff6a3d 65%, #ffb23e 115%);
  transform: rotate(-4deg);
}
</style>
