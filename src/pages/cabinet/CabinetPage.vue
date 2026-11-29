<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { db } from '@/api/db'
import { STUDIO } from '@/api/catalog'
import SessionCard from '@/components/SessionCard.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'
import PseudoQr from '@/components/cabinet/PseudoQr.vue'
import RingProgress from '@/components/cabinet/RingProgress.vue'
import { useEnroll } from '@/composables/useEnroll'
import type { DanceRole, Level } from '@/domain/types'
import { addDays, diffDays, fmtDate, fmtDateShort, fmtDateTime_, fmtDayHuman, minToTime, startOfWeek, today } from '@/lib/dates'
import { DAYS, maskPhone, money, nPlural, phoneValid, plural, VISITS } from '@/lib/format'
import { SUB_STATUS, useBilling } from '@/stores/billing'
import { useCrm } from '@/stores/crm'
import { useHalls } from '@/stores/halls'
import { CANCEL_HOURS, useSchedule } from '@/stores/schedule'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'

const auth = useSession()
const billing = useBilling()
const schedule = useSchedule()
const halls = useHalls()
const crm = useCrm()
const ui = useUi()
const { cancel } = useEnroll()

type Tab = 'overview' | 'classes' | 'billing' | 'rent' | 'profile'
const TABS: { id: Tab; label: string; icon: IconName }[] = [
  { id: 'overview', label: 'Обзор', icon: 'home' },
  { id: 'classes', label: 'Мои занятия', icon: 'calendar' },
  { id: 'billing', label: 'Абонементы и оплаты', icon: 'ticket' },
  { id: 'rent', label: 'Аренда', icon: 'door' },
  { id: 'profile', label: 'Профиль', icon: 'user' },
]
const tab = ref<Tab>('overview')

const me = computed(() => auth.me)
const id = computed(() => me.value?.id ?? '')
const firstName = computed(() => me.value?.name.split(' ')[0] ?? '')

// ── абонемент ──
const sub = computed(() => (id.value ? billing.currentSub(id.value) : null))
const plan = computed(() => (sub.value ? billing.plan(sub.value.planId) : null))
const daysLeft = computed(() => (sub.value?.expiresAt ? diffDays(sub.value.expiresAt, today()) : null))
const available = computed(() => (id.value ? billing.visitsAvailable(id.value) : 0))
const subNote = computed(() => {
  const s = sub.value
  if (!s) return ''
  if (s.status === 'pending') return `Активируется первым посещением. Начните заниматься до ${fmtDate(s.activateBy)}.`
  if (s.status === 'frozen') return `Заморожен с ${fmtDate(s.frozenAt ?? today())}. Срок продлится на время паузы.`
  if (daysLeft.value === null) return ''
  return daysLeft.value <= 0 ? 'Действует последний день' : `Действует до ${fmtDate(s.expiresAt!)} — ещё ${nPlural(daysLeft.value, DAYS)}`
})
function renew() {
  ui.openCheckout({ kind: 'plan', planId: plan.value && plan.value.kind === 'pack' ? plan.value.id : 'p8' })
}
function freeze() {
  if (!sub.value) return
  billing.toggleFreeze(sub.value.id)
  ui.toast(sub.value.status === 'frozen' ? 'Абонемент заморожен' : 'Абонемент снова активен', sub.value.status === 'frozen' ? 'Занятия и срок действия сохранятся' : 'Срок действия продлён на время заморозки', 'info')
}

// ── занятия ──
const all = computed(() => (id.value ? schedule.enrollmentsOf(id.value) : []))
const upcoming = computed(() => all.value.filter((e) => e.status === 'booked' && !e.session.isPast))
const past = computed(() => all.value.filter((e) => e.status === 'attended' || e.status === 'missed' || (e.status === 'booked' && e.session.isPast)).reverse())

const stats = computed(() => {
  const attended = db.enrollments.filter((e) => e.clientId === id.value && e.status === 'attended')
  const monthAgo = addDays(today(), -30)
  const month = attended.filter((e) => e.date >= monthAgo).length
  // серия: сколько недель подряд (включая текущую или прошлую) было хотя бы одно посещение
  const weeks = new Set(attended.map((e) => startOfWeek(e.date)))
  let w = startOfWeek(today())
  if (!weeks.has(w)) w = addDays(w, -7)
  let streak = 0
  while (weeks.has(w)) {
    streak++
    w = addDays(w, -7)
  }
  const byDir = new Map<string, number>()
  for (const e of attended) {
    const t = schedule.templateById.get(e.templateId)
    if (t && t.kind === 'class') byDir.set(t.directionId, (byDir.get(t.directionId) ?? 0) + 1)
  }
  const fav = [...byDir.entries()].sort((a, b) => b[1] - a[1])[0]
  return { month, streak, favorite: fav ? (schedule.directionById.get(fav[0])?.title ?? '—') : '—' }
})

