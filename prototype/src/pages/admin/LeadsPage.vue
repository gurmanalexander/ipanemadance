<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { db } from '@/api/db'
import PageHead from '@/components/PageHead.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import UiModal from '@/components/UiModal.vue'
import type { ClientSource, ID, Lead, LeadInterest, LeadStage } from '@/domain/types'
import { fmtAgo, fmtDateTime_, fmtDayHuman } from '@/lib/dates'
import { maskPhone, money, moneyShort, phoneValid } from '@/lib/format'
import { INTERESTS, LEAD_STAGES, SOURCES, useCrm } from '@/stores/crm'
import { useSchedule } from '@/stores/schedule'
import { useUi } from '@/stores/ui'

const crm = useCrm()
const schedule = useSchedule()
const ui = useUi()

// ── фильтры ──
const query = ref('')
const source = ref<ClientSource | 'all'>('all')
const filtered = computed(() => {
  const q = query.value.trim().toLowerCase()
  const digits = q.replace(/\D/g, '')
  return db.leads.filter((l) => {
    if (source.value !== 'all' && l.source !== source.value) return false
    if (!q) return true
    return l.name.toLowerCase().includes(q) || (digits.length > 2 && l.phone.replace(/\D/g, '').includes(digits)) || (l.comment ?? '').toLowerCase().includes(q)
  })
})
const columns = computed(() =>
  LEAD_STAGES.map((stage) => {
    const leads = filtered.value.filter((l) => l.stage === stage.id).sort((a, b) => b.updatedAt.localeCompare(a.updatedAt))
    return { stage, leads, sum: leads.reduce((s, l) => s + l.value, 0) }
  }),
)
const usedSources = computed(() => (Object.keys(SOURCES) as ClientSource[]).filter((s) => db.leads.some((l) => l.source === s)))

// ── перетаскивание (HTML5 DnD) ──
const dragId = ref<ID | null>(null)
const overStage = ref<LeadStage | null>(null)
function onDragStart(e: DragEvent, lead: Lead) {
  dragId.value = lead.id
  e.dataTransfer?.setData('text/plain', lead.id)
  if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move'
}
function onDrop(stage: LeadStage) {
  const id = dragId.value
  dragId.value = null
  overStage.value = null
  if (id) move(id, stage)
}
function move(id: ID, stage: LeadStage) {
  const lead = db.leads.find((l) => l.id === id)
  if (!lead || lead.stage === stage) return
  crm.moveLead(id, stage)
  ui.toast(`${lead.name} → ${crm.stageLabel(stage)}`, stage === 'won' ? 'Лид переведён в клиенты, вебхук ушёл в amoCRM' : 'Смена этапа отправлена вебхуком в amoCRM', stage === 'lost' ? 'info' : 'ok')
}
function nextStage(lead: Lead): LeadStage | null {
  const order = LEAD_STAGES.map((s) => s.id)
  const i = order.indexOf(lead.stage)
  return lead.stage === 'won' || lead.stage === 'lost' ? null : order[i + 1]
}

// ── панель лида ──
const openId = ref<ID | null>(null)
const current = computed(() => db.leads.find((l) => l.id === openId.value) ?? null)
const comment = ref('')
watch(current, (l) => (comment.value = l?.comment ?? ''), { immediate: true })
const linkedClient = computed(() => (current.value?.clientId ? crm.clientById.get(current.value.clientId) : null))
const trialInfo = computed(() => {
  const t = current.value?.trial
  if (!t) return null
  const tpl = schedule.templateById.get(t.templateId)
  return tpl ? `${tpl.title} · ${fmtDayHuman(t.date).toLowerCase()}, ${tpl.start}` : null
})
function saveComment() {
  if (!current.value || comment.value === (current.value.comment ?? '')) return
  crm.updateLead(current.value.id, { comment: comment.value.trim() || undefined })
  ui.toast('Комментарий сохранён')
}
function convert() {
  if (!current.value) return
  const c = crm.convertLead(current.value.id)
  if (c) ui.toast('Добавлен в клиенты', `${c.name} появился в базе клиентов`)
}
/** Есть ли незавершённая доставка этого лида в amoCRM */
function syncing(lead: Lead): boolean {
  return db.deliveries.some((d) => d.integrationId === 'amocrm' && d.payload.lead_id === lead.id && (d.status === 'pending' || d.status === 'retrying'))
}
const NEXT_SHORT: Partial<Record<LeadStage, string>> = { contacted: 'Связались', trial_booked: 'На пробный', trial_done: 'Пришёл', won: 'Купил' }
const stageOf = (id: LeadStage) => LEAD_STAGES.find((s) => s.id === id)!

