<script setup lang="ts">
import { computed } from 'vue'
import { LEVELS, STUDIO } from '@/api/catalog'
import { db } from '@/api/db'
import PairBalance from '@/components/PairBalance.vue'
import HeroRibbons from '@/components/public/HeroRibbons.vue'
import PlanCalculator from '@/components/public/PlanCalculator.vue'
import SectionHead from '@/components/public/SectionHead.vue'
import WaveMark from '@/components/public/WaveMark.vue'
import SessionCard from '@/components/SessionCard.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'
import { useEnroll } from '@/composables/useEnroll'
import type { ClassTemplate, Direction, LeadInterest, Teacher } from '@/domain/types'
import { fmtDayHuman, WEEKDAYS_SHORT } from '@/lib/dates'
import { money, nPlural, PLACES } from '@/lib/format'
import type { Session } from '@/stores/schedule'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

const ui = useUi()
const schedule = useSchedule()
const { enroll } = useEnroll()

const directions = computed(() => db.directions.filter((d) => d.public))
const upcoming = computed(() => schedule.upcoming(4))
const upcomingTitle = computed(() => {
  const first = upcoming.value[0]
  if (!first) return 'Ближайшие занятия'
  return upcoming.value.every((s) => s.date === first.date) ? `Ближайшие занятия · ${fmtDayHuman(first.date).toLowerCase()}` : 'Ближайшие занятия'
})

// Наборы для начинающих: шаблоны с флагом newIntake, сгруппированные в «группу» (Пн/Ср и т.д.)
interface Intake {
  title: string
  template: ClassTemplate
  direction: Direction
  teachers: Teacher[]
  days: number[]
  next: Session | null
}
const intakes = computed<Intake[]>(() => {
  const groups = new Map<string, Intake>()
  for (const t of db.templates.filter((x) => x.newIntake)) {
    const next = schedule.nextSession(t.id)
    let g = groups.get(t.title)
    if (!g) {
      g = { title: t.title, template: t, direction: schedule.directionById.get(t.directionId)!, teachers: t.teacherIds.map((id) => schedule.teacherById.get(id)!).filter(Boolean), days: [], next: null }
      groups.set(t.title, g)
    }
    g.days.push(t.weekday)
    if (next && (!g.next || next.date < g.next.date)) g.next = next
  }
  return [...groups.values()].map((g) => ({ ...g, days: [...g.days].sort() }))
})
const heroSession = computed(() => intakes.value.map((i) => i.next).filter((s): s is Session => !!s).sort((a, b) => a.date.localeCompare(b.date) || a.startMin - b.startMin)[0] ?? upcoming.value[0] ?? null)

const packs = computed(() => db.plans.filter((p) => p.kind === 'pack'))
const minPerVisit = computed(() => Math.min(...packs.value.map((p) => Math.round(p.price / p.visits))))

const STATS = computed(() => [
  { value: String(directions.value.length), label: 'направления парных танцев' },
  { value: String(db.teachers.length), label: 'преподавателей, в том числе из Бразилии' },
  { value: '2', label: 'зала: 60 и 75 м²' },
  { value: '5 мин', label: 'от м. Лиговский проспект' },
])

const STEPS: { icon: IconName; title: string; text: string }[] = [
  { icon: 'sparkles', title: 'Приходите на пробный', text: `Выберите группу «с нуля» в расписании и запишитесь онлайн. Первое занятие стоит ${STUDIO.trialPrice} ₽, опыт и партнёр не нужны.` },
  { icon: 'music', title: 'Находите свой ритм', text: 'Занятие ведут два преподавателя, а ученики меняются парами. После урока подскажем, какие группы и направления подойдут дальше.' },
  { icon: 'ticket', title: 'Берёте абонемент', text: 'Один абонемент действует на все направления и открытые группы. А на вечеринках и практиках всё выученное превращается в танец.' },
]

