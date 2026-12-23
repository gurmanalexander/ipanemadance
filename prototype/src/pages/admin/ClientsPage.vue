<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { db } from '@/api/db'
import PageHead from '@/components/PageHead.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import UiModal from '@/components/UiModal.vue'
import type { Client, ClientSource, DanceRole, ID, Payment, Subscription } from '@/domain/types'
import { diffDays, fmtDateShort, fmtDayHuman, today, toISO } from '@/lib/dates'
import { DAYS, maskPhone, money, nPlural, phoneValid } from '@/lib/format'
import { SUB_STATUS, useBilling } from '@/stores/billing'
import type { ClientSegment } from '@/stores/crm'
import { SOURCES, useCrm } from '@/stores/crm'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

const crm = useCrm()
const billing = useBilling()
const schedule = useSchedule()
const ui = useUi()
const route = useRoute()
const router = useRouter()

const SEGMENTS: Record<ClientSegment, { label: string; one: string; badge: string; hint: string }> = {
  active: { label: 'Активные', one: 'Активный', badge: 'badge-ok', hint: 'Ходят по действующему абонементу' },
  expiring: { label: 'Заканчивается', one: 'Заканчивается', badge: 'badge-warn', hint: 'Осталось до 5 дней или 1 занятие' },
  pending: { label: 'Ждут активации', one: 'Ждёт активации', badge: 'badge-info', hint: 'Купили, но ещё не пришли' },
  sleeping: { label: 'Спящие', one: 'Спящий', badge: '', hint: 'Абонемент закончился, новый не куплен' },
  new: { label: 'Без покупок', one: 'Без покупок', badge: 'badge-brand', hint: 'Ещё ничего не покупали' },
}
const ROLE: Record<DanceRole, string> = { leader: 'Партнёр', follower: 'Партнёрша' }
const STATUS_LABEL = { booked: 'записан', attended: 'был', missed: 'пропуск', cancelled: 'отмена' } as const

// ── строки таблицы ──
const rows = computed(() =>
  db.clients.map((c) => {
    const sub = billing.currentSub(c.id)
    return { client: c, segment: crm.segmentOf(c.id), sub, last: crm.lastVisit.get(c.id) ?? null }
  }),
)
const counts = computed(() => {
  const m: Record<string, number> = { all: rows.value.length }
  for (const r of rows.value) m[r.segment] = (m[r.segment] ?? 0) + 1
  return m
})

const query = ref('')
const segment = ref<ClientSegment | 'all'>('all')
type SortKey = 'name' | 'last' | 'left' | 'created'
const sort = ref<SortKey>('last')
const limit = ref(20)
watch([query, segment, sort], () => (limit.value = 20))

const filtered = computed(() => {
  const q = query.value.trim().toLowerCase()
  const digits = q.replace(/\D/g, '')
  const list = rows.value.filter((r) => {
    if (segment.value !== 'all' && r.segment !== segment.value) return false
    if (!q) return true
    return r.client.name.toLowerCase().includes(q) || (digits.length > 2 && r.client.phone.replace(/\D/g, '').includes(digits))
  })
  const by: Record<SortKey, (a: (typeof list)[number], b: (typeof list)[number]) => number> = {
    name: (a, b) => a.client.name.localeCompare(b.client.name, 'ru'),
    last: (a, b) => (b.last ?? '').localeCompare(a.last ?? ''),
    left: (a, b) => (a.sub?.visitsLeft ?? 99) - (b.sub?.visitsLeft ?? 99),
    created: (a, b) => b.client.createdAt.localeCompare(a.client.createdAt),
  }
  return [...list].sort(by[sort.value])
})
const visible = computed(() => filtered.value.slice(0, limit.value))

function subLine(sub: Subscription | null): string {
  if (!sub) return '—'
  if (sub.status === 'pending') return `${billing.plan(sub.planId).title} · активировать до ${fmtDateShort(sub.activateBy)}`
  const until = sub.expiresAt ? ` · до ${fmtDateShort(sub.expiresAt)}` : ''
  return `${sub.visitsLeft} из ${sub.visitsTotal}${until}`
}
function lastLine(d: string | null): string {
  if (!d) return 'не был(а)'
  const n = diffDays(today(), d)
  return n <= 1 ? fmtDayHuman(d) : n < 31 ? `${nPlural(n, DAYS)} назад` : fmtDateShort(d)
}