// ── новая заявка ──
const creating = ref(false)
const draft = reactive({ name: '', phone: '+7', interest: 'zouk' as LeadInterest, source: 'call' as ClientSource, comment: '' })
const draftTouched = ref(false)
const draftValid = computed(() => draft.name.trim().length >= 2 && phoneValid(draft.phone))
function openCreate() {
  Object.assign(draft, { name: '', phone: '+7', interest: 'zouk', source: 'call', comment: '' })
  draftTouched.value = false
  creating.value = true
}
function create() {
  draftTouched.value = true
  if (!draftValid.value) return
  const lead = crm.createLead({ name: draft.name, phone: draft.phone, interest: draft.interest, source: draft.source, comment: draft.comment.trim() || undefined })
  creating.value = false
  ui.toast('Заявка создана', `${lead.name} · ${INTERESTS[lead.interest]}`)
}
</script>

<template>
  <div>
    <PageHead title="Заявки" subtitle="Все обращения с сайта, из Telegram-бота, ВКонтакте и звонков — на одной доске. Перетащите карточку, чтобы сменить этап.">
      <button class="btn btn-primary btn-sm" @click="openCreate"><UiIcon name="plus" :size="15" /> Новая заявка</button>
    </PageHead>

    <!-- мини-метрики -->
    <div class="grid grid-cols-3 gap-3">
      <div class="card p-3.5 sm:p-4"><div class="text-xs text-muted">В работе</div><div class="tabular mt-1.5 whitespace-nowrap font-display text-[17px] font-bold sm:text-2xl">{{ crm.funnel.inWork }}</div></div>
      <div class="card p-3.5 sm:p-4"><div class="text-xs text-muted">Конверсия</div><div class="tabular mt-1.5 whitespace-nowrap font-display text-[17px] font-bold sm:text-2xl">{{ crm.funnel.conversion }}%</div></div>
      <div class="card p-3.5 sm:p-4"><div class="text-xs text-muted">Потенциал</div><div class="tabular mt-1.5 whitespace-nowrap font-display text-[17px] font-bold sm:text-2xl">{{ moneyShort(crm.funnel.pipeline) }}</div></div>
    </div>

    <!-- фильтры -->
    <div class="mt-4 flex flex-wrap items-center gap-2">
      <div class="relative w-full sm:w-[260px]">
        <UiIcon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-faint" :size="16" />
        <input v-model="query" class="input input-sm !h-[34px] !pl-9" type="search" placeholder="Имя, телефон или комментарий" aria-label="Поиск по заявкам" />
      </div>
      <div class="scroll-x -mx-4 flex gap-1.5 px-4 sm:mx-0 sm:px-0">
        <button class="chip shrink-0" :class="{ 'chip-active': source === 'all' }" @click="source = 'all'">Все источники</button>
        <button v-for="s in usedSources" :key="s" class="chip shrink-0" :class="{ 'chip-active': source === s }" @click="source = s">{{ SOURCES[s] }}</button>
      </div>
    </div>

    <!-- канбан -->
    <div class="scroll-x -mx-4 mt-4 flex snap-x snap-mandatory gap-3 px-4 pb-2 sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8 lg:snap-none">
      <section
        v-for="col in columns"
        :key="col.stage.id"
        class="flex w-[280px] shrink-0 snap-start flex-col rounded-2xl border bg-surface/60 transition-colors 2xl:w-auto 2xl:min-w-[200px] 2xl:flex-1"
        :class="overStage === col.stage.id && dragId ? 'border-brand bg-brand/5' : 'border-line'"
        :aria-label="col.stage.label"
        @dragover.prevent="overStage = col.stage.id"
        @dragleave="overStage === col.stage.id && (overStage = null)"
        @drop.prevent="onDrop(col.stage.id)"
      >
        <header class="px-3.5 pb-2 pt-3.5">
          <div class="flex items-center gap-2">
            <i class="dot" :style="{ color: col.stage.color }" />
            <h2 class="min-w-0 flex-1 truncate font-sans text-[13.5px] font-bold tracking-normal">{{ col.stage.label }}</h2>
            <span class="tabular rounded-md bg-surface-2 px-1.5 py-0.5 text-[11.5px] font-bold text-muted">{{ col.leads.length }}</span>
          </div>
          <div class="mt-1 flex items-baseline justify-between gap-2 text-[11.5px] text-faint">
            <span class="truncate">{{ col.stage.hint }}</span>
            <span class="tabular shrink-0">{{ moneyShort(col.sum) }}</span>
          </div>
        </header>
        <div class="flex min-h-[120px] flex-1 flex-col gap-2 p-2 pt-1">
          <article
            v-for="lead in col.leads"
            :key="lead.id"
            draggable="true"
            tabindex="0"
            role="button"
            class="cursor-grab rounded-xl border border-line bg-surface p-3 text-left shadow-sm transition-[border-color,opacity,transform] hover:border-line-strong active:cursor-grabbing"
            :class="dragId === lead.id ? 'opacity-40' : ''"
            :aria-label="`${lead.name}, ${INTERESTS[lead.interest]}`"
            @dragstart="onDragStart($event, lead)"
            @dragend="((dragId = null), (overStage = null))"
            @click="openId = lead.id"
            @keydown.enter="openId = lead.id"
          >
            <div class="flex items-start justify-between gap-2">
              <b class="min-w-0 truncate text-[13.5px]">{{ lead.name }}</b>
              <span class="tabular shrink-0 text-xs font-semibold text-muted">{{ money(lead.value) }}</span>
            </div>
            <div class="mt-1 text-[12.5px] text-muted">{{ INTERESTS[lead.interest] }}</div>
            <p v-if="lead.comment" class="mt-2 line-clamp-2 text-xs leading-snug text-faint">{{ lead.comment }}</p>
            <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
              <span class="badge">{{ SOURCES[lead.source] }}</span>
              <span v-if="lead.amoId" class="badge badge-info" title="Сделка синхронизирована с amoCRM">amo #{{ lead.amoId }}</span>
              <span v-else-if="syncing(lead)" class="badge badge-warn" title="Вебхук в amoCRM ещё доставляется"><span class="spinner" style="width: 10px; height: 10px; border-width: 1.5px" /> синхр.</span>
            </div>
            <div class="mt-2.5 flex items-center justify-between gap-2 border-t border-line pt-2">
              <span class="truncate whitespace-nowrap text-[11.5px] text-faint">{{ fmtAgo(lead.updatedAt) }}</span>
              <button v-if="nextStage(lead)" class="inline-flex h-6 shrink-0 items-center gap-1 whitespace-nowrap rounded-md px-1.5 text-[11.5px] font-semibold text-brand-ink hover:bg-brand/10" :title="`Перевести: ${crm.stageLabel(nextStage(lead)!)}`" @click.stop="move(lead.id, nextStage(lead)!)">
                {{ NEXT_SHORT[nextStage(lead)!] }} <UiIcon name="arrow-right" :size="12" />
              </button>
            </div>
          </article>
          <div v-if="!col.leads.length" class="grid flex-1 place-items-center rounded-xl border border-dashed border-line p-4 text-center text-xs text-faint">{{ dragId ? 'Отпустите карточку здесь' : 'Пусто' }}</div>
        </div>
      </section>
    </div>

    <p class="mt-4 flex items-start gap-2 text-[13px] text-muted">
      <UiIcon name="swap" :size="16" class="mt-0.5 shrink-0 text-sky" />
      <span>Смена этапа уходит вебхуком в amoCRM, а изменения из amoCRM приходят обратно — без эхо-петель. <RouterLink :to="{ name: 'admin-integrations' }" class="font-semibold text-brand-ink">Журнал доставок</RouterLink></span>
    </p>

    <!-- панель лида -->
    <UiModal :open="!!current" side="right" size="sm" @close="openId = null">
      <template #header>
        <div v-if="current" class="flex items-center gap-3">
          <UiAvatar :name="current.name" :size="44" />
          <div class="min-w-0">
            <h3 class="truncate font-sans text-lg font-bold tracking-normal">{{ current.name }}</h3>
            <p class="mt-0.5 text-[13px] text-muted">{{ INTERESTS[current.interest] }} · {{ money(current.value) }}</p>
          </div>
        </div>
      </template>
      <div v-if="current" class="space-y-5">
        <div>
          <label class="label" for="lead-stage">Этап</label>
          <div class="flex items-center gap-2">
            <i class="dot" :style="{ color: stageOf(current.stage).color }" />
            <select id="lead-stage" class="input" :value="current.stage" @change="move(current.id, ($event.target as HTMLSelectElement).value as LeadStage)">
              <option v-for="s in LEAD_STAGES" :key="s.id" :value="s.id">{{ s.label }}</option>
            </select>
          </div>
          <p class="mt-1.5 text-xs text-faint">{{ stageOf(current.stage).hint }}</p>
        </div>

        <div class="grid grid-cols-2 gap-2">
          <a :href="`tel:${current.phone.replace(/[^+\d]/g, '')}`" class="btn btn-soft"><UiIcon name="phone" :size="16" /> Позвонить</a>
          <button class="btn btn-solid" :disabled="!!current.clientId" @click="convert"><UiIcon name="user" :size="16" /> {{ current.clientId ? 'Уже клиент' : 'В клиенты' }}</button>
        </div>

        <dl class="divide-y divide-line rounded-2xl border border-line text-[13.5px]">
          <div class="flex justify-between gap-3 px-3.5 py-2.5"><dt class="text-muted">Телефон</dt><dd class="tabular font-semibold">{{ current.phone }}</dd></div>
          <div class="flex justify-between gap-3 px-3.5 py-2.5"><dt class="text-muted">Источник</dt><dd class="font-semibold">{{ SOURCES[current.source] }}</dd></div>
          <div class="flex justify-between gap-3 px-3.5 py-2.5"><dt class="text-muted">Создана</dt><dd class="font-semibold">{{ fmtDateTime_(current.createdAt) }}</dd></div>
          <div class="flex justify-between gap-3 px-3.5 py-2.5"><dt class="text-muted">Обновлена</dt><dd class="font-semibold">{{ fmtAgo(current.updatedAt) }}</dd></div>
          <div v-if="trialInfo" class="flex justify-between gap-3 px-3.5 py-2.5"><dt class="shrink-0 text-muted">Пробный</dt><dd class="text-right font-semibold">{{ trialInfo }}</dd></div>
          <div class="flex justify-between gap-3 px-3.5 py-2.5">
            <dt class="text-muted">amoCRM</dt>
            <dd v-if="current.amoId" class="tabular font-semibold">сделка #{{ current.amoId }}</dd>
            <dd v-else-if="syncing(current)" class="inline-flex items-center gap-1.5 font-semibold text-warn"><span class="spinner" style="width: 12px; height: 12px" /> синхронизируется</dd>
            <dd v-else class="font-semibold text-faint">не передана</dd>
          </div>
          <div v-if="linkedClient" class="flex items-center justify-between gap-3 px-3.5 py-2.5">
            <dt class="text-muted">Клиент</dt>
            <dd><RouterLink :to="{ name: 'admin-clients', query: { id: linkedClient.id } }" class="inline-flex items-center gap-1.5 font-semibold text-brand-ink">{{ linkedClient.name }} <UiIcon name="arrow-up-right" :size="14" /></RouterLink></dd>
          </div>
        </dl>

        <div>
          <label class="label" for="lead-comment">Комментарий</label>
          <textarea id="lead-comment" v-model="comment" class="input" rows="3" placeholder="Что важно помнить об этом обращении" @blur="saveComment" />
          <p class="mt-1.5 text-xs text-faint">Сохраняется автоматически, когда вы выходите из поля</p>
        </div>
      </div>
    </UiModal>

    <!-- новая заявка -->
    <UiModal :open="creating" title="Новая заявка" subtitle="Например, после звонка или сообщения в соцсетях" size="sm" @close="creating = false">
      <form class="space-y-4" novalidate @submit.prevent="create">
        <div>
          <label class="label" for="nl-name">Имя</label>
          <input id="nl-name" v-model="draft.name" class="input" placeholder="Как зовут клиента" />
          <p v-if="draftTouched && draft.name.trim().length < 2" class="mt-1.5 text-xs text-bad">Укажите имя</p>
        </div>
        <div>
          <label class="label" for="nl-phone">Телефон</label>
          <input id="nl-phone" :value="draft.phone" class="input tabular" inputmode="tel" placeholder="+7 (___) ___-__-__" @input="draft.phone = maskPhone(($event.target as HTMLInputElement).value)" />
          <p v-if="draftTouched && !phoneValid(draft.phone)" class="mt-1.5 text-xs text-bad">Введите номер полностью</p>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="label" for="nl-interest">Интерес</label>
            <select id="nl-interest" v-model="draft.interest" class="input"><option v-for="(label, key) in INTERESTS" :key="key" :value="key">{{ label }}</option></select>
          </div>
          <div>
            <label class="label" for="nl-source">Источник</label>
            <select id="nl-source" v-model="draft.source" class="input"><option v-for="(label, key) in SOURCES" :key="key" :value="key">{{ label }}</option></select>
          </div>
        </div>
        <div>
          <label class="label" for="nl-comment">Комментарий</label>
          <textarea id="nl-comment" v-model="draft.comment" class="input" rows="2" placeholder="Необязательно" />
        </div>
      </form>
      <template #footer>
        <button class="btn btn-ghost" @click="creating = false">Отмена</button>
        <button class="btn btn-primary" @click="create">Создать заявку</button>
      </template>
    </UiModal>
  </div>
</template>
