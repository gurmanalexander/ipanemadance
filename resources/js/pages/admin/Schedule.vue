<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AppIcon from '@/components/AppIcon.vue';
import CopyLink from '@/components/CopyLink.vue';
import IntervalRow from '@/components/IntervalRow.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { addDays, fullDay, plural } from '@/lib/dates';
import { SLOT_MINUTES, slotTimes, toMinutes, toTime, WEEKDAYS } from '@/lib/schedule';
import type { Interval } from '@/lib/types';
import { useUnsavedGuard } from '@/lib/unsaved';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';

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
    if (form.intervals.some((interval) => interval.weekday === weekday)) {
        form.intervals = form.intervals.filter((interval) => interval.weekday !== weekday);

        return;
    }

    // Чаще всего новый день похож на предыдущий рабочий.
    const similar = enabledDays.value.findLast((day) => day.weekday < weekday) ?? enabledDays.value[0];
    form.intervals.push(...(similar ? copyOf(similar.weekday, weekday) : [workday(weekday)]));
}

/** Свободный промежуток для нового интервала: сначала после последнего, затем любой другой. */
function findGap(weekday: number) {
    const busy = form.intervals
        .filter((interval) => interval.weekday === weekday)
        .map((interval) => ({ from: toMinutes(interval.starts_at), to: toMinutes(interval.ends_at) }))
        .sort((a, b) => a.from - b.from);
    const edges = [0, ...busy.map((interval) => interval.to)];
    const gaps = edges.map((from, index) => ({ from, to: busy[index]?.from ?? 1440 })).filter((gap) => gap.to - gap.from >= SLOT_MINUTES);

    return gaps.at(-1);
}

function add(weekday: number) {
    const gap = findGap(weekday);

    if (gap) {
        // Оставляем час на перерыв, если он помещается.
        const start = gap.from > 0 && gap.to - gap.from >= 2 * SLOT_MINUTES ? gap.from + SLOT_MINUTES : gap.to < 1440 ? Math.max(gap.from, gap.to - 3 * SLOT_MINUTES) : gap.from;
        form.intervals.push({ ...workday(weekday), starts_at: toTime(start), ends_at: toTime(Math.min(start + 3 * SLOT_MINUTES, gap.to)) });
    }
}

/** Пересечение видно сразу, не дожидаясь сохранения. */
function overlap(position: number) {
    const current = form.intervals[position]!;
    const other = form.intervals.find(
        (interval, index) =>
            index < position &&
            interval.weekday === current.weekday &&
            toMinutes(interval.starts_at) < toMinutes(current.ends_at) &&
            toMinutes(interval.ends_at) > toMinutes(current.starts_at),
    );

    return other && `Пересекается с ${other.starts_at}–${other.ends_at}.`;
}

/** «10:00–12:00 и 18:00–20:00» — первое и последнее начало записи в каждом интервале. */
const summary = (intervals: { interval: Interval }[]) =>
    intervals
        .map(({ interval }) => slotTimes(interval))
        .map((times) => (times.length > 1 ? `${times[0]}–${times.at(-1)}` : times[0]))
        .join(' и ');

const signature = (weekday: number) => JSON.stringify(copyOf(weekday, 0));
const canApplyToAll = (weekday: number) => enabledDays.value.some((day) => signature(day.weekday) !== signature(weekday));

watch(
    () => form.intervals,
    () => form.clearErrors(),
    { deep: true },
);

function remove(position: number) {
    form.intervals.splice(position, 1);
}

function applyToAll(weekday: number) {
    const targets = enabledDays.value.map((day) => day.weekday);
    form.intervals = targets.flatMap((target) => copyOf(weekday, target));
}

const newClosedDate = ref('');
const dateError = ref('');
const lastDate = computed(() => addDays(props.today, 365));

