<script setup lang="ts">
import { computed, ref } from 'vue'
import { db } from '@/api/db'
import PageHead from '@/components/PageHead.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'
import UiModal from '@/components/UiModal.vue'
import type { Delivery, ID, IntegrationId } from '@/domain/types'
import { fmtAgo, fmtClock } from '@/lib/dates'
import { useCrm } from '@/stores/crm'
import { useIntegrations } from '@/stores/integrations'
import { useUi } from '@/stores/ui'

const integ = useIntegrations()
const crm = useCrm()
const ui = useUi()

const byId = computed(() => new Map(db.integrations.map((i) => [i.id, i])))
const RATES = [0, 0.3, 0.6, 1]

// ── сводка ──
const tiles = computed(() => {
  const s = integ.stats
  return [
    { label: 'Успешность доставки', value: `${s.successRate}%`, hint: 'исходящие, завершённые', tone: s.successRate >= 99 ? 'text-ok' : s.successRate >= 90 ? '' : 'text-bad' },
    { label: 'Среднее время ответа', value: `${s.avgMs} мс`, hint: 'по успешным доставкам', tone: '' },
    { label: 'В пути', value: String(s.inFlight), hint: 'отправляются или ждут повтора', tone: s.inFlight ? 'text-sun' : '' },
    { label: 'Мёртвая очередь', value: String(s.failed), hint: 'исчерпали попытки, ждут разбора', tone: s.failed ? 'text-bad' : '' },
    { label: 'Доставлено с повтора', value: String(s.retried), hint: 'сбой внешней системы пережит', tone: '' },
    { label: 'Входящих вебхуков', value: String(s.inbound), hint: 'подпись проверена', tone: '' },
    { label: 'Дубликатов отсеяно', value: String(s.duplicates), hint: 'по ключу идемпотентности', tone: '' },
    { label: 'Событий в журнале', value: String(db.events.length), hint: 'доменные события платформы', tone: '' },
  ]
})

// ── симулятор ──
const SIMS: { id: string; icon: IconName; title: string; text: string; from: IntegrationId; run: () => string }[] = [
  { id: 'bukza', icon: 'door', title: 'Бронь из Bukza', text: 'reservation.created → бронь появляется в календаре залов. Обратно в Bukza не отправляется.', from: 'bukza', run: () => integ.simulateBukzaReservation() },
  { id: 'amo', icon: 'swap', title: 'Смена этапа в amoCRM', text: 'lead.status_changed → лид двигается по доске заявок. Эхо в amoCRM подавляется.', from: 'amocrm', run: () => integ.simulateAmoStageChange() },
  { id: 'pay', icon: 'copy', title: 'Повторный вебхук ЮKassa', text: 'payment.succeeded приходит дважды → второй распознаётся как дубликат, платёж не задваивается.', from: 'yookassa', run: () => integ.simulatePaymentDuplicate() },
]
function runSim(sim: (typeof SIMS)[number]) {
  ui.toast(sim.title, sim.run(), 'info')
}
let testN = 0
function testLead() {
  testN += 1
  crm.createLead({ name: `Тест интеграции №${testN}`, phone: '+7 (900) 555-77-00', interest: 'zouk', source: 'site', comment: 'Тестовая заявка из раздела «Интеграции»' })
  ui.toast('Тестовая заявка создана', 'Событие lead.created поставлено в очередь на доставку в amoCRM', 'info')
}

// ── журнал ──
type Tab = 'all' | 'out' | 'in' | 'failed' | 'flight'
const tab = ref<Tab>('all')
const only = ref<'all' | IntegrationId>('all')
const limit = ref(30)
const inFlight = (d: Delivery) => d.status === 'pending' || d.status === 'retrying'
const TABS = computed<{ id: Tab; label: string; count: number }[]>(() => [
  { id: 'all', label: 'Все', count: db.deliveries.length },
  { id: 'out', label: 'Исходящие', count: db.deliveries.filter((d) => d.direction === 'out').length },
  { id: 'in', label: 'Входящие', count: db.deliveries.filter((d) => d.direction === 'in').length },
  { id: 'failed', label: 'Сбои', count: db.deliveries.filter((d) => d.status === 'failed').length },
  { id: 'flight', label: 'В пути', count: db.deliveries.filter(inFlight).length },
])
const filtered = computed(() =>
  db.deliveries.filter((d) => {
    if (only.value !== 'all' && d.integrationId !== only.value) return false
    if (tab.value === 'out') return d.direction === 'out'
    if (tab.value === 'in') return d.direction === 'in'
    if (tab.value === 'failed') return d.status === 'failed'
    if (tab.value === 'flight') return inFlight(d)
    return true
  }),
)
const rows = computed(() => filtered.value.slice(0, limit.value))