// ── карточка клиента ──
const openId = ref<ID | null>(typeof route.query.id === 'string' ? route.query.id : null)
const current = computed(() => db.clients.find((c) => c.id === openId.value) ?? null)
const note = ref('')
watch(current, (c) => (note.value = c?.note ?? ''), { immediate: true })
function open(c: Client) {
  openId.value = c.id
}
function close() {
  openId.value = null
  if (route.query.id) router.replace({ query: {} })
}
const subs = computed(() => (current.value ? billing.subsOf(current.value.id) : []))
const history = computed(() => (current.value ? schedule.enrollmentsOf(current.value.id).reverse().slice(0, 12) : []))
const paidTotal = computed(() => (current.value ? db.payments.filter((p) => p.clientId === current.value!.id && p.status === 'succeeded').reduce((s, p) => s + p.amount, 0) : 0))
const visitsTotal = computed(() => (current.value ? db.enrollments.filter((e) => e.clientId === current.value!.id && e.status === 'attended').length : 0))

function saveNote() {
  if (!current.value || note.value === (current.value.note ?? '')) return
  crm.updateClient(current.value.id, { note: note.value.trim() || undefined })
  ui.toast('Заметка сохранена')
}
function freeze(sub: Subscription) {
  billing.toggleFreeze(sub.id)
  ui.toast(sub.status === 'frozen' ? 'Абонемент заморожен' : 'Абонемент разморожен', sub.status === 'frozen' ? 'Срок действия продлится на время заморозки' : 'Срок действия продлён на время заморозки', 'info')
}

// продажа абонемента на ресепшене
const selling = ref(false)
const sale = reactive({ planId: 'p8', method: 'cash' as Payment['method'] })
function sell() {
  if (!current.value) return
  const plan = billing.plan(sale.planId)
  billing.sellAtDesk(current.value.id, sale.planId, sale.method)
  selling.value = false
  ui.toast('Абонемент продан', `${current.value.name} · ${plan.title} · ${money(plan.price)}`)
}

// запись на занятие администратором
const enrolling = ref(false)
const sessionKey = ref('')
const options = computed(() => (enrolling.value ? schedule.upcoming(40, (s) => s.free > 0) : []))
function startEnroll() {
  enrolling.value = true
  selling.value = false
  sessionKey.value = ''
}
function enroll() {
  if (!current.value || !sessionKey.value) return
  const res = schedule.enroll(current.value.id, sessionKey.value, { byAdmin: true })
  if (res.ok) {
    const s = schedule.sessionByKey(sessionKey.value)
    ui.toast('Клиент записан', `${current.value.name} → ${s?.template.title}, ${fmtDayHuman(s?.date ?? today()).toLowerCase()} ${s?.time}`)
    enrolling.value = false
  } else ui.toast('Не получилось записать', res.message, 'warn')
}

// ── новый клиент ──
const creating = ref(false)
const draft = reactive({ name: '', phone: '+7', role: 'follower' as DanceRole, source: 'walk-in' as ClientSource })
const draftTouched = ref(false)
function openCreate() {
  Object.assign(draft, { name: '', phone: '+7', role: 'follower', source: 'walk-in' })
  draftTouched.value = false
  creating.value = true
}
function create() {
  draftTouched.value = true
  if (draft.name.trim().length < 2 || !phoneValid(draft.phone)) return
  const c = crm.addClient({ ...draft })
  creating.value = false
  segment.value = 'all'
  sort.value = 'created'
  ui.toast('Клиент добавлен', c.name)
  openId.value = c.id
}
const since = (c: Client) => fmtDateShort(toISO(new Date(c.createdAt)))
</script>

