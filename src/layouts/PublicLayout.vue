<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { STUDIO } from '@/api/catalog'
import BrandLogo from '@/components/BrandLogo.vue'
import UiAvatar from '@/components/UiAvatar.vue'
import UiIcon from '@/components/UiIcon.vue'
import type { IconName } from '@/components/UiIcon.vue'
import { useSession } from '@/stores/session'
import { useUi } from '@/stores/ui'

const ui = useUi()
const auth = useSession()
const route = useRoute()
const menu = ref(false)
watch(() => route.fullPath, () => (menu.value = false))

const NAV = [
  { to: { name: 'schedule' }, label: 'Расписание' },
  { to: { name: 'direction', params: { slug: 'zouk' } }, label: 'Направления', match: 'direction' },
  { to: { name: 'teachers' }, label: 'Преподаватели' },
  { to: { name: 'prices' }, label: 'Абонементы' },
  { to: { name: 'rent' }, label: 'Аренда залов' },
]
const TABS: { to: { name: string }; label: string; icon: IconName }[] = [
  { to: { name: 'home' }, label: 'Главная', icon: 'home' },
  { to: { name: 'schedule' }, label: 'Расписание', icon: 'calendar' },
  { to: { name: 'prices' }, label: 'Абонементы', icon: 'ticket' },
  { to: { name: 'rent' }, label: 'Залы', icon: 'door' },
  { to: { name: 'cabinet' }, label: 'Кабинет', icon: 'user' },
]
</script>