const secsLeft = (d: Delivery) => Math.max(0, Math.ceil(((d.nextRetryAt ?? 0) - ui.now) / 1000))
function statusOf(d: Delivery): { label: string; badge: string } {
  if (d.status === 'pending') return { label: 'Отправляется', badge: 'badge-info' }
  if (d.status === 'retrying') return { label: `Повтор через ${secsLeft(d)} с`, badge: 'badge-warn' }
  if (d.status === 'failed') return { label: 'Сбой', badge: 'badge-bad' }
  if (d.status === 'duplicate') return { label: 'Дубликат', badge: '' }
  return { label: d.direction === 'in' ? 'Обработано' : 'Доставлено', badge: 'badge-ok' }
}
function ago(iso: string) {
  void ui.now // пересчитываем «N с назад» раз в секунду
  return fmtAgo(iso)
}

// ── детали доставки ──
const openId = ref<ID | null>(null)
const open = computed(() => db.deliveries.find((d) => d.id === openId.value) ?? null)
const headers = computed(() => {
  const d = open.value
  if (!d) return ''
  const [method, ...url] = d.endpoint.split(' ')
  return [
    `${method} ${url.join(' ')}`,
    'Content-Type: application/json',
    `Idempotency-Key: ${d.idempotencyKey}`,
    `X-Signature: sha256=${d.signature}`,
    `X-Event-Type: ${d.eventType}`,
    d.direction === 'out' ? `X-Attempt: ${Math.max(1, d.attempts)}/${d.maxAttempts}` : `X-Provider: ${d.integrationId}`,
  ].join('\n')
})
const steps = computed(() => {
  const d = open.value
  if (!d) return []
  if (d.direction === 'in') {
    return [
      { ok: true, text: 'Запрос принят, тело сохранено как есть' },
      { ok: true, text: 'Подпись HMAC-SHA256 сверена с секретом интеграции' },
      d.status === 'duplicate' ? { ok: false, text: 'Ключ уже обработан — отвечаем 200 и ничего не меняем' } : { ok: true, text: 'Ключ идемпотентности новый — запускаем обработчик' },
      ...(d.status === 'duplicate' ? [] : [{ ok: true, text: 'Бизнес-действие выполнено, ключ записан' }]),
    ]
  }
  const out = [{ ok: true, text: 'Событие записано в outbox вместе с бизнес-изменением' }]
  if (d.attempts > 0) out.push({ ok: d.status === 'delivered' && d.attempts === 1, text: d.attempts === 1 ? `Попытка 1 — ответ ${d.responseCode ?? '…'}` : `Попыток: ${d.attempts} из ${d.maxAttempts}, пауза между ними растёт` })
  if (d.status === 'delivered') out.push({ ok: true, text: `Доставлено за ${d.durationMs} мс, внешний идентификатор сохранён для сверки` })
  if (d.status === 'retrying') out.push({ ok: false, text: `${d.error} — следующий повтор через ${secsLeft(d)} с с тем же ключом` })
  if (d.status === 'failed') out.push({ ok: false, text: d.error ?? 'Доставка не удалась' })
  if (d.status === 'pending') out.push({ ok: true, text: 'Воркер очереди забрал задачу' })
  return out
})
function retry(d: Delivery) {
  integ.retry(d.id)
  ui.toast('Доставка поставлена в очередь', 'Повтор уйдёт с тем же ключом идемпотентности', 'info')
}
function retryAll() {
  integ.retryAllFailed()
  ui.toast('Сбои отправлены повторно', 'Все события из мёртвой очереди снова в работе', 'info')
}

