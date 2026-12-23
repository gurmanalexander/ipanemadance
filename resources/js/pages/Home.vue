<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import type { Shared } from '@/lib/types';
import { Head, usePage } from '@inertiajs/vue3';

const page = usePage<Shared>();

const steps = [
    { title: 'Настройте часы', text: 'Отметьте рабочие дни и время. Для каждого интервала выберите: один клиент или группа.' },
    { title: 'Отправьте ссылку', text: 'Она появится сразу после настройки. Поставьте её в профиль или пришлите в чат.' },
    { title: 'Принимайте клиентов', text: 'Они сами выбирают свободное время. Лишних записей не будет: места считает сервис.' },
];

const preview = [
    { time: '10:00', note: 'Занято', state: 'busy' },
    { time: '11:00', note: 'Свободно', state: 'free' },
    { time: '12:00', note: 'Ваш выбор', state: 'picked' },
    { time: '13:00', note: 'Занято', state: 'busy' },
    { time: '18:00', note: '3 места', state: 'free' },
    { time: '19:00', note: '8 мест', state: 'free' },
];
</script>

<template>
    <Head />
    <SiteLayout>
        <section class="grid items-center gap-10 py-4 sm:py-10 md:grid-cols-[1.1fr_1fr] md:gap-16">
            <div>
                <h1 class="text-4xl leading-[1.1] font-semibold sm:text-5xl">Клиенты записываются сами</h1>
                <p class="mt-5 max-w-md text-lg text-muted">Настройте расписание, отправьте ссылку — и больше не согласовывайте время в переписке.</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <AppButton v-if="page.props.user?.is_admin" href="/admin">Открыть мой календарь</AppButton>
                    <AppButton v-else href="/register">Создать календарь</AppButton>
                    <AppButton v-if="!page.props.user" href="/login" variant="secondary">Войти</AppButton>
                </div>
            </div>

            <div class="card p-5 sm:p-6" aria-hidden="true">
                <p class="font-semibold">Вторник, 12 марта</p>
                <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <div
                        v-for="slot in preview"
                        :key="slot.time"
                        class="rounded-control border px-3 py-2.5"
                        :class="{
                            'border-line text-muted line-through decoration-field/60': slot.state === 'busy',
                            'border-accent/40 bg-accent-soft': slot.state === 'free',
                            'border-accent bg-accent text-white': slot.state === 'picked',
                        }"
                    >
                        <span class="block text-lg font-semibold">{{ slot.time }}</span>
                        <span class="block text-[13px]" :class="slot.state === 'picked' ? 'text-white' : 'text-muted'">{{ slot.note }}</span>
                    </div>
                </div>
            </div>
        </section>

        <ol class="mt-10 grid gap-8 border-t border-line pt-10 sm:grid-cols-3">
            <li v-for="(step, index) in steps" :key="step.title">
                <span class="text-sm font-semibold text-accent">{{ index + 1 }}</span>
                <h2 class="mt-1 text-lg font-semibold">{{ step.title }}</h2>
                <p class="mt-1.5 text-muted">{{ step.text }}</p>
            </li>
        </ol>
    </SiteLayout>
</template>
