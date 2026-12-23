<script setup lang="ts">
// Заголовок страницы CRM: название, пояснение и слот действий справа.
defineProps<{ title: string; subtitle?: string }>()
</script>

<template>
  <div class="mb-4 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 md:mb-6">
    <div class="min-w-0">
      <h1 class="text-2xl font-bold sm:text-[28px]">{{ title }}</h1>
      <p v-if="subtitle" class="mt-2 hidden max-w-2xl text-sm text-muted md:block">{{ subtitle }}</p>
    </div>
    <div v-if="$slots.default" class="flex flex-wrap items-center gap-2"><slot /></div>
  </div>
</template>
