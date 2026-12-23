<script setup lang="ts">
import { useId } from 'vue';

defineProps<{ label: string; error?: string; hint?: string; optional?: boolean }>();

const id = useId();
</script>

<template>
    <div>
        <label :for="id" class="mb-1.5 block text-sm font-medium">
            {{ label }} <span v-if="optional" class="font-normal text-muted">— необязательно</span>
        </label>
        <slot :id="id" :invalid="Boolean(error)" :describedby="error || hint ? `${id}-note` : undefined" />
        <p v-if="error" :id="`${id}-note`" class="mt-1.5 text-sm text-danger" role="alert">{{ error }}</p>
        <p v-else-if="hint" :id="`${id}-note`" class="mt-1.5 text-sm text-muted">{{ hint }}</p>
    </div>
</template>
