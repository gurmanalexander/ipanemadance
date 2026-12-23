<script setup lang="ts">
import FormField from './FormField.vue';

defineProps<{ label: string; error?: string; hint?: string; optional?: boolean; autocomplete?: string; placeholder?: string; maxlength?: number; type?: string }>();

const model = defineModel<string | null>({ required: true });
</script>

<template>
    <FormField v-slot="field" :label="label" :error="error" :hint="hint" :optional="optional">
        <input
            :id="field.id"
            v-model="model"
            class="control"
            :type="type ?? 'text'"
            :required="!optional"
            :autocomplete="autocomplete"
            :placeholder="placeholder"
            :maxlength="maxlength"
            :aria-invalid="field.invalid"
            :aria-describedby="field.describedby"
        />
    </FormField>
</template>
