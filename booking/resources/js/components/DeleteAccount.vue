<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, useTemplateRef } from 'vue';
import ConfirmDialog from './ConfirmDialog.vue';

const dialog = useTemplateRef<InstanceType<typeof ConfirmDialog>>('dialog');
const deleting = ref(false);

const remove = () =>
    router.delete('/account', {
        onStart: () => (deleting.value = true),
        onFinish: () => {
            deleting.value = false;
            dialog.value?.close();
        },
    });
</script>

<template>
    <button type="button" class="py-2 text-sm text-muted underline decoration-field/50 underline-offset-3 hover:text-ink" @click="dialog?.open()">Удалить аккаунт</button>
    <ConfirmDialog ref="dialog" title="Удалить аккаунт?" confirm="Удалить" dismiss="Оставить" :loading="deleting" @confirm="remove">
        <slot />
    </ConfirmDialog>
</template>
