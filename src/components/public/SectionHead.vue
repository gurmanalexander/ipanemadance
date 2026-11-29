<script setup lang="ts">
// Заголовок секции лендинга: надзаголовок, заголовок, пояснение и слот для ссылки справа.
defineProps<{ eyebrow?: string; title: string; text?: string }>()
</script>

<template>
  <div class="mb-7 flex flex-wrap items-end justify-between gap-x-8 gap-y-4 md:mb-10">
    <div class="min-w-0 max-w-2xl">
      <p v-if="eyebrow" class="eyebrow">{{ eyebrow }}</p>
      <h2 class="mt-3 text-[26px] font-extrabold sm:text-4xl">{{ title }}</h2>
      <p v-if="text" class="mt-3 text-[15px] text-muted sm:text-base">{{ text }}</p>
    </div>
    <div v-if="$slots.default" class="shrink-0"><slot /></div>
  </div>
</template>
