import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
import { db } from '@/api/db'
import { DEMO_CLIENT_ID } from '@/api/seed'

export type Role = 'guest' | 'client' | 'admin'

function readRole(): Role {
  try {
    const r = localStorage.getItem('ipanema-role')
    if (r === 'client' || r === 'admin' || r === 'guest') return r
  } catch {
    /* ignore */
  }
  return 'guest'
}

/** Демо-авторизация: вместо логина — переключатель ролей. На бэкенде это Sanctum-сессии + RBAC. */
export const useSession = defineStore('session', () => {
  const role = ref<Role>(readRole())
  watch(role, (r) => {
    try {
      localStorage.setItem('ipanema-role', r)
    } catch {
      /* ignore */
    }
  })
  const clientId = computed(() => (role.value === 'client' ? DEMO_CLIENT_ID : null))
  const me = computed(() => (clientId.value ? (db.clients.find((c) => c.id === clientId.value) ?? null) : null))
  const isClient = computed(() => role.value === 'client')
  const isAdmin = computed(() => role.value === 'admin')
  function loginAs(r: Role) {
    role.value = r
  }
  return { role, clientId, me, isClient, isAdmin, loginAs }
})
