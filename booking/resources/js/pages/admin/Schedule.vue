<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AppIcon from '@/components/AppIcon.vue';
import CopyLink from '@/components/CopyLink.vue';
import IntervalRow from '@/components/IntervalRow.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { addDays, fullDay, plural } from '@/lib/dates';
import { SLOT_MINUTES, slotTimes, toMinutes, toTime, WEEKDAYS } from '@/lib/schedule';
import type { Interval } from '@/lib/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';

const props = defineProps<{
    link: string | null;
    today: string;
    timezone_label: string;
    intervals: Interval[];
    closed_dates: string[];
    outside_count: number;
    just_published: boolean;
}>();

const isFirstTime = computed(() => props.link === null);
const workday = (weekday: number): Interval => ({ weekday, starts_at: '10:00', ends_at: '18:00', format: 'individual', capacity: 1 });

// Новому администратору сразу предлагаем обычную рабочую неделю: её можно сохранить одним нажатием.
const form = useForm({
    intervals: isFirstTime.value ? [1, 2, 3, 4, 5].map(workday) : props.intervals.map((interval) => ({ ...interval })),
    closed_dates: [...props.closed_dates],
});

const errors = computed(() => form.errors as Record<string, string | undefined>);
const published = useTemplateRef<HTMLElement>('published');
const justPublished = ref(false);

const days = computed(() =>
    WEEKDAYS.map((name, index) => {
        const weekday = index + 1;
        const intervals = form.intervals.map((interval, position) => ({ interval, position })).filter(({ interval }) => interval.weekday === weekday);

        return { name, weekday, intervals, times: intervals.flatMap(({ interval }) => slotTimes(interval)) };
    }),
);

const enabledDays = computed(() => days.value.filter((day) => day.intervals.length > 0));

const copyOf = (weekday: number, target: number) => form.intervals.filter((interval) => interval.weekday === weekday).map((interval) => ({ ...interval, weekday: target }));

function toggle(weekday: number) {
    form.clearErrors();

    if (form.intervals.some((interval) => interval.weekday === weekday)) {
        form.intervals = form.intervals.filter((interval) => interval.weekday !== weekday);

        return;
    }

    // Чаще всего новый день похож на предыдущий рабочий.
    const similar = enabledDays.value.findLast((day) => day.weekday < weekday) ?? enabledDays.value[0];
    form.intervals.push(...(similar ? copyOf(similar.weekday, weekday) : [workday(weekday)]));
}

const lastEnd = (weekday: number) => Math.max(...form.intervals.filter((interval) => interval.weekday === weekday).map((interval) => toMinutes(interval.ends_at)));
const canAdd = (weekday: number) => lastEnd(weekday) + SLOT_MINUTES <= 1440;

function add(weekday: number) {
    const start = lastEnd(weekday) + 2 * SLOT_MINUTES <= 1440 ? lastEnd(weekday) + SLOT_MINUTES : lastEnd(weekday);

    form.intervals.push({ ...workday(weekday), starts_at: toTime(start), ends_at: toTime(Math.min(start + 3 * SLOT_MINUTES, 1440)) });
}

function remove(position: number) {
    form.intervals.splice(position, 1);
    form.clearErrors();
}

function applyToAll(weekday: number) {
    const targets = enabledDays.value.map((day) => day.weekday);
    form.intervals = targets.flatMap((target) => copyOf(weekday, target));
    form.clearErrors();
}

const newClosedDate = ref('');

function closeDate() {
    if (newClosedDate.value >= props.today && !form.closed_dates.includes(newClosedDate.value)) {
        form.closed_dates = [...form.closed_dates, newClosedDate.value].sort();
    }

    newClosedDate.value = '';
}

const save = () =>
    form.put('/admin/schedule', {
        preserveScroll: true,
        onSuccess: async () => {
            form.defaults();
            justPublished.value = props.just_published;

            if (justPublished.value) {
                await nextTick();
                published.value?.scrollIntoView({ block: 'center' });
                published.value?.focus();
            }
        },
        onError: async () => {
            await nextTick();
            document.querySelector('[role="alert"]')?.scrollIntoView({ block: 'center' });
        },
    });

const hasChanges = computed(() => isFirstTime.value || form.isDirty);

// Не даём случайно потерять правки. Первый вход не в счёт: там ещё нечего терять.
const isUnsaved = () => form.isDirty && !form.processing;
const onUnload = (event: BeforeUnloadEvent) => isUnsaved() && event.preventDefault();
const stopGuard = router.on('before', ({ detail: { visit } }) => {
    if (visit.method === 'get' && !visit.prefetch && visit.url.pathname !== '/admin/schedule' && isUnsaved()) {
        return confirm('Изменения в расписании не сохранены. Уйти со страницы?');
    }
});

onMounted(() => addEventListener('beforeunload', onUnload));
onBeforeUnmount(() => {
    removeEventListener('beforeunload', onUnload);
    stopGuard();
});
</script>

