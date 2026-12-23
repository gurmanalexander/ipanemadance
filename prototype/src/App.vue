<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import CheckoutModal from '@/components/CheckoutModal.vue'
import DemoBar from '@/components/DemoBar.vue'
import TrialModal from '@/components/TrialModal.vue'
import UiToasts from '@/components/UiToasts.vue'
import AdminLayout from '@/layouts/AdminLayout.vue'
import PublicLayout from '@/layouts/PublicLayout.vue'

const route = useRoute()
const layout = computed(() => (route.meta.area === 'admin' ? AdminLayout : PublicLayout))
</script>

<template>
  <DemoBar />
  <component :is="layout">
    <RouterView v-slot="{ Component }">
      <Transition name="page" mode="out-in">
        <component :is="Component" :key="route.path" />
      </Transition>
    </RouterView>
  </component>
  <TrialModal />
  <CheckoutModal />
  <UiToasts />
</template>