const PRINCIPLES: { icon: IconName; title: string; text: string }[] = [
  { icon: 'database', title: 'Outbox вместо «отправим по пути»', text: 'Событие пишется в базу в одной транзакции с бизнес-изменением. Заявка не может сохраниться, а событие потеряться — и наоборот.' },
  { icon: 'copy', title: 'Идемпотентность', text: 'У каждой доставки стабильный ключ. Повтор после таймаута безопасен: внешняя система не создаст вторую сделку или платёж.' },
  { icon: 'refresh', title: 'Повторы и мёртвая очередь', text: 'Пауза между попытками растёт экспоненциально. Когда попытки исчерпаны, событие не пропадает — оно ждёт ручного разбора здесь.' },
  { icon: 'shield', title: 'Подпись и проверка входящих', text: 'Исходящие подписаны HMAC-SHA256, входящие проверяются по секрету провайдера. Запрос без верной подписи отклоняется.' },
  { icon: 'swap', title: 'Без эхо-петель', text: 'Изменение, пришедшее из amoCRM или Bukza, помечается источником и не отправляется обратно в ту же систему.' },
  { icon: 'search', title: 'Ежедневная сверка', text: 'Раз в сутки задача сравнивает брони, сделки и платежи с внешними системами и поднимает расхождения, если вебхук всё же не дошёл.' },
]
</script>

