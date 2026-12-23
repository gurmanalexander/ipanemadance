<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { latency } from '@/api/db'
import { STUDIO } from '@/api/catalog'
import type { LeadInterest } from '@/domain/types'
import { maskPhone, phoneValid } from '@/lib/format'
import { INTERESTS, useCrm } from '@/stores/crm'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'
import UiIcon from './UiIcon.vue'
import UiModal from './UiModal.vue'

// Заявка на пробный урок / консультацию. Создаёт лид в CRM → событие lead.created → вебхук в amoCRM.
const ui = useUi()
const crm = useCrm()
const auth = useSession()
const router = useRouter()

const form = reactive({ name: '', phone: '+7', interest: 'unknown' as LeadInterest, comment: '', agree: true })
const state = ref<'form' | 'sending' | 'done'>('form')
const touched = ref(false)
const preset = computed(() => ui.trial.preset)

watch(
  () => ui.trial.open,
  (open) => {
    if (!open) return
    state.value = 'form'
    touched.value = false
    form.interest = preset.value.interest ?? 'unknown'
    form.comment = preset.value.note ?? ''
  },
)

const errors = computed(() => ({
  name: form.name.trim().length < 2 ? 'Как к вам обращаться?' : '',
  phone: phoneValid(form.phone) ? '' : 'Введите номер полностью',
  agree: form.agree ? '' : 'Нужно согласие на обработку данных',
}))
const valid = computed(() => !errors.value.name && !errors.value.phone && !errors.value.agree)
const isService = computed(() => ['rent', 'wedding', 'certificate', 'individual'].includes(form.interest))

async function submit() {
  touched.value = true
  if (!valid.value) return
  state.value = 'sending'
  await latency(600, 1100)
  const p = preset.value
  crm.createLead({
    name: form.name,
    phone: form.phone,
    interest: form.interest,
    source: 'site',
    comment: [p.title, form.comment].filter(Boolean).join(' · ') || undefined,
    trial: p.templateId && p.date ? { templateId: p.templateId, date: p.date } : undefined,
  })
  state.value = 'done'
}
function close() {
  ui.trial.open = false
}
function openCrm() {
  close()
  auth.loginAs('admin')
  router.push({ name: 'admin-leads' })
}
</script>

<template>
  <UiModal :open="ui.trial.open" size="sm" @close="close">
    <template #header>
      <template v-if="state !== 'done'">
        <p class="eyebrow">{{ isService ? 'Заявка' : `Пробный урок · ${STUDIO.trialPrice} ₽` }}</p>
        <h3 class="mt-2 text-xl font-bold">{{ isService ? 'Оставьте контакты — всё расскажем' : 'Запишитесь на первое занятие' }}</h3>
      </template>
    </template>

    <form v-if="state !== 'done'" class="space-y-4" novalidate @submit.prevent="submit">
      <div v-if="preset.title" class="flex items-center gap-2.5 rounded-2xl border border-line bg-surface-2 p-3 text-sm">
        <UiIcon name="calendar" class="text-brand-ink" />
        <span class="font-semibold">{{ preset.title }}</span>
      </div>
      <div>
        <label class="label" for="trial-name">Имя</label>
        <input id="trial-name" v-model="form.name" class="input" autocomplete="given-name" placeholder="Например, Анна" />
        <p v-if="touched && errors.name" class="mt-1.5 text-xs text-bad">{{ errors.name }}</p>
      </div>
      <div>
        <label class="label" for="trial-phone">Телефон</label>
        <input id="trial-phone" :value="form.phone" class="input tabular" inputmode="tel" autocomplete="tel" placeholder="+7 (___) ___-__-__" @input="form.phone = maskPhone(($event.target as HTMLInputElement).value)" />
        <p v-if="touched && errors.phone" class="mt-1.5 text-xs text-bad">{{ errors.phone }}</p>
      </div>
      <div>
        <label class="label" for="trial-interest">Что интересно</label>
        <select id="trial-interest" v-model="form.interest" class="input">
          <option v-for="(label, key) in INTERESTS" :key="key" :value="key">{{ label }}</option>
        </select>
      </div>
      <label class="flex cursor-pointer items-start gap-2.5 text-[13px] text-muted">
        <input v-model="form.agree" type="checkbox" class="mt-0.5 h-4 w-4 accent-[var(--brand)]" />
        <span>Согласен(на) на обработку персональных данных</span>
      </label>
      <p v-if="touched && errors.agree" class="-mt-2 text-xs text-bad">{{ errors.agree }}</p>
      <button class="btn btn-primary btn-lg w-full" :disabled="state === 'sending'">
        <span v-if="state === 'sending'" class="spinner" />
        {{ state === 'sending' ? 'Отправляем…' : isService ? 'Отправить заявку' : 'Записаться' }}
      </button>
      <p class="text-center text-xs text-faint">Партнёр не нужен — на занятиях принято меняться парами</p>
    </form>

    <div v-else class="pb-1 text-center">
      <div class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-ok/15 text-ok"><UiIcon name="check" :size="30" :stroke="2.6" /></div>
      <h3 class="mt-4 text-xl font-bold">Заявка принята</h3>
      <p class="mt-2 text-sm text-muted">Администратор свяжется с вами в течение 15 минут в рабочее время ({{ STUDIO.hours }}).</p>
      <div class="mt-5 rounded-2xl border border-line bg-surface-2 p-4 text-left">
        <p class="text-[11px] font-bold uppercase tracking-widest text-faint">Что произошло в системе</p>
        <ul class="mt-2.5 space-y-2 text-[13px]">
          <li class="flex gap-2"><UiIcon name="check" class="mt-0.5 text-ok" :size="15" /> Лид создан в CRM и попал на доску заявок</li>
          <li class="flex gap-2"><UiIcon name="check" class="mt-0.5 text-ok" :size="15" /> Событие <code class="font-mono text-xs text-brand-ink">lead.created</code> ушло вебхуком в amoCRM</li>
          <li class="flex gap-2"><UiIcon name="check" class="mt-0.5 text-ok" :size="15" /> Доставка записана в журнал с ключом идемпотентности</li>
        </ul>
      </div>
      <div class="mt-5 grid grid-cols-2 gap-2">
        <button class="btn btn-soft" @click="close">Готово</button>
        <button class="btn btn-solid" @click="openCrm">Открыть CRM <UiIcon name="arrow-right" :size="16" /></button>
      </div>
    </div>
  </UiModal>
</template>
