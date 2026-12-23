<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue'
import UiIcon from './UiIcon.vue'

// Модальное окно (по центру, на телефоне — шторка снизу) и боковая панель (side="right").
const props = withDefaults(defineProps<{ open: boolean; title?: string; subtitle?: string; size?: 'sm' | 'md' | 'lg' | 'xl'; side?: 'center' | 'right' }>(), { size: 'md', side: 'center' })
const emit = defineEmits<{ close: [] }>()

const WIDTH = { sm: '420px', md: '520px', lg: '680px', xl: '880px' }

function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape') emit('close')
}
watch(
  () => props.open,
  (open) => {
    if (open) document.addEventListener('keydown', onKey)
    else document.removeEventListener('keydown', onKey)
    document.documentElement.style.overflow = open ? 'hidden' : ''
  },
  { immediate: true },
)
onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKey)
  document.documentElement.style.overflow = ''
})
</script>

<template>
  <Teleport to="body">
    <Transition name="fade">
      <div v-if="open" class="fixed inset-0 z-[80] flex" :class="side === 'right' ? 'justify-end' : 'items-end justify-center sm:items-center sm:p-6'" role="dialog" aria-modal="true" :aria-label="title">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="emit('close')" />
        <div
          class="relative flex w-full flex-col bg-surface shadow-pop animate-pop"
          :class="side === 'right' ? 'h-full border-l border-line' : 'max-h-[92dvh] rounded-t-[28px] border border-line sm:rounded-[28px]'"
          :style="{ maxWidth: WIDTH[size] }"
        >
          <header class="flex items-start gap-3 px-5 pt-5 pb-3 sm:px-6 sm:pt-6">
            <div class="min-w-0 flex-1">
              <slot name="header">
                <h3 class="text-lg font-bold sm:text-xl">{{ title }}</h3>
                <p v-if="subtitle" class="mt-1.5 text-sm text-muted">{{ subtitle }}</p>
              </slot>
            </div>
            <button class="btn btn-ghost btn-icon btn-sm -mr-1.5 -mt-1 text-muted" aria-label="Закрыть" @click="emit('close')"><UiIcon name="x" /></button>
          </header>
          <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-5 sm:px-6 sm:pb-6">
            <slot />
          </div>
          <footer v-if="$slots.footer" class="flex flex-wrap items-center justify-end gap-2 border-t border-line px-5 py-4 pb-[max(16px,env(safe-area-inset-bottom))] sm:px-6">
            <slot name="footer" />
          </footer>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