<template>
  <div>
    <PageHead title="Интеграции" subtitle="Платформа общается с amoCRM, Bukza, ЮKassa и Telegram через события и вебхуки. Здесь видно каждую доставку: что отправили, что ответили, сколько раз повторяли и почему данные не расходятся.">
      <button class="btn btn-soft" @click="testLead"><UiIcon name="send" :size="16" /> Тестовая заявка</button>
      <button v-if="integ.stats.failed" class="btn btn-primary" @click="retryAll"><UiIcon name="refresh" :size="16" /> Повторить сбои · {{ integ.stats.failed }}</button>
    </PageHead>

    <!-- сводка -->
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
      <div v-for="t in tiles" :key="t.label" class="card p-4">
        <div class="text-xs font-semibold text-faint">{{ t.label }}</div>
        <div class="tabular mt-1.5 font-display text-xl font-bold sm:text-2xl" :class="t.tone">{{ t.value }}</div>
        <div class="mt-1 text-[11.5px] leading-snug text-muted">{{ t.hint }}</div>
      </div>
    </div>

    <!-- коннекторы -->
    <h2 class="mb-3 mt-8 font-sans text-base font-bold tracking-normal">Подключённые системы</h2>
    <div class="grid gap-3 lg:grid-cols-2">
      <article v-for="i in db.integrations" :key="i.id" class="card card-pad" :class="i.enabled ? '' : 'opacity-70'">
        <div class="flex items-start gap-3">
          <span class="grid h-11 w-11 shrink-0 place-items-center rounded-[14px] font-display text-base font-extrabold text-white" :style="{ background: i.color }">{{ i.title[0] }}</span>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
              <h3 class="font-sans text-base font-bold tracking-normal">{{ i.title }}</h3>
              <span class="badge" :class="!i.enabled ? '' : integ.statsFor(i.id).failed ? 'badge-bad' : integ.statsFor(i.id).inFlight ? 'badge-warn' : 'badge-ok'">
                <i class="dot" :class="i.enabled && integ.statsFor(i.id).inFlight ? 'dot-live' : ''" style="width: 6px; height: 6px" />
                {{ !i.enabled ? 'выключена' : integ.statsFor(i.id).failed ? `сбоев: ${integ.statsFor(i.id).failed}` : integ.statsFor(i.id).inFlight ? 'идёт обмен' : 'в норме' }}
              </span>
            </div>
            <div class="text-[13px] text-muted">{{ i.role }}</div>
          </div>
          <button role="switch" :aria-checked="i.enabled" :aria-label="`${i.title}: ${i.enabled ? 'выключить' : 'включить'}`" class="relative h-7 w-12 shrink-0 rounded-full transition-colors" :class="i.enabled ? 'bg-ok' : 'bg-surface-3'" @click="integ.setEnabled(i.id, !i.enabled)">
            <span class="absolute top-1 h-5 w-5 rounded-full bg-white shadow transition-[left]" :style="{ left: i.enabled ? '24px' : '4px' }" />
          </button>
        </div>
        <p class="mt-3 text-[13.5px] leading-relaxed text-muted">{{ i.description }}</p>

        <dl class="mt-4 grid gap-2 text-[12.5px]">
          <div class="flex items-start gap-2"><UiIcon name="link" :size="14" class="mt-0.5 text-faint" /><dd class="min-w-0 break-all font-mono text-xs text-ink">{{ i.endpoint }}</dd></div>
          <div class="flex items-start gap-2"><UiIcon name="shield" :size="14" class="mt-0.5 text-faint" /><dd class="text-muted">{{ i.auth }}</dd></div>
        </dl>

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
          <div>
            <div class="mb-1.5 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-faint"><UiIcon name="arrow-up-right" :size="13" /> Отправляем</div>
            <div class="flex flex-wrap gap-1"><code v-for="e in i.subscribes" :key="e" class="rounded-md bg-surface-2 px-1.5 py-0.5 font-mono text-[11px] text-muted">{{ e }}</code></div>
          </div>
          <div>
            <div class="mb-1.5 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-faint"><UiIcon name="inbox" :size="13" /> Принимаем</div>
            <div class="flex flex-wrap gap-1"><code v-for="e in i.accepts" :key="e" class="rounded-md bg-surface-2 px-1.5 py-0.5 font-mono text-[11px] text-muted">{{ e }}</code></div>
          </div>
        </div>

        <div class="divider my-4" />
        <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
          <div class="tabular text-xs text-muted">
            <b class="text-ink">{{ integ.statsFor(i.id).total }}</b> доставок
            <template v-if="integ.statsFor(i.id).last"> · последняя {{ ago(integ.statsFor(i.id).last!) }}</template>
          </div>
          <div class="ml-auto flex items-center gap-2">
            <span class="text-xs text-faint" title="Демо-ручка: доля запросов, на которые «внешняя система» ответит ошибкой">Сбои</span>
            <div class="flex rounded-[10px] border border-line bg-surface-2 p-0.5" role="group" :aria-label="`Симулировать сбои ${i.title}`">
              <button v-for="r in RATES" :key="r" class="tabular h-7 rounded-lg px-2 text-xs font-bold transition-colors" :class="i.failureRate === r ? (r ? 'bg-bad text-white' : 'bg-ink text-bg') : 'text-muted hover:text-ink'" :aria-pressed="i.failureRate === r" @click="integ.setFailureRate(i.id, r)">{{ r * 100 }}%</button>
            </div>
          </div>
        </div>
      </article>
    </div>
    <p class="mt-2.5 flex items-start gap-2 text-xs text-faint"><UiIcon name="info" :size="14" class="mt-0.5" /> «Сбои» — демо-ручка: задаёт долю запросов, на которые внешняя система ответит ошибкой. Поставьте 100%, создайте тестовую заявку и посмотрите, как доставка уходит в повторы и мёртвую очередь.</p>

    <!-- симулятор входящих -->
    <h2 class="mb-3 mt-8 font-sans text-base font-bold tracking-normal">Симулятор входящих вебхуков</h2>
    <div class="grid gap-3 md:grid-cols-3">
      <button v-for="s in SIMS" :key="s.id" class="card card-pad group text-left transition-colors hover:border-line-strong" @click="runSim(s)">
        <div class="flex items-center gap-3">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl" :style="{ background: `color-mix(in srgb, ${byId.get(s.from)?.color} 18%, transparent)`, color: byId.get(s.from)?.color }"><UiIcon :name="s.icon" /></span>
          <b class="min-w-0 flex-1 text-sm">{{ s.title }}</b>
          <UiIcon name="play" :size="15" class="text-faint transition-colors group-hover:text-brand-ink" />
        </div>
        <p class="mt-3 text-[13px] leading-relaxed text-muted">{{ s.text }}</p>
      </button>
    </div>

    <!-- журнал -->
    <section class="card mt-8 overflow-hidden">
      <div class="flex flex-wrap items-center gap-x-3 gap-y-2.5 p-4">
        <h2 class="flex items-center gap-2 font-sans text-base font-bold tracking-normal">Журнал доставок <i v-if="integ.stats.inFlight" class="dot dot-live text-sun" /></h2>
        <div class="scroll-x ml-auto flex max-w-full items-center gap-1.5">
          <button v-for="t in TABS" :key="t.id" class="chip shrink-0" :class="{ 'chip-active': tab === t.id }" @click="((tab = t.id), (limit = 30))">
            {{ t.label }} <span class="tabular text-[11px] opacity-70">{{ t.count }}</span>
          </button>
          <select v-model="only" class="input input-sm w-auto shrink-0 rounded-full" aria-label="Интеграция">
            <option value="all">Все системы</option>
            <option v-for="i in db.integrations" :key="i.id" :value="i.id">{{ i.title }}</option>
          </select>
        </div>
      </div>

      <div class="hidden border-y border-line px-4 py-2 text-[11px] font-bold uppercase tracking-wider text-faint lg:grid lg:grid-cols-[28px_104px_minmax(0,168px)_minmax(0,1fr)_150px_48px_44px_64px_86px] lg:gap-3">
        <span /><span>Система</span><span>Событие</span><span>Что произошло</span><span>Статус</span><span class="text-right">Попытки</span><span class="text-right">Код</span><span class="text-right">Время</span><span class="text-right">Когда</span>
      </div>
      <TransitionGroup name="list" tag="div" class="relative border-t border-line lg:border-t-0">
        <button
          v-for="d in rows"
          :key="d.id"
          class="grid w-full grid-cols-[28px_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 border-b border-line bg-surface px-4 py-3 text-left text-[13px] transition-colors last:border-b-0 hover:bg-surface-2 lg:grid-cols-[28px_104px_minmax(0,168px)_minmax(0,1fr)_150px_48px_44px_64px_86px]"
          @click="openId = d.id"
        >
          <span class="grid h-7 w-7 place-items-center rounded-lg" :class="d.direction === 'out' ? 'bg-sky/15 text-sky' : 'bg-violet/15 text-violet'" :title="d.direction === 'out' ? 'Исходящий запрос' : 'Входящий вебхук'">
            <UiIcon :name="d.direction === 'out' ? 'arrow-up-right' : 'inbox'" :size="14" />
          </span>
          <span class="flex min-w-0 items-center gap-1.5 font-semibold"><i class="dot shrink-0" :style="{ color: byId.get(d.integrationId)?.color, width: '6px', height: '6px' }" /><span class="truncate">{{ byId.get(d.integrationId)?.title }}</span></span>
          <span class="justify-self-end lg:order-none lg:col-start-5 lg:justify-self-start">
            <span class="badge" :class="statusOf(d).badge"><span v-if="d.status === 'pending'" class="spinner" style="width: 11px; height: 11px" />{{ statusOf(d).label }}</span>
          </span>
          <code class="col-span-2 col-start-2 truncate font-mono text-xs text-muted lg:col-span-1 lg:col-start-3 lg:row-start-1">{{ d.eventType }}</code>
          <span class="col-span-2 col-start-2 truncate lg:col-span-1 lg:col-start-4 lg:row-start-1">{{ d.summary }}</span>
          <span class="tabular hidden text-right text-muted lg:col-start-6 lg:row-start-1 lg:block" :class="d.attempts > 1 ? '!text-sun' : ''">{{ d.attempts }}/{{ d.maxAttempts }}</span>
          <span class="tabular hidden text-right lg:col-start-7 lg:row-start-1 lg:block" :class="!d.responseCode ? 'text-faint' : d.responseCode >= 400 ? 'text-bad' : 'text-ok'">{{ d.responseCode ?? '—' }}</span>
          <span class="tabular hidden text-right text-muted lg:col-start-8 lg:row-start-1 lg:block">{{ d.durationMs ? `${d.durationMs} мс` : '—' }}</span>
          <span class="tabular col-span-2 col-start-2 text-xs text-faint lg:col-span-1 lg:col-start-9 lg:row-start-1 lg:text-right" :title="fmtClock(d.createdAt)">
            {{ ago(d.createdAt) }}<span class="lg:hidden"> · попытки {{ d.attempts }}/{{ d.maxAttempts }}<template v-if="d.responseCode"> · код {{ d.responseCode }}</template></span>
          </span>
        </button>
      </TransitionGroup>
      <p v-if="!rows.length" class="border-t border-line px-4 py-10 text-center text-sm text-muted">По этим фильтрам доставок нет</p>
      <div v-if="filtered.length > limit" class="border-t border-line p-3 text-center">
        <button class="btn btn-soft btn-sm" @click="limit += 30">Показать ещё · осталось {{ filtered.length - limit }}</button>
      </div>
    </section>

    <!-- принципы -->
    <h2 class="mb-1 mt-10 text-xl font-bold">Как обеспечена корректность обмена</h2>
    <p class="mb-4 max-w-2xl text-sm text-muted">Шесть правил, по которым построена шина событий. В прототипе они работают в браузере, на бэкенде — это таблицы outbox и журнал вебхуков плюс воркеры очереди.</p>
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
      <div v-for="(p, n) in PRINCIPLES" :key="p.title" class="card card-pad">
        <div class="flex items-center gap-3">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand/12 text-brand-ink"><UiIcon :name="p.icon" /></span>
          <span class="tabular font-display text-xs font-bold text-faint">0{{ n + 1 }}</span>
        </div>
        <h3 class="mt-3 font-sans text-[15px] font-bold tracking-normal">{{ p.title }}</h3>
        <p class="mt-1.5 text-[13.5px] leading-relaxed text-muted">{{ p.text }}</p>
      </div>
    </div>

    <!-- детали доставки -->
    <UiModal :open="!!open" side="right" size="lg" title="Доставка" @close="openId = null">
      <template v-if="open" #header>
        <p class="eyebrow" :style="{ color: byId.get(open.integrationId)?.color }">{{ open.direction === 'out' ? 'Исходящий запрос' : 'Входящий вебхук' }} · {{ byId.get(open.integrationId)?.title }}</p>
        <h3 class="mt-2 text-lg font-bold sm:text-xl">{{ open.summary }}</h3>
        <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
          <span class="badge" :class="statusOf(open).badge"><span v-if="open.status === 'pending'" class="spinner" style="width: 11px; height: 11px" />{{ statusOf(open).label }}</span>
          <code class="badge font-mono">{{ open.eventType }}</code>
          <span class="tabular text-xs text-faint">{{ fmtClock(open.createdAt) }} · {{ ago(open.createdAt) }}</span>
        </div>
      </template>

      <div v-if="open" class="space-y-5">
        <div class="grid grid-cols-3 gap-2">
          <div class="rounded-2xl border border-line bg-surface-2 p-3">
            <div class="text-[11.5px] font-semibold text-faint">Попытки</div>
            <div class="tabular mt-1 font-display text-lg font-bold" :class="open.attempts > 1 ? 'text-sun' : ''">{{ open.attempts }}<span class="text-sm text-faint"> / {{ open.maxAttempts }}</span></div>
          </div>
          <div class="rounded-2xl border border-line bg-surface-2 p-3">
            <div class="text-[11.5px] font-semibold text-faint">Ответ</div>
            <div class="tabular mt-1 font-display text-lg font-bold" :class="!open.responseCode ? 'text-faint' : open.responseCode >= 400 ? 'text-bad' : 'text-ok'">{{ open.responseCode ?? '—' }}</div>
          </div>
          <div class="rounded-2xl border border-line bg-surface-2 p-3">
            <div class="text-[11.5px] font-semibold text-faint">Время</div>
            <div class="tabular mt-1 font-display text-lg font-bold">{{ open.durationMs ?? '—' }}<span v-if="open.durationMs" class="text-sm text-faint"> мс</span></div>
          </div>
        </div>

        <div>
          <h4 class="mb-2 font-sans text-sm font-bold tracking-normal">Как прошла доставка</h4>
          <ol class="space-y-2">
            <li v-for="(s, n) in steps" :key="n" class="flex items-start gap-2.5 text-[13.5px]">
              <UiIcon :name="s.ok ? 'check-circle' : 'alert'" :size="16" class="mt-0.5" :class="s.ok ? 'text-ok' : open.status === 'duplicate' ? 'text-muted' : open.status === 'failed' ? 'text-bad' : 'text-sun'" />
              <span>{{ s.text }}</span>
            </li>
          </ol>
        </div>

        <div>
          <h4 class="mb-2 font-sans text-sm font-bold tracking-normal">Запрос</h4>
          <pre class="code">{{ headers }}</pre>
        </div>
        <div>
          <h4 class="mb-2 font-sans text-sm font-bold tracking-normal">Тело · JSON</h4>
          <pre class="code max-h-[320px]">{{ JSON.stringify(open.payload, null, 2) }}</pre>
        </div>
        <p class="flex items-start gap-2 text-xs text-faint"><UiIcon name="info" :size="14" class="mt-0.5" /> В демо подпись — детерминированный хеш вместо HMAC-SHA256, а запрос никуда не уходит. Формат заголовков и логика повторов соответствуют боевой схеме.</p>
      </div>

      <template v-if="open && open.direction === 'out' && (open.status === 'failed' || open.status === 'retrying')" #footer>
        <span v-if="byId.get(open.integrationId)?.failureRate" class="mr-auto text-xs text-sun">У {{ byId.get(open.integrationId)?.title }} включена симуляция сбоев {{ (byId.get(open.integrationId)?.failureRate ?? 0) * 100 }}%</span>
        <button class="btn btn-primary" @click="retry(open)"><UiIcon name="refresh" :size="16" /> Повторить доставку</button>
      </template>
    </UiModal>
  </div>
</template>
