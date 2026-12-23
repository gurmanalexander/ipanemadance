<script setup lang="ts">
import { localNotice } from '@/lib/notice';
import type { Shared } from '@/lib/types';
import { usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AppIcon from './AppIcon.vue';

const page = usePage<Shared>();
const notice = ref<{ type: 'success' | 'error'; text: string } | null>(null);
let timer: ReturnType<typeof setTimeout>;

function show(type: 'success' | 'error', text: string) {
    notice.value = { type, text };
    clearTimeout(timer);
    timer = setTimeout(() => (notice.value = null), 6000);
}

watch(localNotice, (text) => {
    if (text) {
        show('error', text);
        localNotice.value = null;
    }
});

watch(
    () => page.props.notice,
    (shared) => {
        const { success, error } = shared ?? {};

        if (error || success) {
            show(error ? 'error' : 'success', error ?? success ?? '');
        }
    },
    { immediate: true },
);
</script>

<template>
    <div class="pointer-events-none fixed inset-x-4 top-4 z-50 flex justify-center" role="status" aria-live="polite">
        <Transition enter-from-class="-translate-y-2 opacity-0" enter-active-class="transition" leave-active-class="transition" leave-to-class="opacity-0">
            <div v-if="notice" class="pointer-events-auto flex max-w-md items-start gap-3 rounded-control bg-ink py-3 pr-2 pl-4 text-white shadow-lg">
                <AppIcon :name="notice.type === 'error' ? 'warning' : 'check'" class="mt-0.5" :class="notice.type === 'error' ? 'text-[#ff9d92]' : 'text-[#6fd6b0]'" />
                <span>{{ notice.text }}</span>
                <button type="button" class="rounded p-1 text-white/70 hover:text-white" aria-label="Закрыть" @click="notice = null">
                    <AppIcon name="close" class="!size-4" />
                </button>
            </div>
        </Transition>
    </div>
</template>
