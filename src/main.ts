import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import { router } from './router'
import { useBilling } from './stores/billing'
import { useIntegrations } from './stores/integrations'
import './styles/main.css'

const app = createApp(App)
app.use(createPinia())
app.use(router)

// «Запуск сервера»: пересчёт статусов абонементов и возобновление незавершённых доставок вебхуков
useBilling().refreshStatuses()
useIntegrations().resume()

app.mount('#app')