const SERVICES: { icon: IconName; title: string; text: string; interest?: LeadInterest; cta: string }[] = [
  { icon: 'heart', title: 'Свадебный танец', text: 'Консультация, постановка хореографии за 5 занятий и репетиции под вашу музыку. Справится любая пара, даже если раньше не танцевали.', interest: 'wedding', cta: 'Записаться на консультацию' },
  { icon: 'user', title: 'Индивидуальные занятия', text: 'Один на один с преподавателем в удобное время: быстро догнать группу, поставить технику или подготовиться к соревнованиям.', interest: 'individual', cta: 'Подобрать преподавателя' },
  { icon: 'gift', title: 'Подарочный сертификат', text: 'Подарок, который двигает. Номинал выбираете сами — на любую сумму от 500 ₽.', cta: 'Выбрать номинал' },
]

const FAQ = computed(() => [
  { q: 'Нужен ли партнёр?', a: 'Нет. В социальных танцах принято меняться парами, и на занятиях это предусмотрено. Перед записью в расписании видно, сколько в группе партнёров и партнёрш.' },
  { q: 'Я никогда не танцевал(а). Получится?', a: 'Да. Группы «с нуля» начинают с базовых шагов, и научиться может каждый — независимо от возраста и физической подготовки.' },
  { q: 'Сколько стоит первое занятие?', a: `Пробный урок стоит ${STUDIO.trialPrice} ₽. Дальше — абонементы от ${money(packs.value[0]?.price ?? 0)} за ${packs.value[0]?.visits ?? 4} занятия, при частых посещениях занятие выходит от ${money(minPerVisit.value)}.` },
  { q: 'На какие занятия действует абонемент?', a: 'На все направления и открытые группы студии. Абонемент активируется первым посещением: на активацию первого абонемента есть 14 дней, следующих — 7.' },
  { q: 'Можно ли отменить запись?', a: 'Да, в личном кабинете не позднее чем за 3 часа до начала — занятие вернётся на баланс. Если занятие отменила студия, оно восстанавливается автоматически.' },
  { q: 'Можно ли арендовать зал?', a: 'Да. Два зала 60 и 75 м² с зеркалами, ламинатом, звуком и вентиляцией бронируются онлайн по часам — свободные слоты видны сразу.' },
])

function daysLabel(days: number[]) {
  return days.map((d) => WEEKDAYS_SHORT[d - 1]).join(' · ')
}
</script>

