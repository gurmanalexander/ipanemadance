<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

withDefaults(
    defineProps<{
        variant?: 'primary' | 'secondary' | 'danger' | 'ghost';
        size?: 'md' | 'sm';
        type?: 'button' | 'submit';
        href?: string;
        loading?: boolean;
        disabled?: boolean;
    }>(),
    { variant: 'primary', size: 'md', type: 'button' },
);

const variants = {
    primary: 'bg-accent text-white hover:bg-accent-dark',
    secondary: 'bg-white text-ink border border-field hover:border-ink',
    danger: 'bg-danger text-white hover:brightness-90',
    ghost: 'text-muted hover:text-ink hover:bg-ink/5',
};
</script>

<template>
    <component
        :is="href ? Link : 'button'"
        :href="href"
        :type="href ? undefined : type"
        :disabled="href ? undefined : disabled || loading"
        :aria-busy="loading || undefined"
        class="inline-flex items-center justify-center gap-2 rounded-control font-medium transition disabled:opacity-60"
        :class="[variants[variant], size === 'sm' ? 'min-h-10 px-3 text-sm' : 'min-h-12 px-5']"
    >
        <span v-if="loading" class="size-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true" />
        <slot />
    </component>
</template>
