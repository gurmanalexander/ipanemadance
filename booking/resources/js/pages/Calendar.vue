<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AppIcon from '@/components/AppIcon.vue';
import CodeStep from '@/components/CodeStep.vue';
import DayGrid from '@/components/DayGrid.vue';
import PhoneField from '@/components/PhoneField.vue';
import TextField from '@/components/TextField.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { capitalize, clientOffset, clientTime, dayMonth, fullDay, offsetLabel, plural } from '@/lib/dates';
import { focusFirstError, useLiveErrors } from '@/lib/forms';
import { wasRestored } from '@/lib/history';
import { useSteps } from '@/lib/steps';
import type { Day, MyBooking, Shared, Slot } from '@/lib/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';

const props = defineProps<{
    calendar: { slug: string; title: string; timezone: string; timezone_label: string };
    days: Day[];
    mine: { starts_at: string; date: string; time: string }[];
    elsewhere: { starts_at: string; ends_at: string; title: string }[];
    verified_phone: string | null;
    booked: MyBooking | null;
}>();

const page = usePage<Shared>();
const user = computed(() => page.props.user);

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
    phone: props.verified_phone ?? '',
    code: '',
});
/** Номер подтверждён при входе в этой же вкладке: второй код не нужен. */
const knownPhone = ref(props.verified_phone);
const picked = ref<Slot | null>(null);
const editsName = ref(false);
useLiveErrors(form, ['first_name', 'last_name', 'phone']);

const { step, forward, back } = useSteps(['time', 'details', 'code'], () => picked.value !== null);

/** Разница с часами клиента в минутах. Показываем её, только если она есть. */
const offset = computed(() => {
    const first = props.booked ?? props.days.flatMap((day) => day.slots)[0];

    return first ? clientOffset(first.starts_at, props.calendar.timezone) : 0;
});

const isMine = (slot: Slot) => props.mine.some((booking) => booking.starts_at === slot.starts_at);

const slotNote = (slot: Slot) => {
    if (isMine(slot)) {
        return 'Вы записаны';
    }

    if (slot.free === 0) {
        return 'Мест нет';
    }

    return slot.format === 'group' ? `Группа, ${slot.free} ${plural(slot.free, 'место', 'места', 'мест')}` : 'Индивидуально';
};

/** Запись к другому администратору на это же время. Не запрещаем, но напоминаем. */
const clash = computed(() => {
    const start = Date.parse(picked.value?.starts_at ?? '');

    return props.elsewhere.find((booking) => Date.parse(booking.starts_at) < start + 3_600_000 && Date.parse(booking.ends_at) > start);
});

const isAvailable = (slot: Slot) => slot.free > 0 && !isMine(slot);