<template>
  <div>
    <PageHead title="Клиенты" subtitle="Единая база учеников: абонементы, посещения и сегменты для удержания.">
      <button class="btn btn-primary btn-sm" @click="openCreate"><UiIcon name="plus" :size="15" /> Добавить клиента</button>
    </PageHead>

    <!-- сегменты -->
    <div class="scroll-x -mx-4 flex gap-1.5 px-4 sm:mx-0 sm:flex-wrap sm:px-0">
      <button class="chip shrink-0" :class="{ 'chip-active': segment === 'all' }" @click="segment = 'all'">Все <span class="tabular opacity-60">{{ counts.all }}</span></button>
      <button v-for="(s, key) in SEGMENTS" :key="key" class="chip shrink-0" :class="{ 'chip-active': segment === key }" :title="s.hint" @click="segment = key">{{ s.label }} <span class="tabular opacity-60">{{ counts[key] ?? 0 }}</span></button>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-2">
      <div class="relative min-w-0 basis-full sm:max-w-[320px] sm:flex-1 sm:basis-auto">
        <UiIcon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-faint" :size="16" />
        <input v-model="query" class="input input-sm !h-[38px] !pl-9" type="search" placeholder="Имя или телефон" aria-label="Поиск по клиентам" />
      </div>
      <select v-model="sort" class="input input-sm !h-[38px] !w-auto" aria-label="Сортировка">
        <option value="last">Сначала недавние визиты</option>
        <option value="left">Меньше занятий осталось</option>
        <option value="created">Сначала новые</option>
        <option value="name">По имени</option>
      </select>
      <span class="tabular ml-auto hidden text-[13px] text-muted sm:block">Найдено: {{ filtered.length }}</span>
    </div>

    <!-- таблица (от md) -->
    <div class="card mt-3 hidden overflow-hidden md:block">
      <div class="scroll-x">
        <table class="table">
          <thead>
            <tr><th>Клиент</th><th>Сегмент</th><th>Абонемент</th><th>Последний визит</th><th>Источник</th><th /></tr>
          </thead>
          <tbody>
            <tr v-for="r in visible" :key="r.client.id" class="cursor-pointer" tabindex="0" @click="open(r.client)" @keydown.enter="open(r.client)">
              <td>
                <div class="flex items-center gap-3">
                  <UiAvatar :name="r.client.name" :size="34" />
                  <div class="min-w-0">
                    <div class="truncate font-semibold">{{ r.client.name }}</div>
                    <div class="tabular text-xs text-muted">{{ r.client.phone }} · {{ ROLE[r.client.role].toLowerCase() }}</div>
                  </div>
                </div>
              </td>
              <td><span class="badge" :class="SEGMENTS[r.segment].badge">{{ SEGMENTS[r.segment].one }}</span></td>
              <td class="tabular whitespace-nowrap" :class="r.sub ? '' : 'text-faint'">{{ subLine(r.sub) }}</td>
              <td class="whitespace-nowrap" :class="r.last ? '' : 'text-faint'">{{ lastLine(r.last) }}</td>
              <td class="whitespace-nowrap text-muted">{{ SOURCES[r.client.source] }}</td>
              <td class="w-8 text-faint"><UiIcon name="chevron-right" :size="16" /></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- список карточек (телефон) -->
    <ul class="mt-3 grid gap-2 md:hidden">
      <li v-for="r in visible" :key="r.client.id">
        <button class="card flex w-full items-center gap-3 p-3 text-left" @click="open(r.client)">
          <UiAvatar :name="r.client.name" :size="40" />
          <span class="min-w-0 flex-1">
            <span class="flex items-center gap-2"><b class="truncate text-sm">{{ r.client.name }}</b><span class="badge shrink-0" :class="SEGMENTS[r.segment].badge">{{ SEGMENTS[r.segment].one }}</span></span>
            <span class="tabular mt-0.5 block truncate text-xs text-muted">{{ r.sub ? subLine(r.sub) : 'нет абонемента' }}</span>
            <span class="mt-0.5 block truncate text-xs text-faint">визит: {{ lastLine(r.last) }} · {{ ROLE[r.client.role].toLowerCase() }}</span>
          </span>
          <UiIcon name="chevron-right" class="text-faint" :size="16" />
        </button>
      </li>
    </ul>

    <div v-if="!filtered.length" class="card mt-3 grid place-items-center gap-2 p-10 text-center">
      <UiIcon name="search" class="text-faint" :size="26" />
      <p class="text-sm text-muted">Никого не нашли. Попробуйте другой запрос или сегмент.</p>
    </div>
    <div v-if="filtered.length > limit" class="mt-4 text-center">
      <button class="btn btn-soft" @click="limit += 20">Показать ещё <span class="tabular text-muted">{{ Math.min(20, filtered.length - limit) }} из {{ filtered.length - limit }}</span></button>
    </div>

    <!-- карточка клиента -->
    <UiModal :open="!!current" side="right" size="lg" @close="close">
      <template #header>
        <div v-if="current" class="flex items-center gap-3.5">
          <UiAvatar :name="current.name" :size="52" />
          <div class="min-w-0">
            <h3 class="truncate font-sans text-xl font-bold tracking-normal">{{ current.name }}</h3>
            <div class="mt-1 flex flex-wrap items-center gap-1.5">
              <span class="badge" :class="SEGMENTS[crm.segmentOf(current.id)].badge">{{ SEGMENTS[crm.segmentOf(current.id)].one }}</span>
              <span class="badge">{{ ROLE[current.role] }}</span>
              <span v-for="t in current.tags" :key="t" class="badge">{{ t }}</span>
            </div>
          </div>
        </div>
      </template>

      <div v-if="current" class="space-y-6">
        <div class="grid grid-cols-3 gap-2">
          <div class="rounded-2xl bg-surface-2 p-3"><div class="text-[11.5px] text-muted">Оплачено</div><div class="tabular mt-1 text-[15px] font-bold">{{ money(paidTotal) }}</div></div>
          <div class="rounded-2xl bg-surface-2 p-3"><div class="text-[11.5px] text-muted">Посещений</div><div class="tabular mt-1 text-[15px] font-bold">{{ visitsTotal }}</div></div>
          <div class="rounded-2xl bg-surface-2 p-3"><div class="text-[11.5px] text-muted">В студии с</div><div class="mt-1 text-[15px] font-bold">{{ since(current) }}</div></div>
        </div>

        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
          <button class="btn btn-primary" @click="((selling = !selling), (enrolling = false))"><UiIcon name="ticket" :size="16" /> Продать абонемент</button>
          <button class="btn btn-soft" @click="startEnroll"><UiIcon name="calendar" :size="16" /> Записать</button>
          <a :href="`tel:${current.phone.replace(/[^+\d]/g, '')}`" class="btn btn-soft col-span-2 sm:col-span-1"><UiIcon name="phone" :size="16" /> <span class="tabular">{{ current.phone }}</span></a>
        </div>

        <!-- продажа -->
        <div v-if="selling" class="animate-fade-up rounded-2xl border border-brand/40 bg-brand/5 p-4">
          <p class="text-sm font-bold">Продажа на ресепшене</p>
          <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
            <button v-for="p in db.plans" :key="p.id" class="rounded-xl border p-3 text-left transition-colors" :class="sale.planId === p.id ? 'border-brand bg-brand/10' : 'border-line bg-surface'" @click="sale.planId = p.id">
              <div class="text-[13px] font-semibold">{{ p.title }}</div>
              <div class="tabular mt-0.5 text-xs text-muted">{{ money(p.price) }} · {{ nPlural(p.days, DAYS) }}</div>
            </button>
          </div>
          <div class="mt-3 flex flex-wrap items-center gap-2">
            <div class="flex rounded-xl border border-line bg-surface p-0.5 text-[13px] font-semibold" role="radiogroup" aria-label="Способ оплаты">
              <button v-for="m in [{ id: 'cash', label: 'Наличные' }, { id: 'card', label: 'Терминал' }, { id: 'sbp', label: 'СБП' }] as const" :key="m.id" role="radio" :aria-checked="sale.method === m.id" class="h-8 rounded-[10px] px-3" :class="sale.method === m.id ? 'bg-ink text-bg' : 'text-muted'" @click="sale.method = m.id">{{ m.label }}</button>
            </div>
            <button class="btn btn-solid btn-sm ml-auto !h-9" @click="sell">Провести · {{ money(billing.plan(sale.planId).price) }}</button>
          </div>
        </div>

        <!-- запись -->
        <div v-if="enrolling" class="animate-fade-up rounded-2xl border border-line bg-surface-2 p-4">
          <label class="label" for="cl-session">Занятие</label>
          <select id="cl-session" v-model="sessionKey" class="input">
            <option value="" disabled>Выберите занятие</option>
            <option v-for="s in options" :key="s.key" :value="s.key">{{ fmtDayHuman(s.date) }}, {{ s.time }} · {{ s.template.title }} · свободно {{ s.free }}</option>
          </select>
          <div class="mt-3 flex items-center justify-between gap-3">
            <p class="text-xs text-muted">Администратор может записать без абонемента — оплата на месте.</p>
            <button class="btn btn-solid btn-sm shrink-0" :disabled="!sessionKey" @click="enroll">Записать</button>
          </div>
        </div>

        <!-- абонементы -->
        <section>
          <h4 class="font-sans text-xs font-bold uppercase tracking-widest text-faint">Абонементы</h4>
          <ul v-if="subs.length" class="mt-3 space-y-2">
            <li v-for="s in subs.slice(0, 5)" :key="s.id" class="rounded-2xl border border-line p-3.5" :class="s.status === 'expired' || s.status === 'used' ? 'opacity-60' : ''">
              <div class="flex flex-wrap items-center gap-2">
                <b class="text-sm">{{ billing.plan(s.planId).title }}</b>
                <span class="badge" :class="SUB_STATUS[s.status].badge">{{ SUB_STATUS[s.status].label }}</span>
                <span class="tabular ml-auto text-xs text-muted">
                  <template v-if="s.status === 'pending'">активировать до {{ fmtDateShort(s.activateBy) }}</template>
                  <template v-else-if="s.expiresAt">до {{ fmtDateShort(s.expiresAt) }}</template>
                </span>
              </div>
              <div class="mt-2.5 flex items-center gap-3">
                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-3"><span class="block h-full rounded-full" :class="s.status === 'active' || s.status === 'pending' ? 'bg-brand' : 'bg-faint'" :style="{ width: `${(s.visitsLeft / s.visitsTotal) * 100}%` }" /></div>
                <span class="tabular text-xs font-semibold">{{ s.visitsLeft }} / {{ s.visitsTotal }}</span>
                <button v-if="s.status === 'active' || s.status === 'frozen'" class="btn btn-soft btn-sm !h-7 !px-2 text-xs" @click="freeze(s)"><UiIcon name="snowflake" :size="13" /> {{ s.status === 'frozen' ? 'Разморозить' : 'Заморозить' }}</button>
              </div>
            </li>
          </ul>
          <p v-else class="mt-3 text-sm text-muted">Абонементов пока нет.</p>
          <p v-if="subs.length > 5" class="mt-2 text-xs text-faint">и ещё {{ subs.length - 5 }} в архиве</p>
        </section>

        <!-- посещения -->
        <section>
          <h4 class="font-sans text-xs font-bold uppercase tracking-widest text-faint">Занятия</h4>
          <ul v-if="history.length" class="mt-3 divide-y divide-line rounded-2xl border border-line">
            <li v-for="e in history" :key="e.id" class="flex items-center gap-3 px-3.5 py-2.5 text-[13px]">
              <span class="h-6 w-1 shrink-0 rounded-full" :style="{ background: e.session.direction.color }" />
              <span class="tabular w-[104px] shrink-0 whitespace-nowrap text-muted">{{ fmtDateShort(e.date) }}, {{ e.session.time }}</span>
              <span class="min-w-0 flex-1 truncate font-semibold">{{ e.session.template.title }}</span>
              <span class="badge shrink-0" :class="e.status === 'attended' ? 'badge-ok' : e.status === 'missed' ? 'badge-bad' : 'badge-info'">{{ STATUS_LABEL[e.status] }}</span>
            </li>
          </ul>
          <p v-else class="mt-3 text-sm text-muted">Записей на занятия ещё не было.</p>
        </section>

        <section>
          <label class="font-sans text-xs font-bold uppercase tracking-widest text-faint" for="cl-note">Заметка</label>
          <textarea id="cl-note" v-model="note" class="input mt-3" rows="3" placeholder="Например: готовится к конгрессу, удобнее писать в Telegram" @blur="saveNote" />
          <p class="mt-1.5 text-xs text-faint">Источник: {{ SOURCES[current.source] }} · Telegram-бот {{ current.telegram ? 'подключён' : 'не подключён' }}</p>
        </section>
      </div>
    </UiModal>

    <!-- новый клиент -->
    <UiModal :open="creating" title="Новый клиент" size="sm" @close="creating = false">
      <form class="space-y-4" novalidate @submit.prevent="create">
        <div>
          <label class="label" for="nc-name">Имя и фамилия</label>
          <input id="nc-name" v-model="draft.name" class="input" placeholder="Например, Мария Орлова" />
          <p v-if="draftTouched && draft.name.trim().length < 2" class="mt-1.5 text-xs text-bad">Укажите имя</p>
        </div>
        <div>
          <label class="label" for="nc-phone">Телефон</label>
          <input id="nc-phone" :value="draft.phone" class="input tabular" inputmode="tel" placeholder="+7 (___) ___-__-__" @input="draft.phone = maskPhone(($event.target as HTMLInputElement).value)" />
          <p v-if="draftTouched && !phoneValid(draft.phone)" class="mt-1.5 text-xs text-bad">Введите номер полностью</p>
        </div>
        <div>
          <span class="label">Роль в паре</span>
          <div class="grid grid-cols-2 gap-2">
            <button v-for="(label, key) in ROLE" :key="key" type="button" class="h-11 rounded-xl border text-sm font-semibold transition-colors" :class="draft.role === key ? 'border-brand bg-brand/10' : 'border-line bg-surface-2 text-muted'" @click="draft.role = key">{{ label }}</button>
          </div>
        </div>
        <div>
          <label class="label" for="nc-source">Откуда узнал(а)</label>
          <select id="nc-source" v-model="draft.source" class="input"><option v-for="(label, key) in SOURCES" :key="key" :value="key">{{ label }}</option></select>
        </div>
      </form>
      <template #footer>
        <button class="btn btn-ghost" @click="creating = false">Отмена</button>
        <button class="btn btn-primary" @click="create">Добавить</button>
      </template>
    </UiModal>
  </div>
</template>
