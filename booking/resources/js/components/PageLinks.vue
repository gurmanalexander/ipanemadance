<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ current: number; last: number; query?: Record<string, string> }>();
</script>

<template>
    <nav v-if="last > 1" class="mt-6 flex items-center justify-between text-muted" aria-label="Страницы">
        <Link v-if="current > 1" :data="{ ...query, page: current - 1 }" href="" class="link">← Предыдущие</Link>
        <span v-else />
        <span class="text-sm">{{ current }} из {{ last }}</span>
        <Link v-if="current < last" :data="{ ...query, page: current + 1 }" href="" class="link">Следующие →</Link>
        <span v-else />
    </nav>
</template>
