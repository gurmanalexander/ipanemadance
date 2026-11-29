<script setup lang="ts">
import { useUi } from '@/stores/ui'
import UiIcon from './UiIcon.vue'

const ui = useUi()
const ICON = { ok: 'check-circle', info: 'info', warn: 'alert', bad: 'alert' } as const
const COLOR = { ok: 'text-ok', info: 'text-sky', warn: 'text-warn', bad: 'text-bad' } as const
</script>

<template>
  <Teleport to="body">
    <div class="pointer-events-none fixed inset-x-0 bottom-0 z-[100] flex flex-col items-center gap-2 p-4 pb-[max(16px,env(safe-area-inset-bottom))] sm:inset-x-auto sm:right-0 sm:items-end sm:p-6" aria-live="polite">
      <TransitionGroup name="list">
        <div v-for="t in ui.toasts" :key="t.id" class="glass pointer-events-auto flex w-full max-w-[380px] items-start gap-3 rounded-2xl p-3.5 shadow-pop" role="status" @click="ui.dismiss(t.id)">
          <UiIcon :name="ICON[t.kind]" :class="COLOR[t.kind]" :size="20" class="mt-0.5" />
          <div class="min-w-0 flex-1">
            <div class="text-sm font-semibold">{{ t.title }}</div>
            <div v-if="t.text" class="mt-0.5 text-[13px] leading-snug text-muted">{{ t.text }}</div>
          </div>
        </div>
      </TransitionGroup>
    </div>
  </Teleport>
</template>
