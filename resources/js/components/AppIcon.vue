<script setup lang="ts">
const paths = {
    check: 'm5 12.5 4.5 4.5L19 7.5',
    copy: 'M9 9h10v10H9zM5 15V5h10',
    external: 'M14 5h5v5M19 5l-8 8M10 5H5v14h14v-5',
    plus: 'M12 5v14M5 12h14',
    trash: 'M5 7h14M10 7V5h4v2M7 7l1 12h8l1-12M10.5 11v4.5M13.5 11v4.5',
    close: 'm6 6 12 12M18 6 6 18',
    back: 'M19 12H5m6-6-6 6 6 6',
    logout: 'M14 5H5v14h9M10 12h10m-4-4 4 4-4 4',
    eye: 'M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12ZM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
    clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM12 7.5V12l3 2',
    warning: 'M12 9v4m0 3v.5M12 3.5 2.5 20h19L12 3.5Z',
    chevron: 'm7 10 5 5 5-5',
} as const;

defineProps<{ name: keyof typeof paths }>();
</script>

<template>
    <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path :d="paths[name]" />
    </svg>
</template>
