<script setup lang="ts">
import { nextTick } from 'vue';
import FormField from './FormField.vue';

defineProps<{ error?: string; hint?: string }>();

const model = defineModel<string>({ required: true });

/** «89001234567», «9001234567» и «+7 900…» становятся «+7 900 123-45-67». Остальные страны — как ввели. */
function format(raw: string) {
    let digits = raw.replace(/\D/g, '');

    if (!digits) {
        return raw.trim().startsWith('+') ? '+' : '';
    }

    if (!raw.trim().startsWith('+')) {
        digits = digits.startsWith('8') ? `7${digits.slice(1)}` : digits.startsWith('7') ? digits : `7${digits}`;
    }

    if (!digits.startsWith('7')) {
        return `+${digits.slice(0, 15)}`;
    }

    const [, code, a, b, c] = /^7(\d{0,3})(\d{0,3})(\d{0,2})(\d{0,2})/.exec(digits) ?? [];

    return `+7${code ? ` ${code}` : ''}${a ? ` ${a}` : ''}${b ? `-${b}` : ''}${c ? `-${c}` : ''}`;
}

async function onInput(event: Event) {
    const input = event.target as HTMLInputElement;
    const atEnd = input.selectionStart === input.value.length;
    const digitsBefore = input.value.slice(0, input.selectionStart ?? 0).replace(/\D/g, '').length;

    model.value = format(input.value);
    await nextTick();
    input.value = model.value;

    // Правка в середине номера не должна отбрасывать курсор в конец.
    if (!atEnd) {
        let position = 0;

        for (let seen = 0; position < model.value.length && seen < digitsBefore; position++) {
            seen += /\d/.test(model.value.charAt(position)) ? 1 : 0;
        }

        input.setSelectionRange(position, position);
    }
}
</script>

<template>
    <FormField v-slot="field" label="Телефон" :error="error" :hint="hint">
        <input
            :id="field.id"
            :value="model"
            class="control"
            type="tel"
            inputmode="tel"
            autocomplete="tel"
            placeholder="+7 900 000-00-00"
            required
            :aria-invalid="field.invalid"
            :aria-describedby="field.describedby"
            @input="onInput"
        />
    </FormField>
</template>
