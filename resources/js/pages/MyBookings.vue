<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import DeleteAccount from '@/components/DeleteAccount.vue';
import PageLinks from '@/components/PageLinks.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { capitalize, fullDay } from '@/lib/dates';
import type { MyBooking, Paginated } from '@/lib/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, useTemplateRef } from 'vue';

defineProps<{ upcoming: MyBooking[]; dropped: MyBooking[]; places: { slug: string; title: string }[]; history: Paginated<MyBooking> }>();

const dialog = useTemplateRef<InstanceType<typeof ConfirmDialog>>('dialog');
const target = ref<MyBooking | null>(null);
const cancelling = ref(false);

function ask(booking: MyBooking) {
    target.value = booking;
    dialog.value?.open();
}

const cancel = () =>
    target.value &&
    router.delete(`/my/bookings/${target.value.id}`, {
        preserveScroll: true,
        onStart: () => (cancelling.value = true),
        // Нет связи — окно остаётся открытым: запись ещё не отменена.
        onSuccess: () => dialog.value?.close(),
        onFinish: () => (cancelling.value = false),
    });

const status = (booking: MyBooking) => (booking.status === 'active' ? 'Состоялась' : booking.cancelled_by === 'admin' ? 'Отменил администратор' : 'Вы отменили');
</script>

<template>
    <Head title="Мои записи" />
    <SiteLayout>
        <div class="mx-auto max-w-2xl">
            <h1 class="text-3xl font-semibold">Мои записи</h1>

            <ul v-if="dropped.length" class="mt-6 space-y-3" data-testid="dropped">
                <li v-for="booking in dropped" :key="booking.id" class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-card bg-warn-soft p-5">
                    <div class="min-w-0 flex-1 basis-60">
                        <p class="font-medium text-warn">Администратор отменил вашу запись</p>
                        <p>{{ capitalize(fullDay(booking.date)) }}, {{ booking.time }}. {{ booking.title }}</p>
                    </div>
                    <AppButton size="sm" variant="secondary" :href="`/c/${booking.slug}`">Выбрать другое время</AppButton>
                </li>
            </ul>

            <ul v-if="upcoming.length" class="mt-6 space-y-3" data-testid="upcoming">
                <li v-for="booking in upcoming" :key="booking.id" class="card flex flex-wrap items-center gap-x-6 gap-y-3 p-5">
                    <div class="min-w-0 flex-1 basis-60">
                        <p class="text-lg font-semibold">{{ capitalize(fullDay(booking.date)) }}, {{ booking.time }}–{{ booking.end_time }}</p>
                        <p class="text-muted">
                            <Link :href="`/c/${booking.slug}`" class="hover:text-ink hover:underline">{{ booking.title }}</Link
                            >, {{ booking.format === 'group' ? 'группа' : 'индивидуально' }}
                        </p>
                        <p class="text-sm text-muted">Время: {{ booking.timezone_label }}</p>
                    </div>
                    <AppButton v-if="booking.cancellable" size="sm" variant="secondary" @click="ask(booking)">Отменить</AppButton>
                    <span v-else class="text-sm font-medium text-accent">Идёт сейчас</span>
                </li>
            </ul>
            <div v-else class="card mt-6 p-8 text-center">
                <h2 class="text-lg font-semibold">Предстоящих записей нет</h2>
                <p class="mt-1 text-muted">Чтобы записаться, откройте ссылку, которую вам прислали.</p>
            </div>

            <section v-if="places.length" class="mt-10">
                <h2 class="text-xl font-semibold">Записаться ещё</h2>
                <ul class="mt-3 flex flex-wrap gap-2" data-testid="places">
                    <li v-for="place in places" :key="place.slug"><AppButton size="sm" variant="secondary" :href="`/c/${place.slug}`">{{ place.title }}</AppButton></li>
                </ul>
            </section>

            <template v-if="history.data.length">
                <h2 class="mt-10 text-xl font-semibold">История</h2>
                <ul class="mt-3 divide-y divide-line" data-testid="history">
                    <li v-for="booking in history.data" :key="booking.id" class="flex flex-wrap justify-between gap-x-6 py-3">
                        <span>{{ capitalize(fullDay(booking.date)) }}, {{ booking.time }}. {{ booking.title }}</span>
                        <span class="text-muted">{{ status(booking) }}</span>
                    </li>
                </ul>
                <PageLinks :current="history.current_page" :last="history.last_page" />
            </template>

            <div class="mt-12 border-t border-line pt-4">
                <DeleteAccount>Мы сотрём ваши данные и историю записей{{ upcoming.length ? ', а предстоящие записи отменим' : '' }}. Восстановить аккаунт не получится.</DeleteAccount>
            </div>
        </div>

        <ConfirmDialog ref="dialog" title="Отменить запись?" confirm="Отменить запись" :loading="cancelling" @confirm="cancel">
            <p v-if="target">{{ capitalize(fullDay(target.date)) }}, {{ target.time }}. {{ target.title }}. Место сразу освободится.</p>
        </ConfirmDialog>
    </SiteLayout>
</template>