<template>
  <div class="flex min-h-dvh flex-col">
    <header class="glass sticky top-0 z-40 border-x-0 border-t-0">
      <div class="container-x flex h-16 items-center gap-4">
        <RouterLink :to="{ name: 'home' }" aria-label="На главную"><BrandLogo /></RouterLink>
        <nav class="ml-4 hidden items-center gap-1 lg:flex" aria-label="Основная навигация">
          <RouterLink v-for="n in NAV" :key="n.label" :to="n.to" class="rounded-xl px-3 py-2 text-sm font-semibold text-muted transition-colors hover:text-ink" :class="{ '!text-ink bg-surface-2': route.name === (n.match ?? n.to.name) }">{{ n.label }}</RouterLink>
        </nav>
        <div class="ml-auto flex items-center gap-2">
          <a :href="STUDIO.phoneHref" class="tabular mr-1 hidden text-sm font-semibold xl:block">{{ STUDIO.phone }}</a>
          <button class="btn btn-primary btn-sm sm:h-10 sm:px-4" @click="ui.openTrial()"><span class="hidden sm:inline">Пробный урок ·</span><span class="sm:hidden">Пробный ·</span> {{ STUDIO.trialPrice }} ₽</button>
          <RouterLink :to="{ name: 'cabinet' }" class="hidden items-center gap-2 rounded-xl border border-line py-1 pl-1 pr-3 text-sm font-semibold transition-colors hover:border-line-strong sm:inline-flex">
            <UiAvatar v-if="auth.me" :name="auth.me.name" :size="30" />
            <span v-else class="grid h-[30px] w-[30px] place-items-center rounded-full bg-surface-2"><UiIcon name="user" :size="16" /></span>
            {{ auth.me ? auth.me.name.split(' ')[0] : 'Войти' }}
          </RouterLink>
          <button class="btn btn-soft btn-icon lg:hidden" :aria-expanded="menu" aria-label="Меню" @click="menu = !menu"><UiIcon :name="menu ? 'x' : 'menu'" /></button>
        </div>
      </div>
      <Transition name="fade">
        <nav v-if="menu" class="container-x grid gap-1 border-t border-line pb-4 pt-2 lg:hidden" aria-label="Мобильное меню">
          <RouterLink v-for="n in NAV" :key="n.label" :to="n.to" class="flex items-center justify-between rounded-xl px-3 py-3 text-base font-semibold hover:bg-surface-2">{{ n.label }} <UiIcon name="chevron-right" class="text-faint" /></RouterLink>
          <a :href="STUDIO.phoneHref" class="mt-1 flex items-center gap-2 rounded-xl px-3 py-3 text-base font-semibold text-muted"><UiIcon name="phone" /> {{ STUDIO.phone }}</a>
        </nav>
      </Transition>
    </header>

    <main class="flex-1">
      <slot />
    </main>

    <footer class="mt-20 border-t border-line pb-24 lg:pb-0">
      <div class="container-x grid gap-10 py-12 md:grid-cols-[1.4fr_1fr_1fr_1fr]">
        <div>
          <BrandLogo />
          <p class="mt-4 max-w-xs text-sm text-muted">Парные социальные танцы в центре Петербурга. Приходите без партнёра и без опыта.</p>
          <p class="mt-4 max-w-xs rounded-xl border border-line bg-surface p-3 text-xs leading-relaxed text-faint">Это концепт-прототип единой платформы студии, а не официальный сайт. Формы никуда не отправляются, клиенты и платежи вымышлены.</p>
        </div>
        <div>
          <h4 class="font-sans text-xs font-bold uppercase tracking-widest text-faint">Студия</h4>
          <ul class="mt-4 space-y-2.5 text-sm">
            <li v-for="n in NAV" :key="n.label"><RouterLink :to="n.to" class="text-muted hover:text-ink">{{ n.label }}</RouterLink></li>
          </ul>
        </div>
        <div>
          <h4 class="font-sans text-xs font-bold uppercase tracking-widest text-faint">Услуги</h4>
          <ul class="mt-4 space-y-2.5 text-sm text-muted">
            <li><button class="hover:text-ink" @click="ui.openTrial({ interest: 'wedding' })">Свадебный танец</button></li>
            <li><button class="hover:text-ink" @click="ui.openTrial({ interest: 'individual' })">Индивидуальные занятия</button></li>
            <li><RouterLink :to="{ name: 'prices', hash: '#certificate' }" class="hover:text-ink">Подарочный сертификат</RouterLink></li>
            <li><RouterLink :to="{ name: 'rent' }" class="hover:text-ink">Аренда залов</RouterLink></li>
          </ul>
        </div>
        <div>
          <h4 class="font-sans text-xs font-bold uppercase tracking-widest text-faint">Контакты</h4>
          <ul class="mt-4 space-y-2.5 text-sm text-muted">
            <li class="flex gap-2"><UiIcon name="pin" class="mt-0.5" :size="16" /> {{ STUDIO.city }}, {{ STUDIO.address }}</li>
            <li class="flex gap-2"><UiIcon name="phone" class="mt-0.5" :size="16" /> <a :href="STUDIO.phoneHref" class="tabular hover:text-ink">{{ STUDIO.phone }}</a></li>
            <li class="flex gap-2"><UiIcon name="clock" class="mt-0.5" :size="16" /> {{ STUDIO.hours }}</li>
            <li class="flex gap-2"><UiIcon name="send" class="mt-0.5" :size="16" /> Telegram-бот студии</li>
          </ul>
        </div>
      </div>
    </footer>

    <!-- Нижняя панель вкладок на телефоне: продукт ощущается как приложение -->
    <nav class="glass fixed inset-x-0 bottom-0 z-40 grid grid-cols-5 border-x-0 border-b-0 pb-[env(safe-area-inset-bottom)] lg:hidden" aria-label="Быстрая навигация">
      <RouterLink v-for="t in TABS" :key="t.label" :to="t.to" class="flex flex-col items-center gap-1 py-2.5 text-[10.5px] font-semibold text-faint" :class="{ '!text-brand-ink': route.name === t.to.name }">
        <UiIcon :name="t.icon" :size="21" />{{ t.label }}
      </RouterLink>
    </nav>
  </div>
</template>
