<script setup lang="ts">
import { useCopy } from '@/lib/clipboard';
import AppButton from './AppButton.vue';
import AppIcon from './AppIcon.vue';

defineProps<{ link: string }>();
const { copied, copy } = useCopy();
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <a :href="link" target="_blank" class="link min-w-0 flex-1 basis-64 truncate" data-testid="public-link">{{ link.replace(/^https?:\/\//, '') }}</a>
        <div class="flex gap-2">
            <AppButton size="sm" @click="copy(link)">
                <AppIcon :name="copied ? 'check' : 'copy'" class="!size-4" />
                <span aria-live="polite">{{ copied ? 'Скопировано' : 'Скопировать' }}</span>
            </AppButton>
            <a :href="link" target="_blank" class="inline-flex min-h-10 items-center gap-2 rounded-control border border-field px-3 text-sm font-medium hover:border-ink">
                <AppIcon name="external" class="!size-4" /> Открыть
            </a>
        </div>
    </div>
</template>
