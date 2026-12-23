<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import AppLogo from '@/components/AppLogo.vue';
import AppNotice from '@/components/AppNotice.vue';
import type { Shared } from '@/lib/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

withDefaults(defineProps<{ width?: 'narrow' | 'wide' }>(), { width: 'wide' });

const page = usePage<Shared>();
const user = computed(() => page.props.user);
const isAdminArea = computed(() => page.url.startsWith('/admin'));

const tabs = [
    { href: '/admin', label: 'Записи' },
    { href: '/admin/schedule', label: 'Расписание' },
    { href: '/admin/webhook', label: 'Интеграция' },
    { href: '/admin/settings', label: 'Настройки' },
];

const isCurrent = (href: string) => page.url.split('?')[0] === href;
</script>

<template>
    <div class="flex min-h-dvh flex-col">
        <header class="border-b border-line bg-white">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-x-8 px-4 sm:px-6">
                <Link href="/" class="py-4" aria-label="Окошко, на главную"><AppLogo /></Link>

                <nav v-if="isAdminArea" class="order-last -mx-4 flex w-[calc(100%+2rem)] justify-between overflow-x-auto px-2 sm:order-none sm:mx-0 sm:w-auto sm:px-0" aria-label="Разделы">
                    <Link
                        v-for="tab in tabs"
                        :key="tab.href"
                        :href="tab.href"
                        :aria-current="isCurrent(tab.href) ? 'page' : undefined"
                        class="-mb-px border-b-2 px-1.5 py-3 text-sm font-medium whitespace-nowrap transition sm:px-3 sm:py-5 sm:text-[15px]"
                        :class="isCurrent(tab.href) ? 'border-accent text-ink' : 'border-transparent text-muted hover:text-ink'"
                    >
                        {{ tab.label }}
                    </Link>
                </nav>

                <div class="-mr-2 ml-auto flex items-center gap-1 text-[15px]">
                    <template v-if="user">
                        <Link v-if="user.is_admin && !isAdminArea" href="/admin" class="rounded-control px-3 py-2 font-medium text-muted hover:text-ink">Мой календарь</Link>
                        <Link v-if="page.url !== '/my'" href="/my" :class="{ 'max-sm:hidden': user.is_admin && !isAdminArea }" class="rounded-control px-3 py-2 font-medium text-muted hover:text-ink">
                            {{ isAdminArea ? 'Куда я записан' : 'Мои записи' }}
                        </Link>
                        <Link href="/logout" method="post" as="button" class="rounded-control p-2 text-muted hover:text-ink" aria-label="Выйти" title="Выйти">
                            <AppIcon name="logout" />
                        </Link>
                    </template>
                    <Link v-else-if="user === null && page.url !== '/login'" href="/login" class="rounded-control px-3 py-2 font-medium hover:bg-ink/5">Войти</Link>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full flex-1 px-4 py-8 sm:px-6 sm:py-10" :class="width === 'narrow' ? 'max-w-md' : 'max-w-5xl'">
            <slot />
        </main>

        <footer class="mx-auto flex w-full max-w-5xl flex-wrap gap-x-6 px-4 pb-6 text-sm text-muted sm:px-6">
            <Link href="/help" class="py-1 hover:text-ink">Помощь</Link>
            <Link href="/privacy" class="py-1 hover:text-ink">Как мы обращаемся с данными</Link>
        </footer>

        <AppNotice />
    </div>
</template>
