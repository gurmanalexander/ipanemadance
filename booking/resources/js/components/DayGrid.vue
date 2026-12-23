<script setup lang="ts">
import { addDays, fullDay, isoWeekday, parseDate, plural, shortMonth } from '@/lib/dates';
import type { Day } from '@/lib/types';
import { computed } from 'vue';

const props = defineProps<{ days: Day[] }>();
const selected = defineModel<string | null>({ required: true });

const free = (day: Day) => day.slots.filter((slot) => slot.free > 0).length;

/** Непрерывная сетка на все 30 дней: листать месяцы не нужно. Пустые клетки выравнивают первую неделю. */
const offset = computed(() => (props.days[0] ? isoWeekday(props.days[0].date) - 1 : 0));

const cells = computed(() =>
    props.days.map((day, index) => ({
        date: day.date,
        number: parseDate(day.date).getUTCDate(),
        month: index === 0 || day.date.endsWith('-01') ? shortMonth(day.date) : null,
        free: free(day),
        label: `${fullDay(day.date)}, ${free(day) ? `${free(day)} ${plural(free(day), 'свободный час', 'свободных часа', 'свободных часов')}` : 'мест нет'}`,
    })),
);

const today = computed(() => props.days[0]?.date);
const isTomorrow = (date: string) => today.value !== undefined && date === addDays(today.value, 1);
</script>

<template>
    <div>
        <div class="grid grid-cols-7 text-center text-xs font-medium text-muted" aria-hidden="true">
            <span v-for="name in ['пн', 'вт', 'ср', 'чт', 'пт', 'сб', 'вс']" :key="name" class="py-2">{{ name }}</span>
        </div>
        <div class="grid grid-cols-7 gap-1">
            <span v-for="n in offset" :key="`empty-${n}`" />
            <button
                v-for="cell in cells"
                :key="cell.date"
                type="button"
                class="relative flex aspect-square max-h-16 w-full flex-col items-center justify-center rounded-control text-[17px] font-medium transition"
                :class="
                    selected === cell.date
                        ? 'bg-accent text-white'
                        : cell.free
                          ? 'bg-accent-soft text-ink hover:ring-2 hover:ring-accent'
                          : 'font-normal text-field'
                "
                :disabled="!cell.free"
                :aria-pressed="selected === cell.date"
                :aria-label="cell.label"
                :title="cell.date === today ? 'Сегодня' : isTomorrow(cell.date) ? 'Завтра' : undefined"
                :data-date="cell.date"
                @click="selected = cell.date"
            >
                <span v-if="cell.month" class="text-[11px] leading-none">{{ cell.month }}</span>
                <span class="leading-tight">{{ cell.number }}</span>
            </button>
        </div>
    </div>
</template>