async function closeDate() {
    const date = newClosedDate.value;

    if (!date) {
        return true;
    }

    if (date < props.today || date > lastDate.value) {
        dateError.value = 'Выберите дату от сегодня до года вперёд.';

        return false;
    }

    form.closed_dates = [...new Set([...form.closed_dates, date])].sort();
    newClosedDate.value = '';
    dateError.value = '';
    await nextTick();
    document.querySelector(`[data-closed="${date}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });

    return true;
}

async function save() {
    // Дату могли выбрать и забыть нажать «Закрыть дату».
    if (!(await closeDate())) {
        return;
    }

    submit();
}

const submit = () =>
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

const hasChanges = computed(() => isFirstTime.value || form.isDirty || newClosedDate.value !== '');

useUnsavedGuard(() => (form.isDirty || newClosedDate.value !== '') && !form.processing);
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
                {{ outside_count }} {{ plural(outside_count, 'запись не попадает', 'записи не попадают', 'записей не попадают') }} в текущее расписание.
                {{ plural(outside_count, 'Она не отменена', 'Они не отменены', 'Они не отменены') }}.
                <Link href="/admin" class="font-medium underline underline-offset-2">Посмотреть записи</Link>
            </span>
        </p>

        <p v-if="isFirstTime" class="mt-1"><Link href="/help/admin" class="link">Как это работает, короткое видео</Link></p>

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
                    <div v-else class="space-y-4">
                        <IntervalRow
                            v-for="{ interval, position } in day.intervals"
                            :key="position"
                            v-model="form.intervals[position]!"
                            :day="day.name"
                            :removable="day.intervals.length > 1"
                            :errors="{
                                starts_at: overlap(position) ?? errors[`intervals.${position}.starts_at`],
                                ends_at: errors[`intervals.${position}.ends_at`],
                                capacity: errors[`intervals.${position}.capacity`],
                            }"
                            :data-interval="interval.starts_at"
                            @remove="remove(position)"
                        />
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm">
                            <span class="text-muted" data-testid="times">
                                {{ day.times.length }} {{ plural(day.times.length, 'запись', 'записи', 'записей') }} в день, начало в {{ summary(day.intervals) }}
                            </span>
                            <button v-if="findGap(day.weekday)" type="button" class="link py-1" @click="add(day.weekday)">Добавить интервал</button>
                            <button v-if="canApplyToAll(day.weekday)" type="button" class="link py-1" @click="applyToAll(day.weekday)">Так же во все рабочие дни</button>
                        </div>
                    </div>
                </li>
            </ul>

            <section class="card mt-4 p-4 sm:p-6">
                <h2 class="text-lg font-semibold">Нерабочие даты</h2>
                <p class="text-muted">Праздники и отпуск. Недельное расписание не изменится.</p>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <input v-model="newClosedDate" type="date" class="control !w-44" :min="today" :max="lastDate" aria-label="Нерабочая дата" :aria-invalid="Boolean(dateError)" @input="dateError = ''" @keydown.enter.prevent="closeDate" />
                    <AppButton variant="secondary" :disabled="!newClosedDate" @click="closeDate">Закрыть дату</AppButton>
                </div>
                <p v-if="dateError" class="mt-1.5 text-sm text-danger" role="alert">{{ dateError }}</p>
                <ul v-if="form.closed_dates.length" class="mt-4 flex flex-wrap gap-2" data-testid="closed-dates">
                    <li v-for="date in form.closed_dates" :key="date" :data-closed="date" class="flex scroll-mb-28 items-center gap-1 rounded-full bg-canvas py-1 pr-1 pl-4 ring-1 ring-line">
                        {{ fullDay(date) }}
                        <button type="button" class="rounded-full p-1.5 text-muted hover:text-danger" :aria-label="`Открыть ${fullDay(date)}`" @click="form.closed_dates = form.closed_dates.filter((item) => item !== date)">
                            <AppIcon name="close" class="!size-4" />
                        </button>
                    </li>
                </ul>
            </section>

            <div v-if="hasChanges" class="sticky bottom-4 z-10 mt-6 flex items-center justify-between gap-3 rounded-card bg-ink p-3 pl-5 text-white shadow-lg">
                <span>{{ isFirstTime ? 'Всё верно?' : 'Не сохранено' }}</span>
                <AppButton type="submit" :loading="form.processing">{{ isFirstTime ? 'Сохранить и получить ссылку' : 'Сохранить' }}</AppButton>
            </div>
        </form>
    </SiteLayout>
</template>
