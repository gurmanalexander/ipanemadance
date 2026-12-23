<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AppIcon from '@/components/AppIcon.vue';
import CodeStep from '@/components/CodeStep.vue';
import DayGrid from '@/components/DayGrid.vue';
import PhoneField from '@/components/PhoneField.vue';
import TextField from '@/components/TextField.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { capitalize, differsFromLocal, fullDay, plural } from '@/lib/dates';
import type { Day, MyBooking, Shared, Slot } from '@/lib/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';

const props = defineProps<{
    calendar: { slug: string; title: string; timezone: string; timezone_label: string };
    days: Day[];
    mine: string[];
    booked: MyBooking | null;
}>();

const page = usePage<Shared>();
const user = computed(() => page.props.user);

const step = ref<'time' | 'details' | 'code'>('time');
const slotError = ref<string | null>(null);
const panel = useTemplateRef<HTMLElement>('panel');

const firstFree = () => props.days.find((day) => day.slots.some((slot) => slot.free > 0))?.date ?? null;
const date = ref<string | null>(firstFree());
const slots = computed(() => props.days.find((day) => day.date === date.value)?.slots ?? []);
const hasTimes = computed(() => props.days.some((day) => day.slots.length > 0));

const form = useForm({
    starts_at: '',
    first_name: user.value?.first_name ?? '',
    last_name: user.value?.last_name ?? '',
    phone: '',
    code: '',
});
const picked = ref<Slot | null>(null);

const showsOtherTimezone = computed(() => {
    const first = props.days.flatMap((day) => day.slots)[0];

    return first !== undefined && differsFromLocal(first.starts_at, props.calendar.timezone);
});

const slotNote = (slot: Slot) => {
    if (props.mine.includes(slot.starts_at)) {
        return 'Вы записаны';
    }

    if (slot.free === 0) {
        return 'Мест нет';
    }

    return slot.format === 'group' ? `Группа, ${slot.free} ${plural(slot.free, 'место', 'места', 'мест')}` : 'Индивидуально';
};

const isAvailable = (slot: Slot) => slot.free > 0 && !props.mine.includes(slot.starts_at);