// рекомендации: занятия того же уровня, что ученик посещает чаще всего
const myLevel = computed<Level>(() => {
  const count = new Map<Level, number>()
  for (const e of all.value) {
    const t = e.session.template
    if (t.kind === 'class' && t.level !== 'open') count.set(t.level, (count.get(t.level) ?? 0) + 1)
  }
  return [...count.entries()].sort((a, b) => b[1] - a[1])[0]?.[0] ?? 'beginner'
})
const recommended = computed(() => schedule.upcoming(3, (s) => s.template.kind === 'class' && s.free > 0 && !s.isLive && !schedule.myEnrollment(id.value, s) && (s.template.level === myLevel.value || s.template.level === 'open')))

// ── оплаты и аренда ──
const subs = computed(() => (id.value ? billing.subsOf(id.value) : []))
const payments = computed(() => db.payments.filter((p) => p.clientId === id.value).sort((a, b) => b.createdAt.localeCompare(a.createdAt)))
const METHOD = { card: 'Карта', sbp: 'СБП', cash: 'Наличные' } as const
const PAY_STATUS = { pending: { label: 'Ожидает', badge: 'badge-warn' }, succeeded: { label: 'Оплачен', badge: 'badge-ok' }, refunded: { label: 'Возврат', badge: '' } } as const
const bookings = computed(() => (id.value ? halls.bookingsOf(id.value) : []))
const BOOKING_STATUS = { pending: { label: 'Ждёт оплаты', badge: 'badge-warn' }, confirmed: { label: 'Подтверждена', badge: 'badge-ok' }, cancelled: { label: 'Отменена', badge: '' } } as const

// ── профиль ──
const form = reactive({ name: '', phone: '', email: '', role: 'follower' as DanceRole, telegram: false })
watch(
  me,
  (c) => {
    if (c) Object.assign(form, { name: c.name, phone: c.phone, email: c.email ?? '', role: c.role, telegram: !!c.telegram })
  },
  { immediate: true },
)
const dirty = computed(() => !!me.value && (form.name !== me.value.name || form.phone !== me.value.phone || form.email !== (me.value.email ?? '') || form.role !== me.value.role || form.telegram !== !!me.value.telegram))
const formValid = computed(() => form.name.trim().length >= 2 && phoneValid(form.phone))
function save() {
  if (!me.value || !formValid.value) return
  crm.updateClient(me.value.id, { name: form.name.trim(), phone: form.phone, email: form.email.trim() || undefined, role: form.role, telegram: form.telegram })
  ui.toast('Профиль сохранён', form.telegram ? 'Напоминания будут приходить в Telegram' : 'Уведомления в Telegram выключены')
}
const visitWord = (n: number) => plural(n, VISITS)
</script>