async function showPanel() {
    await nextTick();
    panel.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

/** Для экранной читалки и клавиатуры фокус переходит в новый шаг. Поле кода берёт его само. */
watch(step, async (current) => {
    await showPanel();

    if (current !== 'code') {
        panel.value?.focus({ preventScroll: true });
    }
});

function chooseDay(event: MouseEvent) {
    slotError.value = null;
    back('time');
    showPanel();

    // detail = 0 — день выбран с клавиатуры: переносим фокус к времени, а не заставляем пройти весь месяц.
    if (event.detail === 0) {
        panel.value?.focus({ preventScroll: true });
    }
}

function pick(slot: Slot) {
    picked.value = slot;
    form.starts_at = slot.starts_at;
    form.clearErrors();
    slotError.value = null;
    forward('details');
}

const url = computed(() => `/c/${props.calendar.slug}`);

const sendCode = () => form.post(`${url.value}/code`, { preserveScroll: true, preserveState: true, onSuccess: () => forward('code'), onError: focusFirstError });

const book = () =>
    form.transform((data) => ({ ...data, account: user.value?.phone })).post(`${url.value}/bookings`, {
        preserveScroll: true,
        preserveState: 'errors',
        onError: (errors) => {
            const error = (errors as Record<string, string>).slot ?? errors.starts_at;

            if (error) {
                // Введённые данные остаются в форме, расписание уже обновлено ответом сервера.
                slotError.value = error;
                form.code = '';
                back('time');
            } else if (errors.code && step.value === 'details') {
                // Подтверждение номера устарело: идём обычным путём.
                knownPhone.value = null;
                sendCode();
            } else if (errors.phone || errors.first_name || errors.last_name) {
                editsName.value = true;
                back('details');
                focusFirstError();
            }
        },
    });

const submitDetails = () => (user.value || knownPhone.value ? book() : sendCode());

const switchAccount = () => router.post('/logout', { stay: true }, { preserveState: true, onSuccess: () => {
        editsName.value = false;
        Object.assign(form, { first_name: '', last_name: '', phone: '' });
    } });

watch(
    () => props.days,
    () => {
        // После отказа остаёмся на выбранном дне, если на нём ещё есть что показать.
        if (!slots.value.some((slot) => slot.free > 0) && step.value === 'time' && (!slotError.value || !slots.value.length)) {
            date.value = firstFree();
        }
    },
);

/** Пока вкладка была открыта, места могли занять. */
const refresh = () => document.visibilityState === 'visible' && step.value === 'time' && !props.booked && router.reload({ only: ['days', 'mine'] });

// В соседней вкладке вошёл другой человек: показываем его имя, а не прежнее.
watch(user, (current, previous) => {
    if (current && previous && current.phone !== previous.phone) {
        Object.assign(form, { first_name: current.first_name, last_name: current.last_name });
    }
});

onMounted(() => {
    document.addEventListener('visibilitychange', refresh);

    if (wasRestored()) {
        router.reload();
    }
});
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
                <p v-if="offset" class="mt-1 text-sm text-muted">Время: {{ booked.timezone_label }}. У вас будет {{ clientTime(booked.starts_at, booked.date) }}</p>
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
                Запись длится 1 час. Время: {{ calendar.timezone_label }}.
                <template v-if="offset">У вас на часах {{ offsetLabel(offset) }}.</template>
            </p>

            <p v-if="mine.length" class="mt-4 rounded-control bg-accent-soft px-4 py-3" data-testid="mine">
                Вы записаны: {{ mine.map((booking) => `${dayMonth(booking.date)} в ${booking.time}`).join(', ') }}. <Link href="/my" class="link">Мои записи</Link>
            </p>

            <p v-if="slotError && !hasTimes" class="mt-6 rounded-control bg-warn-soft p-3 text-warn" role="alert">Записаться не получилось. {{ slotError }}</p>

            <div v-if="!hasTimes" class="card mt-8 p-8 text-center">
                <h2 class="text-xl font-semibold">Запись пока закрыта</h2>
                <p class="mt-2 text-muted">Загляните позже или свяжитесь с тем, кто прислал ссылку.</p>
            </div>

            <div v-else class="mt-8 grid items-start gap-4 md:grid-cols-2 md:gap-6">
                <section class="card p-4 sm:p-6" :class="{ 'max-md:hidden': step !== 'time' }" aria-label="Выбор даты">
                    <h2 class="mb-2 text-lg font-semibold">Выберите день</h2>
                    <DayGrid v-model="date" :days="days" :mine="mine.map((booking) => booking.date)" @choose="chooseDay" />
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
                                <p>
                                    {{ picked.time }}–{{ picked.end_time }}<span v-if="offset" class="text-muted">, у вас {{ clientTime(picked.starts_at, date) }}</span>
                                </p>
                                <p class="text-muted">{{ picked.format === 'group' ? 'Групповая запись' : 'Индивидуальная запись' }}</p>
                            </div>
                            <button type="button" class="link py-0.5 whitespace-nowrap" @click="back('time')">Другое время</button>
                        </div>

                        <form v-if="step === 'details'" class="space-y-5" @submit.prevent="submitDetails">
                            <!-- Кто уже вошёл, только подтверждает: заполнять нечего. -->
                            <div v-if="user && !editsName" data-testid="me">
                                <p class="font-medium">{{ form.first_name }} {{ form.last_name }}</p>
                                <p class="text-muted">{{ user.phone_label }}</p>
                                <p class="mt-1 flex gap-4 text-sm">
                                    <button type="button" class="link py-1" @click="editsName = true">Изменить имя</button>
                                    <button type="button" class="link py-1" @click="switchAccount">Это не я</button>
                                </p>
                            </div>
                            <template v-else>
                                <TextField v-model="form.first_name" label="Имя" :error="form.errors.first_name" autocomplete="given-name" :maxlength="60" />
                                <TextField v-model="form.last_name" label="Фамилия" optional :error="form.errors.last_name" autocomplete="family-name" :maxlength="60" />
                            </template>
                            <p v-if="clash" class="rounded-control bg-warn-soft p-3 text-sm text-warn" data-testid="clash">В это время вы уже записаны: {{ clash.title }}.</p>
                            <p v-if="!user && knownPhone" class="text-muted">
                                Телефон: <span class="whitespace-nowrap text-ink">{{ knownPhone }}</span>. <button type="button" class="link" @click="((knownPhone = null), (form.phone = ''))">Другой номер</button>
                            </p>
                            <PhoneField v-if="!user && !knownPhone" v-model="form.phone" :error="form.errors.phone" hint="Пришлём код, чтобы подтвердить запись" />
                            <AppButton type="submit" class="w-full" :loading="form.processing">{{ user || knownPhone ? 'Записаться' : 'Получить код' }}</AppButton>
                            <p class="text-sm text-muted">Имя и телефон увидит только владелец календаря. Продолжая, вы соглашаетесь на их обработку для этой записи. <a href="/privacy" target="_blank" class="link">Подробнее</a></p>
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
                            @back="back('details')"
                        />
                    </template>
                </section>
            </div>
        </template>
    </SiteLayout>
</template>