<template>
    <Head title="Расписание" />
    <SiteLayout>
        <section v-if="justPublished && link" ref="published" tabindex="-1" class="card mb-8 border-accent bg-accent-soft p-5 outline-none sm:p-6" data-testid="published">
            <h2 class="text-xl font-semibold">Календарь готов</h2>
            <p class="mt-1 mb-4">Отправьте клиентам эту ссылку. Она не изменится, даже если вы поменяете расписание.</p>
            <CopyLink :link="link" />
        </section>

        <h1 class="text-3xl font-semibold">{{ isFirstTime ? 'Когда вы принимаете клиентов?' : 'Расписание' }}</h1>
        <p class="mt-2 text-muted">
            Каждая запись длится 1 час. Время: {{ timezone_label }}. <Link href="/admin/settings" class="link">Изменить пояс</Link>
        </p>

        <p v-if="outside_count > 0" class="mt-5 flex gap-2.5 rounded-control bg-warn-soft p-3 text-warn">
            <AppIcon name="warning" class="mt-0.5" />
            <span>
                {{ outside_count }} {{ plural(outside_count, 'запись', 'записи', 'записей') }} вне нового расписания.
                {{ plural(outside_count, 'Она сохранена', 'Они сохранены', 'Они сохранены') }} —
                <Link href="/admin" class="font-medium underline underline-offset-2">проверьте список</Link>.
            </span>
        </p>

        <form class="mt-6" novalidate @submit.prevent="save">
            <p v-if="errors.intervals" class="mb-3 text-danger" role="alert">{{ errors.intervals }}</p>

            <ul class="card divide-y divide-line">
                <li v-for="day in days" :key="day.weekday" class="grid gap-3 p-4 sm:px-6 md:grid-cols-[180px_1fr]" :data-weekday="day.weekday">
                    <label class="flex h-[46px] items-center gap-3 font-medium">
                        <input type="checkbox" role="switch" class="peer sr-only" :checked="day.intervals.length > 0" @change="toggle(day.weekday)" />
                        <span class="flex h-6 w-10 shrink-0 cursor-pointer items-center rounded-full bg-field p-0.5 transition peer-checked:bg-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent peer-checked:[&>span]:translate-x-4">
                            <span class="size-5 rounded-full bg-white transition" />
                        </span>
                        <span class="cursor-pointer" :class="{ 'text-muted': !day.intervals.length }">{{ day.name }}</span>
                    </label>

                    <p v-if="!day.intervals.length" class="flex items-center text-muted max-md:hidden">Выходной</p>
                    <div v-else class="space-y-3">
                        <IntervalRow
                            v-for="{ interval, position } in day.intervals"
                            :key="position"
                            v-model="form.intervals[position]!"
                            :day="day.name"
                            :removable="day.intervals.length > 1"
                            :errors="{
                                starts_at: errors[`intervals.${position}.starts_at`],
                                ends_at: errors[`intervals.${position}.ends_at`],
                                capacity: errors[`intervals.${position}.capacity`],
                            }"
                            :data-interval="interval.starts_at"
                            @remove="remove(position)"
                        />
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm">
                            <span class="text-muted" data-testid="times">
                                {{ day.times.length }} {{ plural(day.times.length, 'запись', 'записи', 'записей') }} по часу: {{ day.times[0] }}<template v-if="day.times.length > 1"> … {{ day.times.at(-1) }}</template>
                            </span>
                            <button v-if="canAdd(day.weekday)" type="button" class="link py-1" @click="add(day.weekday)">Добавить интервал</button>
                            <button v-if="enabledDays.length > 1" type="button" class="link py-1" @click="applyToAll(day.weekday)">Так же во все рабочие дни</button>
                        </div>
                    </div>
                </li>
            </ul>

            <section class="card mt-4 p-4 sm:p-6">
                <h2 class="text-lg font-semibold">Нерабочие даты</h2>
                <p class="text-muted">Праздники и отпуск. Недельное расписание не изменится.</p>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <input v-model="newClosedDate" type="date" class="control !w-44" :min="today" :max="addDays(today, 365)" aria-label="Нерабочая дата" @keydown.enter.prevent="closeDate" />
                    <AppButton variant="secondary" :disabled="!newClosedDate" @click="closeDate">Закрыть дату</AppButton>
                </div>
                <ul v-if="form.closed_dates.length" class="mt-4 flex flex-wrap gap-2" data-testid="closed-dates">
                    <li v-for="date in form.closed_dates" :key="date" class="flex items-center gap-1 rounded-full bg-canvas py-1 pr-1 pl-4 ring-1 ring-line">
                        {{ fullDay(date) }}
                        <button type="button" class="rounded-full p-1.5 text-muted hover:text-danger" :aria-label="`Открыть ${fullDay(date)}`" @click="form.closed_dates = form.closed_dates.filter((item) => item !== date)">
                            <AppIcon name="close" class="!size-4" />
                        </button>
                    </li>
                </ul>
            </section>

            <div v-if="hasChanges" class="sticky bottom-4 z-10 mt-6 flex flex-wrap items-center justify-between gap-3 rounded-card bg-ink p-3 pl-5 text-white shadow-lg">
                <span>{{ isFirstTime ? 'Проверьте часы и сохраните' : 'Есть несохранённые изменения' }}</span>
                <AppButton type="submit" :loading="form.processing">{{ isFirstTime ? 'Сохранить и получить ссылку' : 'Сохранить' }}</AppButton>
            </div>
        </form>
    </SiteLayout>
</template>