<template>
  <div v-if="me" class="container-x py-8">
    <!-- приветствие -->
    <header class="flex flex-wrap items-center gap-4">
      <UiAvatar :name="me.name" :size="56" />
      <div class="min-w-[160px] flex-1">
        <p class="eyebrow">Личный кабинет</p>
        <h1 class="mt-1.5 text-2xl font-bold sm:text-3xl">Привет, {{ firstName }}</h1>
      </div>
      <RouterLink :to="{ name: 'schedule' }" class="btn btn-primary w-full sm:w-auto"><UiIcon name="plus" :size="16" /> Записаться на занятие</RouterLink>
    </header>

    <nav class="scroll-x -mx-4 mt-6 flex gap-1.5 px-4 md:mx-0 md:px-0" role="tablist" aria-label="Разделы кабинета">
      <button v-for="t in TABS" :key="t.id" role="tab" :aria-selected="tab === t.id" class="chip shrink-0" :class="{ 'chip-active': tab === t.id }" @click="tab = t.id"><UiIcon :name="t.icon" :size="15" />{{ t.label }}</button>
    </nav>

    <!-- ── Обзор ── -->
    <div v-if="tab === 'overview'" class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-[1.5fr_1fr]">
      <div class="grid min-w-0 grid-cols-1 gap-4">
        <!-- абонемент -->
        <section class="card relative overflow-hidden card-pad" aria-label="Текущий абонемент">
          <div class="pointer-events-none absolute -right-24 -top-24 h-64 w-64 rounded-full opacity-25 blur-3xl" style="background: radial-gradient(circle, var(--brand), transparent 70%)" />
          <template v-if="sub && plan">
            <div class="relative flex flex-wrap items-center gap-5 sm:gap-7">
              <RingProgress :value="sub.visitsLeft" :total="sub.visitsTotal" :muted="sub.status === 'frozen'" />
              <div class="min-w-0 flex-1 basis-[200px]">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="badge" :class="SUB_STATUS[sub.status].badge">{{ SUB_STATUS[sub.status].label }}</span>
                  <span v-if="daysLeft !== null && daysLeft <= 5 && sub.status === 'active'" class="badge badge-warn">скоро закончится</span>
                </div>
                <h2 class="mt-2 text-xl font-bold">Абонемент · {{ plan.title }}</h2>
                <p class="mt-1.5 text-sm text-muted">{{ subNote }}</p>
                <p class="mt-1 text-[13px] text-faint">Свободно для записи: <b class="tabular font-semibold text-ink">{{ available }}</b> {{ visitWord(available) }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                  <button class="btn btn-primary btn-sm" @click="renew"><UiIcon name="refresh" :size="15" /> Продлить</button>
                  <button v-if="sub.status === 'active' || sub.status === 'frozen'" class="btn btn-soft btn-sm" @click="freeze"><UiIcon name="snowflake" :size="15" /> {{ sub.status === 'frozen' ? 'Разморозить' : 'Заморозить' }}</button>
                </div>
              </div>
            </div>
          </template>
          <div v-else class="relative">
            <h2 class="text-xl font-bold">Абонемента пока нет</h2>
            <p class="mt-2 max-w-md text-sm text-muted">Абонемент действует на все направления и открытые группы студии.</p>
            <RouterLink :to="{ name: 'prices' }" class="btn btn-primary mt-4">Выбрать абонемент</RouterLink>
          </div>
        </section>

        <!-- ближайшие записи -->
        <section class="card card-pad" aria-label="Ближайшие занятия">
          <div class="flex items-baseline justify-between gap-3">
            <h2 class="font-sans text-base font-bold tracking-normal">Ближайшие занятия</h2>
            <button class="text-[13px] font-semibold text-brand-ink" @click="tab = 'classes'">Все записи</button>
          </div>
          <ul v-if="upcoming.length" class="mt-3 divide-y divide-line">
            <li v-for="e in upcoming.slice(0, 4)" :key="e.id" class="flex items-center gap-3 py-3">
              <span class="h-10 w-1 shrink-0 rounded-full" :style="{ background: e.session.direction.color }" />
              <div class="min-w-0 flex-1">
                <div class="truncate text-sm font-semibold">{{ e.session.template.title }}</div>
                <div class="tabular mt-0.5 truncate text-[13px] text-muted">{{ fmtDayHuman(e.date) }}, {{ e.session.time }}–{{ minToTime(e.session.endMin) }} · {{ e.session.hall.name }}</div>
              </div>
              <button class="btn btn-soft btn-sm shrink-0" :disabled="!schedule.canCancel(e)" :title="schedule.canCancel(e) ? '' : `Отмена возможна не позднее чем за ${CANCEL_HOURS} часа`" @click="cancel(e.id)">Отменить</button>
            </li>
          </ul>
          <div v-else class="mt-3 rounded-2xl border border-dashed border-line p-5 text-center text-sm text-muted">Вы никуда не записаны. <RouterLink :to="{ name: 'schedule' }" class="font-semibold text-brand-ink">Открыть расписание</RouterLink></div>
          <p class="mt-3 flex items-center gap-1.5 text-xs text-faint"><UiIcon name="info" :size="14" /> Бесплатная отмена — не позднее чем за {{ CANCEL_HOURS }} часа до начала</p>
        </section>

        <!-- рекомендации -->
        <section aria-label="Рекомендуем">
          <div class="flex items-baseline justify-between gap-3 px-1">
            <h2 class="font-sans text-base font-bold tracking-normal">Рекомендуем на этой неделе</h2>
            <RouterLink :to="{ name: 'schedule' }" class="text-[13px] font-semibold text-brand-ink">Расписание</RouterLink>
          </div>
          <div class="mt-3 grid gap-2.5">
            <SessionCard v-for="s in recommended" :key="s.key" :session="s" dense :show-date="fmtDayHuman(s.date)" />
            <p v-if="!recommended.length" class="card p-5 text-sm text-muted">Вы записаны на все подходящие занятия — отличная неделя.</p>
          </div>
        </section>
      </div>

      <div class="grid min-w-0 grid-cols-1 content-start gap-4">
        <!-- QR -->
        <section class="card card-pad flex items-center gap-4 lg:flex-col lg:items-stretch lg:text-center" aria-label="QR для входа">
          <PseudoQr :value="me.id" class="h-[116px] w-[116px] shrink-0 lg:mx-auto lg:h-[168px] lg:w-[168px]" />
          <div class="min-w-0">
            <h2 class="font-sans text-base font-bold tracking-normal">QR для входа</h2>
            <p class="mt-1 text-[13px] text-muted">Покажите администратору на ресепшене — занятие спишется с абонемента автоматически.</p>
            <p class="tabular mt-2 font-mono text-[11px] text-faint">ID {{ me.id.toUpperCase() }}</p>
          </div>
        </section>

        <!-- статистика -->
        <section class="card card-pad" aria-label="Статистика">
          <h2 class="font-sans text-base font-bold tracking-normal">Ваш прогресс</h2>
          <dl class="mt-4 grid grid-cols-3 gap-2 lg:grid-cols-1 xl:grid-cols-3">
            <div class="rounded-2xl bg-surface-2 p-3">
              <dt class="text-[11.5px] leading-tight text-muted">Занятий за месяц</dt>
              <dd class="tabular mt-1.5 font-display text-xl font-bold">{{ stats.month }}</dd>
            </div>
            <div class="rounded-2xl bg-surface-2 p-3">
              <dt class="text-[11.5px] leading-tight text-muted">Недель подряд</dt>
              <dd class="tabular mt-1.5 font-display text-xl font-bold">{{ stats.streak }}</dd>
            </div>
            <div class="rounded-2xl bg-surface-2 p-3">
              <dt class="text-[11.5px] leading-tight text-muted">Любимое</dt>
              <dd class="mt-1.5 truncate text-[13px] font-bold leading-7" :title="stats.favorite">{{ stats.favorite }}</dd>
            </div>
          </dl>
        </section>

        <section class="card card-pad max-md:hidden" aria-label="Контакты студии">
          <h2 class="font-sans text-base font-bold tracking-normal">Студия</h2>
          <ul class="mt-3 space-y-2 text-[13px] text-muted">
            <li class="flex gap-2"><UiIcon name="pin" :size="15" class="mt-0.5" /> {{ STUDIO.address }}</li>
            <li class="flex gap-2"><UiIcon name="clock" :size="15" class="mt-0.5" /> {{ STUDIO.hours }}</li>
            <li class="flex gap-2"><UiIcon name="phone" :size="15" class="mt-0.5" /> <a :href="STUDIO.phoneHref" class="tabular hover:text-ink">{{ STUDIO.phone }}</a></li>
          </ul>
        </section>
      </div>
    </div>

    <!-- ── Мои занятия ── -->
    <div v-else-if="tab === 'classes'" class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
      <section class="card card-pad min-w-0">
        <h2 class="font-sans text-base font-bold tracking-normal">Предстоящие <span class="tabular text-faint">{{ upcoming.length }}</span></h2>
        <ul v-if="upcoming.length" class="mt-3 divide-y divide-line">
          <li v-for="e in upcoming" :key="e.id" class="flex items-center gap-3 py-3">
            <span class="h-10 w-1 shrink-0 rounded-full" :style="{ background: e.session.direction.color }" />
            <div class="min-w-0 flex-1">
              <div class="truncate text-sm font-semibold">{{ e.session.template.title }}</div>
              <div class="tabular mt-0.5 truncate text-[13px] text-muted">{{ fmtDayHuman(e.date) }}, {{ e.session.time }} · {{ e.session.hall.name }} · {{ e.session.teachers.map((t) => t.name).join(' и ') }}</div>
            </div>
            <button class="btn btn-soft btn-sm shrink-0" :disabled="!schedule.canCancel(e)" :title="schedule.canCancel(e) ? '' : `Отмена возможна не позднее чем за ${CANCEL_HOURS} часа`" @click="cancel(e.id)">Отменить</button>
          </li>
        </ul>
        <p v-else class="mt-3 text-sm text-muted">Записей нет. <RouterLink :to="{ name: 'schedule' }" class="font-semibold text-brand-ink">Выбрать занятие</RouterLink></p>
      </section>
      <section class="card card-pad">
        <h2 class="font-sans text-base font-bold tracking-normal">История <span class="tabular text-faint">{{ past.length }}</span></h2>
        <ul v-if="past.length" class="mt-3 divide-y divide-line">
          <li v-for="e in past" :key="e.id" class="flex items-center gap-3 py-2.5">
            <span class="h-8 w-1 shrink-0 rounded-full" :style="{ background: e.session.direction.color }" />
            <div class="min-w-0 flex-1">
              <div class="truncate text-sm font-semibold">{{ e.session.template.title }}</div>
              <div class="tabular mt-0.5 text-xs text-muted">{{ fmtDateShort(e.date) }}, {{ e.session.time }}</div>
            </div>
            <span class="badge shrink-0" :class="e.status === 'attended' ? 'badge-ok' : e.status === 'missed' ? 'badge-bad' : ''">{{ e.status === 'attended' ? 'посещено' : e.status === 'missed' ? 'пропуск' : 'ждёт отметки' }}</span>
          </li>
        </ul>
        <p v-else class="mt-3 text-sm text-muted">История появится после первого занятия.</p>
      </section>
    </div>

    <!-- ── Абонементы и оплаты ── -->
    <div v-else-if="tab === 'billing'" class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
      <section class="card card-pad">
        <div class="flex items-center justify-between gap-3">
          <h2 class="font-sans text-base font-bold tracking-normal">Абонементы</h2>
          <button class="btn btn-primary btn-sm" @click="renew">Купить</button>
        </div>
        <ul class="mt-3 space-y-2">
          <li v-for="s in subs" :key="s.id" class="rounded-2xl border border-line p-3.5" :class="s.status === 'expired' || s.status === 'used' ? 'opacity-60' : ''">
            <div class="flex flex-wrap items-center gap-2">
              <b class="text-sm">{{ billing.plan(s.planId).title }}</b>
              <span class="badge" :class="SUB_STATUS[s.status].badge">{{ SUB_STATUS[s.status].label }}</span>
              <span class="tabular ml-auto text-xs text-muted">
                <template v-if="s.status === 'pending'">активировать до {{ fmtDateShort(s.activateBy) }}</template>
                <template v-else-if="s.activatedAt && s.expiresAt">{{ fmtDateShort(s.activatedAt) }} – {{ fmtDateShort(s.expiresAt) }}</template>
              </span>
            </div>
            <div class="mt-2.5 flex items-center gap-3">
              <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-3"><span class="block h-full rounded-full" :class="s.status === 'active' || s.status === 'pending' ? 'bg-brand' : 'bg-faint'" :style="{ width: `${(s.visitsLeft / s.visitsTotal) * 100}%` }" /></div>
              <span class="tabular text-xs font-semibold">осталось {{ s.visitsLeft }} из {{ s.visitsTotal }}</span>
            </div>
          </li>
        </ul>
      </section>
      <section class="card min-w-0 overflow-hidden">
        <h2 class="px-[18px] pt-[18px] font-sans text-base font-bold tracking-normal md:px-[22px] md:pt-[22px]">Платежи</h2>
        <div class="scroll-x mt-2">
          <table class="table">
            <thead><tr><th>Дата</th><th>За что</th><th>Способ</th><th class="!text-right">Сумма</th></tr></thead>
            <tbody>
              <tr v-for="p in payments" :key="p.id">
                <td class="tabular whitespace-nowrap text-muted">{{ fmtDateTime_(p.createdAt) }}</td>
                <td><div class="flex items-center gap-2 whitespace-nowrap">{{ p.description }} <span v-if="p.status !== 'succeeded'" class="badge" :class="PAY_STATUS[p.status].badge">{{ PAY_STATUS[p.status].label }}</span></div></td>
                <td class="whitespace-nowrap text-muted">{{ METHOD[p.method] }}</td>
                <td class="tabular whitespace-nowrap text-right font-semibold">{{ money(p.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <!-- ── Аренда ── -->
    <div v-else-if="tab === 'rent'" class="mt-5">
      <section class="card card-pad">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="font-sans text-base font-bold tracking-normal">Мои брони залов</h2>
            <p class="mt-1 text-[13px] text-muted">Для практики в паре, индивидуальных занятий и репетиций.</p>
          </div>
          <RouterLink :to="{ name: 'rent' }" class="btn btn-primary btn-sm"><UiIcon name="plus" :size="15" /> Забронировать зал</RouterLink>
        </div>
        <ul v-if="bookings.length" class="mt-4 grid gap-2 md:grid-cols-2">
          <li v-for="b in bookings" :key="b.id" class="flex items-center gap-3 rounded-2xl border border-line p-3.5" :class="b.status === 'cancelled' || b.date < today() ? 'opacity-60' : ''">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-surface-2 text-muted"><UiIcon name="door" /></span>
            <div class="min-w-0 flex-1">
              <div class="truncate text-sm font-semibold">Зал «{{ halls.hallById.get(b.hallId)?.name }}» · {{ b.purpose }}</div>
              <div class="tabular mt-0.5 text-[13px] text-muted">{{ fmtDayHuman(b.date) }}, {{ b.startHour }}:00–{{ b.endHour }}:00 · {{ money(b.price) }}</div>
            </div>
            <button v-if="b.status === 'pending'" class="btn btn-primary btn-sm shrink-0" @click="ui.openCheckout({ kind: 'booking', bookingId: b.id })">Оплатить</button>
            <span v-else class="badge shrink-0" :class="BOOKING_STATUS[b.status].badge">{{ BOOKING_STATUS[b.status].label }}</span>
          </li>
        </ul>
        <p v-else class="mt-4 rounded-2xl border border-dashed border-line p-6 text-center text-sm text-muted">Броней пока нет.</p>
      </section>
    </div>

    <!-- ── Профиль ── -->
    <div v-else class="mt-5 max-w-xl">
      <form class="card card-pad space-y-4" novalidate @submit.prevent="save">
        <div>
          <label class="label" for="pf-name">Имя и фамилия</label>
          <input id="pf-name" v-model="form.name" class="input" autocomplete="name" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="label" for="pf-phone">Телефон</label>
            <input id="pf-phone" :value="form.phone" class="input tabular" inputmode="tel" autocomplete="tel" @input="form.phone = maskPhone(($event.target as HTMLInputElement).value)" />
            <p v-if="!phoneValid(form.phone)" class="mt-1.5 text-xs text-bad">Введите номер полностью</p>
          </div>
          <div>
            <label class="label" for="pf-email">Почта</label>
            <input id="pf-email" v-model="form.email" class="input" type="email" autocomplete="email" placeholder="Для чеков" />
          </div>
        </div>
        <div>
          <span class="label">Роль в паре</span>
          <div class="grid grid-cols-2 gap-1 rounded-2xl border border-line bg-surface-2 p-1" role="radiogroup" aria-label="Роль в паре">
            <button v-for="r in [{ id: 'follower', label: 'Партнёрша' }, { id: 'leader', label: 'Партнёр' }] as const" :key="r.id" type="button" role="radio" :aria-checked="form.role === r.id" class="h-10 rounded-xl text-sm font-semibold transition-colors" :class="form.role === r.id ? 'bg-ink text-bg' : 'text-muted hover:text-ink'" @click="form.role = r.id">{{ r.label }}</button>
          </div>
          <p class="mt-1.5 text-xs text-faint">Помогает студии держать баланс пар в группах</p>
        </div>
        <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-line p-3.5">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-teal/15 text-teal"><UiIcon name="send" /></span>
          <span class="min-w-0 flex-1">
            <span class="block text-sm font-semibold">Уведомления в Telegram</span>
            <span class="block text-[13px] text-muted">Подтверждения записи и напоминания за 3 часа до занятия</span>
          </span>
          <input v-model="form.telegram" type="checkbox" class="peer sr-only" role="switch" />
          <span class="relative h-6 w-11 shrink-0 rounded-full bg-surface-3 transition-colors after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-transform peer-checked:bg-brand peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-brand" />
        </label>
        <div class="flex items-center justify-end gap-3 pt-1">
          <span v-if="!dirty" class="text-[13px] text-faint">Изменений нет</span>
          <button class="btn btn-primary" :disabled="!dirty || !formValid">Сохранить</button>
        </div>
      </form>
    </div>
  </div>
</template>
