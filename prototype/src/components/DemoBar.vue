<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router'
import { resetDb } from '@/api/db'
import type { Role } from '@/stores/session'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'
import UiIcon from './UiIcon.vue'

// Полоса демо-режима: переключение между тремя поверхностями продукта без логина.
const auth = useSession()
const ui = useUi()
const router = useRouter()
const route = useRoute()

const ROLES: { id: Role; label: string; short: string; to: string }[] = [
  { id: 'guest', label: 'Сайт · гость', short: 'Гость', to: 'home' },
  { id: 'client', label: 'Кабинет ученика', short: 'Ученик', to: 'cabinet' },
  { id: 'admin', label: 'CRM · администратор', short: 'Админ', to: 'admin' },
]
function switchTo(r: (typeof ROLES)[number]) {
  auth.loginAs(r.id)
  const area = route.meta.area
  if (r.id === 'guest' ? area !== 'public' : true) router.push({ name: r.to })
}
function reset() {
  resetDb()
  ui.toast('Демо-данные сброшены', 'Все изменения отменены, данные сгенерированы заново', 'info')
}
</script>

<template>
  <div class="relative z-50 border-b border-line bg-surface-2/80 text-[12.5px] backdrop-blur">
    <div class="mx-auto flex h-10 max-w-[1440px] items-center gap-2 px-3 sm:px-5">
      <span class="hidden items-center gap-1.5 font-bold uppercase tracking-widest text-faint sm:inline-flex"><i class="dot dot-live text-ok" style="width: 6px; height: 6px" /> Демо</span>
      <div class="flex min-w-0 flex-1 items-center gap-1 sm:flex-none sm:pl-2" role="tablist" aria-label="Роль в демо">
        <button
          v-for="r in ROLES"
          :key="r.id"
          role="tab"
          :aria-selected="auth.role === r.id"
          class="h-7 rounded-lg px-2.5 font-semibold transition-colors"
          :class="auth.role === r.id ? 'bg-ink text-bg' : 'text-muted hover:text-ink'"
          @click="switchTo(r)"
        >
          <span class="sm:hidden">{{ r.short }}</span><span class="hidden sm:inline">{{ r.label }}</span>
        </button>
      </div>
      <div class="ml-auto flex items-center gap-0.5">
        <button class="inline-flex h-7 items-center gap-1.5 rounded-lg px-2 font-semibold text-muted hover:text-ink" title="Сбросить демо-данные" @click="reset"><UiIcon name="refresh" :size="14" /><span class="hidden md:inline">Сбросить данные</span></button>
        <button class="inline-flex h-7 w-8 items-center justify-center rounded-lg text-muted hover:text-ink" :title="ui.theme === 'dark' ? 'Светлая тема' : 'Тёмная тема'" :aria-label="ui.theme === 'dark' ? 'Включить светлую тему' : 'Включить тёмную тему'" @click="ui.toggleTheme"><UiIcon :name="ui.theme === 'dark' ? 'sun' : 'moon'" :size="15" /></button>
      </div>
    </div>
  </div>
</template>
