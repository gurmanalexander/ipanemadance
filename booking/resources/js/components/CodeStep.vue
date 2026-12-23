<script setup lang="ts">
import type { Shared } from '@/lib/types';
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import AppButton from './AppButton.vue';
import FormField from './FormField.vue';

const props = defineProps<{ phone: string; error?: string; loading: boolean; action: string }>();
const emit = defineEmits<{ submit: []; resend: []; back: [] }>();
const code = defineModel<string>({ required: true });

const length = computed(() => usePage<Shared>().props.code_length);
const input = useTemplateRef<HTMLInputElement>('input');
const wait = ref(30);
let timer: ReturnType<typeof setInterval>;

function startTimer() {
    clearInterval(timer);
    wait.value = 30;
    timer = setInterval(() => --wait.value <= 0 && clearInterval(timer), 1000);
}

function onInput(event: Event) {
    const field = event.target as HTMLInputElement;
    const digits = field.value.replace(/\D/g, '').slice(0, length.value);
    field.value = digits;
    code.value = digits;

    // Проверяем digits, а не code: модель обновится только после перерисовки.
    if (digits.length === length.value && !props.loading) {
        emit('submit');
    }
}

function resend() {
    code.value = '';
    startTimer();
    input.value?.focus();
    emit('resend');
}

onMounted(() => {
    startTimer();
    input.value?.focus();
});
onBeforeUnmount(() => clearInterval(timer));

// Следим за концом отправки, а не за текстом ошибки: при второй такой же ошибке текст не меняется.
watch(
    () => props.loading,
    (isLoading) => {
        if (isLoading || !props.error) {
            return;
        }

        code.value = '';
        input.value?.focus();

        // Код сгорел: просить подождать перед запросом нового незачем.
        if (props.error.includes('Запросите новый')) {
            clearInterval(timer);
            wait.value = 0;
        }
    },
    { flush: 'post' },
);
</script>

<template>
    <form class="space-y-5" @submit.prevent="emit('submit')">
        <p class="text-muted">
            Отправили код на <span class="whitespace-nowrap font-medium text-ink">{{ phone }}</span
            >.
            <button type="button" class="link" @click="emit('back')">Другой номер</button>
        </p>

        <FormField v-slot="field" label="Код из сообщения" :error="error">
            <input
                :id="field.id"
                ref="input"
                :value="code"
                class="control text-center !text-2xl tracking-[0.4em]"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                required
                :maxlength="length"
                :placeholder="'•'.repeat(length)"
                :aria-invalid="field.invalid"
                :aria-describedby="field.describedby"
                @input="onInput"
            />
        </FormField>

        <AppButton type="submit" class="w-full" :loading="loading">{{ action }}</AppButton>

        <p class="text-center text-sm text-muted">
            <template v-if="wait > 0">Отправить код ещё раз через {{ wait }} с</template>
            <button v-else type="button" class="link" @click="resend">Отправить код ещё раз</button>
        </p>
    </form>
</template>