<template>
  <div>
    <!-- ───── Hero ───── -->
    <section class="relative isolate overflow-hidden">
      <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
        <div class="hero-blob left-[-12%] top-[-30%] h-[620px] w-[620px]" style="background: radial-gradient(circle, color-mix(in srgb, var(--brand) 34%, transparent), transparent 65%)" />
        <div class="hero-blob right-[-10%] top-[10%] h-[560px] w-[560px]" style="background: radial-gradient(circle, color-mix(in srgb, var(--coral) 26%, transparent), transparent 65%); animation-delay: -6s" />
        <div class="hero-blob bottom-[-40%] left-[30%] h-[520px] w-[520px]" style="background: radial-gradient(circle, color-mix(in srgb, var(--violet) 22%, transparent), transparent 65%); animation-delay: -11s" />
        <HeroRibbons class="hero-ribbons absolute inset-y-0 right-0 h-full w-full lg:w-[64%]" />
      </div>

      <div class="container-x grid items-center gap-10 py-10 md:min-h-[min(760px,calc(100dvh-104px))] md:py-20 lg:grid-cols-[1.15fr_0.85fr]">
        <div class="animate-fade-up">
          <p class="hidden items-center gap-2 rounded-full border border-line bg-surface/60 px-3 py-1.5 text-xs font-semibold text-muted backdrop-blur md:inline-flex"><UiIcon name="pin" :size="14" class="text-brand-ink" /> {{ STUDIO.city }} · {{ STUDIO.address }}</p>
          <h1 class="h-display text-[clamp(2.5rem,7.4vw,5.4rem)] md:mt-6">Танцуй так, как звучит <span class="text-gradient">музыка</span></h1>
          <p class="mt-4 max-w-xl text-base text-muted sm:text-lg md:mt-6">Бразильский зук, бачата и ламбада в пяти минутах от метро. Приходите без партнёра и без опыта — первое занятие за {{ STUDIO.trialPrice }} ₽.</p>
          <div class="mt-6 flex flex-wrap gap-3 md:mt-8">
            <button class="btn btn-primary btn-lg max-sm:w-full" @click="ui.openTrial()">Пробный урок · {{ STUDIO.trialPrice }} ₽</button>
            <RouterLink :to="{ name: 'schedule' }" class="btn btn-outline btn-lg max-sm:w-full">Смотреть расписание <UiIcon name="arrow-right" :size="18" /></RouterLink>
          </div>
          <dl class="mt-10 hidden max-w-xl grid-cols-2 gap-x-6 gap-y-5 sm:grid-cols-4 md:grid">
            <div v-for="s in STATS" :key="s.label">
              <dt class="tabular font-display text-2xl font-extrabold">{{ s.value }}</dt>
              <dd class="mt-1 text-xs leading-snug text-muted">{{ s.label }}</dd>
            </div>
          </dl>
        </div>

        <!-- «живая» карточка ближайшего набора: данные из того же расписания, что и в CRM -->
        <div v-if="heroSession" class="relative mx-auto hidden w-full max-w-[380px] lg:block">
          <div class="glass animate-fade-up rounded-[28px] p-5 shadow-pop" style="animation-delay: 0.15s">
            <div class="flex items-center justify-between">
              <span class="badge badge-brand">идёт набор</span>
              <span class="text-xs font-semibold text-muted">{{ fmtDayHuman(heroSession.date) }}</span>
            </div>
            <div class="mt-4 flex items-end gap-3">
              <span class="tabular font-display text-5xl font-extrabold leading-none">{{ heroSession.time }}</span>
              <span class="pb-1 text-sm text-muted">зал «{{ heroSession.hall.name }}»</span>
            </div>
            <h3 class="mt-3 font-sans text-lg font-bold tracking-normal">{{ heroSession.template.title }}</h3>
            <div class="mt-3 flex items-center gap-2.5 text-sm text-muted">
              <span class="flex -space-x-2"><UiAvatar v-for="t in heroSession.teachers" :key="t.id" :name="t.name" :hue="t.hue" :size="30" ring /></span>
              {{ heroSession.teachers.map((t) => t.name).join(' и ') }}
            </div>
            <PairBalance class="mt-5" :leaders="heroSession.leaders" :followers="heroSession.followers" :capacity="heroSession.template.capacity" :solo="heroSession.direction.solo" />
            <button class="btn btn-solid mt-5 w-full" @click="enroll(heroSession)">Записаться · осталось {{ nPlural(heroSession.free, PLACES) }}</button>
          </div>
          <div class="glass absolute -bottom-7 -left-10 flex items-center gap-2.5 rounded-2xl px-3.5 py-2.5 text-[13px] font-semibold shadow-pop">
            <span class="grid h-8 w-8 place-items-center rounded-full bg-ok/15 text-ok"><UiIcon name="users" :size="16" /></span>
            Партнёр не нужен
          </div>
        </div>
      </div>
    </section>

    <!-- ───── Ближайшие занятия ───── -->
    <section class="container-x -mt-2 pb-6 md:pb-10">
      <div class="mb-4 flex items-center justify-between gap-4">
        <h2 class="flex items-center gap-2.5 font-sans text-sm font-bold uppercase tracking-widest text-muted"><i class="dot dot-live text-brand" /> {{ upcomingTitle }}</h2>
        <RouterLink :to="{ name: 'schedule' }" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-ink hover:underline">Всё расписание <UiIcon name="chevron-right" :size="16" /></RouterLink>
      </div>
      <div class="grid gap-3 max-md:[&>*:nth-child(n+3)]:hidden lg:grid-cols-2">
        <SessionCard v-for="s in upcoming" :key="s.key" :session="s" dense :show-date="s.date === upcoming[0].date ? undefined : fmtDayHuman(s.date)" />
      </div>
    </section>

    <!-- ───── Направления ───── -->
    <section class="container-x py-7 md:py-14">
      <SectionHead eyebrow="Направления" title="Четыре танца, один абонемент" text="Все направления можно совмещать: абонемент действует на любые группы студии." />
      <div class="m-rail grid gap-4 sm:grid-cols-2 xl:grid-cols-4" style="--rail-w: 64%">
        <RouterLink v-for="(d, i) in directions" :key="d.id" :to="{ name: 'direction', params: { slug: d.slug } }" class="dir-card card group relative flex min-h-[250px] flex-col md:min-h-[300px] overflow-hidden p-5 transition-all hover:-translate-y-1 hover:border-line-strong" :style="{ '--c': d.color }">
          <WaveMark :color="d.color" :variant="i" class="absolute inset-x-0 top-0 h-36 w-full opacity-80 transition-transform duration-700 group-hover:scale-110" />
          <div class="relative mt-auto">
            <p class="text-xs font-bold uppercase tracking-widest" :style="{ color: d.color }">{{ d.titleRu }}</p>
            <h3 class="mt-2 text-[22px] font-extrabold">{{ d.title }}</h3>
            <p class="mt-2.5 text-sm text-muted">{{ d.tagline }}</p>
            <span class="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold">Подробнее <UiIcon name="arrow-right" :size="16" class="transition-transform group-hover:translate-x-1" /></span>
          </div>
        </RouterLink>
      </div>
    </section>

    <!-- ───── Идёт набор ───── -->
    <section class="container-x py-7 md:py-14">
      <SectionHead eyebrow="Новые наборы" title="Группы для тех, кто начинает с нуля" text="Запись открыта прямо сейчас. Количество мест и баланс пар обновляются в реальном времени." />
      <div class="m-rail grid gap-4 lg:grid-cols-2" style="--rail-w: 86%">
        <article v-for="g in intakes" :key="g.title" class="card relative overflow-hidden p-5 sm:p-7">
          <div class="absolute -right-24 -top-24 h-64 w-64 rounded-full blur-3xl" :style="{ background: `color-mix(in srgb, ${g.direction.color} 22%, transparent)` }" aria-hidden="true" />
          <div class="relative">
            <div class="flex flex-wrap items-center gap-2">
              <span class="badge badge-brand">набор открыт</span>
              <span class="badge">{{ LEVELS[g.template.level].label }}</span>
            </div>
            <h3 class="mt-4 text-2xl font-extrabold sm:text-[28px]">{{ g.title }}</h3>
            <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3">
              <div>
                <div class="tabular font-display text-xl font-bold">{{ daysLabel(g.days) }} · {{ g.template.start }}</div>
                <div class="mt-0.5 text-xs text-muted">{{ g.template.duration }} минут, зал «{{ schedule.hallById.get(g.template.hallId)?.name }}»</div>
              </div>
              <div class="flex items-center gap-2.5">
                <span class="flex -space-x-2"><UiAvatar v-for="t in g.teachers" :key="t.id" :name="t.name" :hue="t.hue" :size="38" ring /></span>
                <div class="text-sm leading-tight"><b>{{ g.teachers.map((t) => t.name).join(' и ') }}</b><br /><span class="text-xs text-muted">преподаватели</span></div>
              </div>
            </div>
            <template v-if="g.next">
              <PairBalance class="mt-5 max-w-md" :leaders="g.next.leaders" :followers="g.next.followers" :capacity="g.next.template.capacity" />
              <div class="mt-5 flex flex-wrap items-center gap-3">
                <button class="btn btn-primary" @click="enroll(g.next)">Записаться на {{ fmtDayHuman(g.next.date).toLowerCase() }}</button>
                <span class="text-sm font-semibold" :class="g.next.free <= 3 ? 'text-sun' : 'text-muted'">осталось {{ nPlural(g.next.free, PLACES) }}</span>
              </div>
            </template>
          </div>
        </article>
      </div>
    </section>

    <!-- ───── Как это работает ───── (на телефоне скрыто: суть уже в hero и FAQ) -->
    <section class="container-x hidden py-10 md:block md:py-14">
      <SectionHead eyebrow="Как это работает" title="От первого шага до первой вечеринки" />
      <ol class="grid gap-4 md:grid-cols-3">
        <li v-for="(s, i) in STEPS" :key="s.title" class="card relative p-6">
          <span class="tabular absolute right-5 top-4 font-display text-5xl font-extrabold text-surface-3" aria-hidden="true">0{{ i + 1 }}</span>
          <span class="grid h-12 w-12 place-items-center rounded-2xl bg-brand/12 text-brand-ink"><UiIcon :name="s.icon" :size="22" /></span>
          <h3 class="mt-5 text-lg font-bold">{{ s.title }}</h3>
          <p class="mt-2.5 text-sm text-muted">{{ s.text }}</p>
        </li>
      </ol>
    </section>

    <!-- ───── Без партнёра ───── -->
    <section class="container-x py-6 md:py-10">
      <div class="card relative grid items-center gap-8 overflow-hidden p-6 sm:p-10 lg:grid-cols-[1.2fr_1fr]">
        <div class="absolute inset-0 -z-0 opacity-70" aria-hidden="true" style="background: radial-gradient(600px 300px at 0% 0%, color-mix(in srgb, var(--sky) 14%, transparent), transparent), radial-gradient(600px 300px at 100% 100%, color-mix(in srgb, var(--brand) 16%, transparent), transparent)" />
        <div class="relative">
          <p class="eyebrow">Социальные танцы</p>
          <h2 class="mt-3 text-[26px] font-extrabold sm:text-4xl">Нет партнёра — не беда</h2>
          <p class="mt-4 max-w-xl text-[15px] text-muted sm:text-base">Партнёр найдётся в студии, и не один: в социальных танцах принято меняться и делиться, поэтому на занятиях все танцуют со всеми. Так быстрее учишься вести и следовать — и знакомишься с людьми, которых иначе не встретил бы.</p>
        </div>
        <div v-if="heroSession" class="relative hidden rounded-3xl border border-line bg-bg/60 p-5 backdrop-blur md:block">
          <p class="text-xs font-bold uppercase tracking-widest text-faint">Баланс группы · {{ heroSession.template.title }}</p>
          <div class="mt-4 grid grid-cols-2 gap-3">
            <div class="rounded-2xl bg-sky/10 p-4"><div class="tabular font-display text-3xl font-extrabold text-sky">{{ heroSession.leaders }}</div><div class="mt-1 text-xs text-muted">партнёров записано</div></div>
            <div class="rounded-2xl bg-brand/10 p-4"><div class="tabular font-display text-3xl font-extrabold text-brand-ink">{{ heroSession.followers }}</div><div class="mt-1 text-xs text-muted">партнёрш записано</div></div>
          </div>
          <PairBalance class="mt-4" compact :leaders="heroSession.leaders" :followers="heroSession.followers" :capacity="heroSession.template.capacity" />
          <p class="mt-3 text-xs text-muted">Баланс виден в расписании у каждого занятия — администратор следит, чтобы пар хватало всем.</p>
        </div>
      </div>
    </section>

    <!-- ───── Преподаватели ───── -->
    <section class="py-10 md:py-14">
      <div class="container-x">
        <SectionHead eyebrow="Команда" title="Преподаватели, которые танцуют сами" text="Сильные танцоры из России и Бразилии. Участвуют в конгрессах и соревнованиях и ведут группы парами.">
          <RouterLink :to="{ name: 'teachers' }" class="btn btn-soft">Все преподаватели <UiIcon name="arrow-right" :size="16" /></RouterLink>
        </SectionHead>
      </div>
      <div class="scroll-x">
        <div class="container-x flex gap-3 lg:grid lg:grid-cols-6">
          <RouterLink v-for="t in db.teachers" :key="t.id" :to="{ name: 'teachers', query: { t: t.id } }" class="card flex w-[156px] shrink-0 flex-col items-center p-5 text-center transition-colors hover:border-line-strong lg:w-auto">
            <UiAvatar :name="t.name" :hue="t.hue" :size="84" />
            <b class="mt-3.5 text-[15px]">{{ t.name }}</b>
            <span class="mt-1 text-xs leading-snug text-muted">{{ t.styles }}</span>
          </RouterLink>
          <span class="w-1 shrink-0 lg:hidden" aria-hidden="true" />
        </div>
      </div>
    </section>

    <!-- ───── Абонементы ───── -->
    <section class="container-x py-7 md:py-14">
      <SectionHead eyebrow="Абонементы" :title="`Занятие от ${money(minPerVisit)}`" text="Чем чаще танцуете, тем дешевле выходит каждое занятие. Возможна рассрочка.">
        <RouterLink :to="{ name: 'prices' }" class="btn btn-soft">Все абонементы <UiIcon name="arrow-right" :size="16" /></RouterLink>
      </SectionHead>
      <PlanCalculator class="max-md:hidden" />
    </section>

    <!-- ───── Аренда залов ───── -->
    <section class="container-x py-7 md:py-14">
      <SectionHead eyebrow="Аренда залов" title="Два светлых зала в центре города" text="Для индивидуальных уроков, репетиций, мастер-классов и тренингов. Свободные часы видны онлайн — бронь занимает минуту.">
        <RouterLink :to="{ name: 'rent' }" class="btn btn-primary">Забронировать зал</RouterLink>
      </SectionHead>
      <div class="grid gap-4 md:grid-cols-2">
        <RouterLink v-for="h in db.halls" :key="h.id" :to="{ name: 'rent', query: { hall: h.id } }" class="card group flex flex-col gap-5 p-5 transition-colors hover:border-line-strong sm:flex-row sm:items-center sm:p-6">
          <div class="relative hidden h-32 w-full shrink-0 place-items-center overflow-hidden rounded-2xl bg-surface-2 sm:grid sm:w-44" aria-hidden="true">
            <div class="hall-floor" :style="{ width: `${(h.area / 75) * 78}%`, borderColor: h.color, background: `color-mix(in srgb, ${h.color} 14%, transparent)` }">
              <span class="tabular font-display text-lg font-extrabold">{{ h.area }} м²</span>
            </div>
          </div>
          <div class="min-w-0">
            <p class="text-xs font-bold uppercase tracking-widest text-faint">{{ h.subtitle }}</p>
            <h3 class="mt-1.5 text-xl font-extrabold">{{ h.name }}</h3>
            <p class="mt-2 text-sm text-muted">{{ h.features.join(' · ') }}</p>
            <p class="mt-3 text-sm"><b>от {{ money(h.pricePerHour) }}</b> <span class="text-muted">в час · до {{ h.capacity }} человек</span></p>
          </div>
        </RouterLink>
      </div>
    </section>

    <!-- ───── Услуги ───── -->
    <section class="container-x py-7 md:py-14">
      <SectionHead eyebrow="Ещё в студии" title="Для особых случаев" />
      <div class="m-rail grid gap-4 md:grid-cols-3" style="--rail-w: 74%">
        <article v-for="s in SERVICES" :key="s.title" class="card flex flex-col p-6">
          <span class="grid h-12 w-12 place-items-center rounded-2xl bg-surface-2 text-brand-ink"><UiIcon :name="s.icon" :size="22" /></span>
          <h3 class="mt-5 text-lg font-bold">{{ s.title }}</h3>
          <p class="mt-2.5 flex-1 text-sm text-muted">{{ s.text }}</p>
          <button v-if="s.interest" class="btn btn-soft mt-5 self-start" @click="ui.openTrial({ interest: s.interest })">{{ s.cta }}</button>
          <RouterLink v-else :to="{ name: 'prices', hash: '#certificate' }" class="btn btn-soft mt-5 self-start">{{ s.cta }}</RouterLink>
        </article>
      </div>
    </section>

    <!-- ───── FAQ ───── -->
    <section class="container-x py-7 md:py-14">
      <div class="grid gap-8 lg:grid-cols-[0.8fr_1.2fr]">
        <div>
          <p class="eyebrow">Вопросы</p>
          <h2 class="mt-3 text-[26px] font-extrabold sm:text-4xl">Коротко о главном</h2>
          <p class="mt-4 text-[15px] text-muted">Не нашли ответ? Позвоните <a :href="STUDIO.phoneHref" class="tabular font-semibold text-ink hover:underline">{{ STUDIO.phone }}</a> или оставьте заявку — перезвоним в рабочее время, {{ STUDIO.hours }}.</p>
          <button class="btn btn-soft mt-5" @click="ui.openTrial({ interest: 'unknown' })">Помочь с выбором</button>
        </div>
        <div class="grid gap-2.5">
          <details v-for="f in FAQ" :key="f.q" class="faq card group px-5 py-1">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-[15px] font-semibold sm:text-base">
              {{ f.q }}
              <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-surface-2 text-muted transition-transform group-open:rotate-45"><UiIcon name="plus" :size="16" /></span>
            </summary>
            <p class="pb-5 pr-10 text-sm leading-relaxed text-muted">{{ f.a }}</p>
          </details>
        </div>
      </div>
    </section>

    <!-- ───── Финальный CTA ───── -->
    <section class="container-x pt-6 md:pt-10">
      <div class="relative overflow-hidden rounded-[32px] p-7 text-white sm:p-12" style="background: linear-gradient(120deg, #ff0096 0%, #ff6a3d 62%, #ffb23e 115%)">
        <WaveMark color="#fff" :variant="2" :lines="14" class="absolute inset-0 h-full w-full opacity-30" />
        <div class="relative max-w-2xl">
          <h2 class="h-display text-[clamp(1.9rem,5vw,3.4rem)]">Первый танец ближе, чем кажется</h2>
          <p class="mt-4 text-base text-white/85 sm:text-lg">Оставьте заявку — подберём группу по уровню и расписанию. Пробный урок {{ STUDIO.trialPrice }} ₽.</p>
          <div class="mt-7 flex flex-wrap gap-3">
            <button class="btn btn-lg bg-white text-[#1b1222] hover:bg-white/90" @click="ui.openTrial()">Записаться на пробный</button>
            <RouterLink :to="{ name: 'schedule' }" class="btn btn-lg border-white/50 text-white hover:bg-white/10">Выбрать занятие</RouterLink>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.hero-blob {
  position: absolute;
  border-radius: 999px;
  filter: blur(20px);
  animation: drift 18s ease-in-out infinite;
  will-change: transform;
}
.hero-ribbons {
  opacity: 0.55;
  -webkit-mask-image: linear-gradient(90deg, transparent 0%, #000 38%, #000 100%), linear-gradient(180deg, #000 70%, transparent 100%);
  mask-image: linear-gradient(90deg, transparent 0%, #000 38%, #000 100%), linear-gradient(180deg, #000 70%, transparent 100%);
  -webkit-mask-composite: source-in;
  mask-composite: intersect;
}
@media (min-width: 1024px) {
  .hero-ribbons {
    opacity: 0.95;
  }
}
.dir-card::after {
  content: '';
  position: absolute;
  inset: 0;
  pointer-events: none;
  background: linear-gradient(180deg, color-mix(in srgb, var(--c) 16%, transparent) 0%, transparent 55%);
}
.hall-floor {
  display: grid;
  place-items: center;
  height: 70%;
  border: 1.5px dashed;
  border-radius: 12px;
}
.faq summary::-webkit-details-marker {
  display: none;
}
</style>