async function go(next: typeof step.value) {
    step.value = next;
    await nextTick();
    panel.value?.focus({ preventScroll: true });
    panel.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

function pick(slot: Slot) {
    picked.value = slot;
    form.starts_at = slot.starts_at;
    form.clearErrors();
    slotError.value = null;
    go('details');
}

const url = computed(() => `/c/${props.calendar.slug}`);

const sendCode = () => form.post(`${url.value}/code`, { preserveScroll: true, preserveState: true, onSuccess: () => step.value !== 'code' && go('code') });

const book = () =>
    form.post(`${url.value}/bookings`, {
        preserveScroll: true,
        preserveState: 'errors',
        onError: (errors) => {
            const error = (errors as Record<string, string>).slot ?? errors.starts_at;

            if (error) {
                // Введённые данные остаются в форме, расписание уже обновлено ответом сервера.
                slotError.value = error;
                form.code = '';
                go('time');
            } else if (errors.phone || errors.first_name || errors.last_name) {
                go('details');
            }
        },
    });

const submitDetails = () => (user.value ? book() : sendCode());

const switchAccount = () => router.post('/logout', { stay: true }, { preserveState: true, onSuccess: () => Object.assign(form, { first_name: '', last_name: '', phone: '' }) });

watch(
    () => props.days,
    () => {
        if (!slots.value.some((slot) => slot.free > 0) && step.value === 'time' && !slotError.value) {
            date.value = firstFree();
        }
    },
);

/** Пока вкладка была открыта, места могли занять. */
const refresh = () => document.visibilityState === 'visible' && step.value === 'time' && !props.booked && router.reload({ only: ['days', 'mine'] });

onMounted(() => document.addEventListener('visibilitychange', refresh));
onBeforeUnmount(() => document.removeEventListener('visibilitychange', refresh));
</script>

<template>
    <Head :title="`Запись: ${calendar.title}`" />
    <SiteLayout>
        <section v-if="booked" class="mx-auto max-w-md" data-testid="booked">
            <div class="card p-6 text-center sm:p-8">
                <span class="mx-auto flex size-14 items-center justify-center rounded-full bg-accent-soft text-accent"><AppIcon name="check" class="!size-7" /></span>
                <h1 class="mt-4 text-2xl font-semibold">Вы записаны</h1>
                <p class="mt-4 text-lg font-medium">{{ capitalize(fullDay(booked.date)) }}, {{ booked.time }}–{{ booked.end_time }}</p>
                <p class="text-muted">{{ booked.title }}</p>
                <p v-if="showsOtherTimezone" class="mt-1 text-sm text-muted">Время: {{ booked.timezone_label }}</p>
                <div class="mt-6 flex flex-col gap-2">
                    <AppButton href="/my">Мои записи</AppButton>
                    <AppButton variant="secondary" :href="url">Записаться ещё</AppButton>
                </div>
                <p class="mt-5 text-sm text-muted">Планы изменились? Отмените запись в разделе «Мои записи».</p>
            </div>
        </section>

        <template v-else>
            <h1 class="text-3xl font-semibold sm:text-4xl">{{ calendar.title }}</h1>
            <p class="mt-2 text-muted">
                Запись длится 1 час. Время: {{ calendar.timezone_label }}<template v-if="showsOtherTimezone"> — отличается от вашего</template>.
            </p>

            <div v-if="!hasTimes" class="card mt-8 p-8 text-center">
                <h2 class="text-xl font-semibold">Свободного времени пока нет</h2>
                <p class="mt-2 text-muted">Загляните позже: расписание обновляется.</p>
            </div>

            <div v-else class="mt-8 grid items-start gap-4 md:grid-cols-2 md:gap-6">
                <section class="card p-4 sm:p-6" :class="{ 'max-md:hidden': step !== 'time' }" aria-label="Выбор даты">
                    <h2 class="mb-2 text-lg font-semibold">Выберите день</h2>
                    <DayGrid v-model="date" :days="days" @update:model-value="((step = 'time'), (slotError = null))" />
                </section>

                <section ref="panel" class="card p-4 outline-none sm:p-6" tabindex="-1" aria-live="polite">
                    <template v-if="step === 'time'">
                        <p v-if="slotError" class="mb-4 flex gap-2.5 rounded-control bg-warn-soft p-3 text-warn" role="alert">
                            <AppIcon name="warning" class="mt-0.5" /> {{ slotError }}
                        </p>
                        <h2 class="text-lg font-semibold">{{ date ? capitalize(fullDay(date)) : 'Все места заняты' }}</h2>
                        <p v-if="!date" class="mt-2 text-muted">На ближайшие 30 дней свободных мест нет. Место появится, если кто-то отменит запись.</p>
                        <div v-else class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3" data-testid="slots">
                            <button
                                v-for="slot in slots"
                                :key="slot.starts_at"
                                type="button"
                                class="rounded-control border px-3 py-2.5 text-left transition"
                                :class="isAvailable(slot) ? 'border-accent/40 bg-accent-soft hover:border-accent' : 'border-line bg-canvas text-muted'"
                                :disabled="!isAvailable(slot)"
                                @click="pick(slot)"
                            >
                                <span class="block text-lg leading-tight font-semibold">{{ slot.time }}</span>
                                <span class="block text-[13px] text-muted">{{ slotNote(slot) }}</span>
                            </button>
                        </div>
                    </template>

                    <template v-else-if="picked && date">
                        <div class="mb-5 flex items-start justify-between gap-3 border-b border-line pb-4">
                            <div>
                                <h2 class="text-lg font-semibold">{{ capitalize(fullDay(date)) }}</h2>
                                <p class="text-muted">{{ picked.time }}–{{ picked.end_time }}, {{ picked.format === 'group' ? 'групповая запись' : 'индивидуальная запись' }}</p>
                            </div>
                            <button type="button" class="link py-0.5" @click="go('time')">Изменить</button>
                        </div>

                        <form v-if="step === 'details'" class="space-y-5" @submit.prevent="submitDetails">
                            <TextField v-model="form.first_name" label="Имя" :error="form.errors.first_name" autocomplete="given-name" :maxlength="60" />
                            <TextField v-model="form.last_name" label="Фамилия" :error="form.errors.last_name" autocomplete="family-name" :maxlength="60" />
                            <p v-if="user" class="text-muted">
                                Телефон: <span class="whitespace-nowrap text-ink">{{ user.phone_label }}</span
                                >. <button type="button" class="link" @click="switchAccount">Это не мой номер</button>
                            </p>
                            <PhoneField v-else v-model="form.phone" :error="form.errors.phone" hint="Пришлём код, чтобы подтвердить запись" />
                            <AppButton type="submit" class="w-full" :loading="form.processing">{{ user ? 'Записаться' : 'Получить код' }}</AppButton>
                            <p class="text-sm text-muted">Имя и телефон увидит только владелец календаря. Продолжая, вы соглашаетесь на их обработку для этой записи.</p>
                        </form>

                        <CodeStep
                            v-else
                            v-model="form.code"
                            :phone="form.phone"
                            :error="form.errors.code ?? form.errors.phone"
                            :loading="form.processing"
                            action="Записаться"
                            @submit="book"
                            @resend="sendCode"
                            @back="go('details')"
                        />
                    </template>
                </section>
            </div>
        </template>
    </SiteLayout>
</template>
