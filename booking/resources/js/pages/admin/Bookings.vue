<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import CopyLink from '@/components/CopyLink.vue';
import PageLinks from '@/components/PageLinks.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { capitalize, dayMonth, fullDay } from '@/lib/dates';
import type { BookingFormat } from '@/lib/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, useTemplateRef } from 'vue';

interface Booking {
    id: string;
    name: string;
    phone: string;
    phone_label: string;
    cancelled_by: 'client' | 'admin' | null;
    cancellable: boolean;
}

interface SlotGroup {
    date: string;
    time: string;
    end_time: string;
    format: BookingFormat;
    taken: number;
    capacity: number | null;
    outside_schedule: boolean;
    bookings: Booking[];
}

const props = defineProps<{
    tab: 'upcoming' | 'past' | 'cancelled';
    link: string;
    notifies_clients: boolean;
    timezone_label: string;
    slots: SlotGroup[];
    pages: { current: number; last: number };
}>();

const tabs = [
    { id: 'upcoming', label: 'Предстоящие' },
    { id: 'past', label: 'Прошедшие' },
    { id: 'cancelled', label: 'Отменённые' },
] as const;

const empty = { upcoming: 'Предстоящих записей нет', past: 'Прошедших записей нет', cancelled: 'Отменённых записей нет' };

const days = computed(() => {
    const result = new Map<string, SlotGroup[]>();
    props.slots.forEach((slot) => result.set(slot.date, [...(result.get(slot.date) ?? []), slot]));

    return [...result];
});

const dialog = useTemplateRef<InstanceType<typeof ConfirmDialog>>('dialog');
const target = ref<{ booking: Booking; slot: SlotGroup } | null>(null);
const cancelling = ref(false);

function ask(booking: Booking, slot: SlotGroup) {
    target.value = { booking, slot };
    dialog.value?.open();
}

const cancel = () =>
    target.value &&
    router.delete(`/admin/bookings/${target.value.booking.id}`, {
        preserveScroll: true,
        onStart: () => (cancelling.value = true),
        // Нет связи — окно остаётся открытым: запись ещё не отменена.
        onSuccess: () => dialog.value?.close(),
        onFinish: () => (cancelling.value = false),
    });
</script>

<template>
    <Head title="Записи" />
    <SiteLayout>
        <h1 class="text-3xl font-semibold">Записи</h1>

        <section class="card mt-6 p-4 sm:px-5" aria-label="Ссылка для клиентов">
            <h2 class="mb-1 text-sm font-medium text-muted">Ссылка для клиентов</h2>
            <CopyLink :link="link" />
        </section>

        <nav class="mt-8 flex overflow-x-auto sm:gap-1" aria-label="Фильтр записей">
            <Link
                v-for="item in tabs"
                :key="item.id"
                :href="item.id === 'upcoming' ? '/admin' : `/admin?tab=${item.id}`"
                class="rounded-control px-2.5 py-2 text-sm font-medium sm:px-3 sm:text-[15px]"
                :class="tab === item.id ? 'bg-ink text-white' : 'text-muted hover:bg-ink/5 hover:text-ink'"
                :aria-current="tab === item.id ? 'page' : undefined"
            >
                {{ item.label }}
            </Link>
        </nav>

        <div v-if="!slots.length" class="card mt-4 p-8 text-center">
            <h2 class="text-lg font-semibold">{{ empty[tab] }}</h2>
            <p v-if="tab === 'upcoming'" class="mt-1 text-muted">Отправьте клиентам ссылку — записи появятся здесь.</p>
        </div>

        <section v-for="[date, daySlots] in days" :key="date" class="mt-6">
            <h2 class="text-lg font-semibold">{{ capitalize(fullDay(date)) }}</h2>
            <ul class="card mt-2 divide-y divide-line">
                <li v-for="slot in daySlots" :key="slot.time + slot.format" class="grid gap-x-6 gap-y-2 p-4 sm:grid-cols-[180px_1fr] sm:px-5">
                    <div class="sm:pt-1">
                        <p class="font-semibold">{{ slot.time }}–{{ slot.end_time }}</p>
                        <p class="text-sm text-muted">
                            {{ slot.format === 'group' ? 'Группа' : 'Индивидуально' }}<template v-if="slot.format === 'group' && tab !== 'cancelled'">, {{ slot.taken }}<template v-if="slot.capacity"> из {{ slot.capacity }}</template></template>
                        </p>
                        <p v-if="tab === 'upcoming' && slot.capacity !== null && slot.taken > slot.capacity" class="mt-1 text-sm text-warn">Записано больше, чем мест</p>
                        <p v-if="slot.outside_schedule && tab === 'upcoming'" class="mt-1 text-sm text-warn">Вне текущего расписания</p>
                    </div>
                    <ul class="space-y-1">
                        <li v-for="booking in slot.bookings" :key="booking.id" class="flex items-center gap-x-4">
                            <div class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-4 max-sm:py-1">
                                <span class="min-w-0 font-medium sm:w-56">{{ booking.name }}</span>
                                <a :href="`tel:${booking.phone}`" class="whitespace-nowrap text-muted hover:text-ink max-sm:w-full">{{ booking.phone_label }}</a>
                                <span v-if="booking.cancelled_by" class="text-sm text-muted">{{ booking.cancelled_by === 'admin' ? 'Отменили вы' : 'Отменил клиент' }}</span>
                            </div>
                            <button v-if="booking.cancellable" type="button" class="-mr-2 rounded px-2 py-1.5 text-sm font-medium text-muted hover:text-danger" :aria-label="`Отменить запись: ${booking.name}, ${slot.time}`" @click="ask(booking, slot)">
                                Отменить
                            </button>
                        </li>
                    </ul>
                </li>
            </ul>
        </section>

        <PageLinks :current="pages.current" :last="pages.last" :query="tab === 'upcoming' ? {} : { tab }" />
        <p v-if="slots.length" class="mt-4 text-sm text-muted">Время: {{ timezone_label }}</p>

        <ConfirmDialog ref="dialog" title="Отменить запись клиента?" confirm="Отменить запись" :loading="cancelling" @confirm="cancel">
            <p v-if="target">{{ target.booking.name }}, {{ dayMonth(target.slot.date) }} в {{ target.slot.time }}. <template v-if="notifies_clients">Клиенту придёт SMS об отмене.</template>
                <template v-else>
                    Клиент увидит отмену в своём кабинете, но сообщение ему не придёт. Лучше позвоните:
                    <a :href="`tel:${target.booking.phone}`" class="link whitespace-nowrap">{{ target.booking.phone_label }}</a>
                </template>
            </p>
        </ConfirmDialog>
    </SiteLayout>
</template>
