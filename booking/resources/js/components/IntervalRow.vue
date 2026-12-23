<script setup lang="ts">
import { SLOT_MINUTES, timeOptions, toMinutes, toTime } from '@/lib/schedule';
import type { Interval } from '@/lib/types';
import { computed, useId } from 'vue';
import AppIcon from './AppIcon.vue';

defineProps<{ day: string; errors: { starts_at?: string; ends_at?: string; capacity?: string }; removable: boolean }>();
const emit = defineEmits<{ remove: [] }>();
const interval = defineModel<Interval>({ required: true });
const id = useId();

const startOptions = computed(() => timeOptions(0, 1440 - SLOT_MINUTES, interval.value.starts_at));
const endOptions = computed(() => timeOptions(toMinutes(interval.value.starts_at) + SLOT_MINUTES, 1440, interval.value.ends_at));

function setStart(value: string) {
    const length = toMinutes(interval.value.ends_at) - toMinutes(interval.value.starts_at);
    interval.value.starts_at = value;

    // Если новый час начала позже конца, переносим интервал целиком: 14–17 становится 18–21, а не 18–19.
    if (toMinutes(interval.value.ends_at) < toMinutes(value) + SLOT_MINUTES) {
        interval.value.ends_at = toTime(Math.min(toMinutes(value) + length, 1440));
    }
}

function setFormat(value: Interval['format']) {
    interval.value.format = value;
    interval.value.capacity = value === 'group' ? 10 : 1;
}
</script>

<template>
    <div role="group" :aria-label="`${day}, интервал ${interval.starts_at}–${interval.ends_at}`">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <div class="flex items-center gap-2">
                <select class="control !w-[98px]" :value="interval.starts_at" aria-label="Начало" :aria-invalid="Boolean(errors.starts_at)" @change="setStart(($event.target as HTMLSelectElement).value)">
                    <option v-for="time in startOptions" :key="time">{{ time }}</option>
                </select>
                <span class="text-muted">–</span>
                <select v-model="interval.ends_at" class="control !w-[98px]" aria-label="Конец" :aria-invalid="Boolean(errors.ends_at)">
                    <option v-for="time in endOptions" :key="time">{{ time }}</option>
                </select>
            </div>

            <fieldset class="flex rounded-control max-md:order-2 bg-canvas p-1 ring-1 ring-line">
                <legend class="sr-only">Формат записи</legend>
                <label
                    v-for="option in [
                        { value: 'individual', label: 'Индивидуально' },
                        { value: 'group', label: 'Группа' },
                    ] as const"
                    :key="option.value"
                    class="rounded-[7px] px-3 py-2 text-sm font-medium has-focus-visible:outline-2 has-focus-visible:outline-accent"
                    :class="interval.format === option.value ? 'bg-white shadow-sm ring-1 ring-line' : 'text-muted hover:text-ink'"
                >
                    <input type="radio" class="sr-only" :name="`${id}-format`" :checked="interval.format === option.value" @change="setFormat(option.value)" />
                    {{ option.label }}
                </label>
            </fieldset>

            <label v-if="interval.format === 'group'" class="flex items-center gap-2 text-sm max-md:order-2">
                <span class="text-muted">до</span>
                <input v-model.number="interval.capacity" class="control !w-[72px] !px-2 text-center" type="number" inputmode="numeric" min="2" max="100" required aria-label="Максимум участников" :aria-invalid="Boolean(errors.capacity)" />
                <span class="text-muted">человек</span>
            </label>

            <button v-if="removable" type="button" class="ml-auto rounded p-2 max-md:order-1 text-muted hover:text-danger" :aria-label="`Удалить интервал ${interval.starts_at}–${interval.ends_at}`" title="Удалить интервал" @click="emit('remove')">
                <AppIcon name="trash" />
            </button>
        </div>
        <p v-for="error in Object.values(errors).filter(Boolean)" :key="error" class="mt-1.5 text-sm text-danger" role="alert">{{ error }}</p>
    </div>
</template>
