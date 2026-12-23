<script setup lang="ts">
import { useTemplateRef } from 'vue';
import AppButton from './AppButton.vue';

withDefaults(defineProps<{ title: string; confirm: string; dismiss?: string; loading?: boolean }>(), { dismiss: 'Не отменять' });
const emit = defineEmits<{ confirm: [] }>();

const dialog = useTemplateRef<HTMLDialogElement>('dialog');

defineExpose({ open: () => dialog.value?.showModal(), close: () => dialog.value?.close() });
</script>

<template>
    <dialog ref="dialog" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-card p-6 text-ink" aria-labelledby="dialog-title" @click.self="dialog?.close()">
        <h2 id="dialog-title" class="text-xl font-semibold">{{ title }}</h2>
        <div class="mt-2 text-muted"><slot /></div>
        <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <AppButton variant="secondary" @click="dialog?.close()">{{ dismiss }}</AppButton>
            <AppButton variant="danger" :loading="loading" @click="emit('confirm')">{{ confirm }}</AppButton>
        </div>
    </dialog>
</template>
