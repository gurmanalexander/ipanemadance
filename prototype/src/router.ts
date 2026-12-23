import { createRouter, createWebHashHistory } from 'vue-router'
import { useSession } from '@/stores/session'

declare module 'vue-router' {
  interface RouteMeta {
    area: 'public' | 'cabinet' | 'admin'
    title: string
  }
}

// Hash-режим: MVP работает на любом статик-хостинге и даже при открытии одного HTML-файла с диска.
export const router = createRouter({
  history: createWebHashHistory(),
  scrollBehavior(to, _from, saved) {
    if (saved) return saved
    if (to.hash) return { el: to.hash, top: 90, behavior: 'smooth' }
    return { top: 0 }
  },
  routes: [
    { path: '/', name: 'home', component: () => import('@/pages/public/HomePage.vue'), meta: { area: 'public', title: 'Студия танцев' } },
    { path: '/schedule', name: 'schedule', component: () => import('@/pages/public/SchedulePage.vue'), meta: { area: 'public', title: 'Расписание' } },
    { path: '/directions/:slug', name: 'direction', component: () => import('@/pages/public/DirectionPage.vue'), meta: { area: 'public', title: 'Направления' } },
    { path: '/teachers', name: 'teachers', component: () => import('@/pages/public/TeachersPage.vue'), meta: { area: 'public', title: 'Преподаватели' } },
    { path: '/prices', name: 'prices', component: () => import('@/pages/public/PricesPage.vue'), meta: { area: 'public', title: 'Абонементы' } },
    { path: '/rent', name: 'rent', component: () => import('@/pages/public/RentPage.vue'), meta: { area: 'public', title: 'Аренда залов' } },
    { path: '/cabinet', name: 'cabinet', component: () => import('@/pages/cabinet/CabinetPage.vue'), meta: { area: 'cabinet', title: 'Личный кабинет' } },
    { path: '/admin', name: 'admin', component: () => import('@/pages/admin/DashboardPage.vue'), meta: { area: 'admin', title: 'Обзор' } },
    { path: '/admin/leads', name: 'admin-leads', component: () => import('@/pages/admin/LeadsPage.vue'), meta: { area: 'admin', title: 'Заявки' } },
    { path: '/admin/clients', name: 'admin-clients', component: () => import('@/pages/admin/ClientsPage.vue'), meta: { area: 'admin', title: 'Клиенты' } },
    { path: '/admin/schedule', name: 'admin-schedule', component: () => import('@/pages/admin/AdminSchedulePage.vue'), meta: { area: 'admin', title: 'Расписание' } },
    { path: '/admin/halls', name: 'admin-halls', component: () => import('@/pages/admin/HallsPage.vue'), meta: { area: 'admin', title: 'Залы и аренда' } },
    { path: '/admin/integrations', name: 'admin-integrations', component: () => import('@/pages/admin/IntegrationsPage.vue'), meta: { area: 'admin', title: 'Интеграции' } },
    { path: '/admin/architecture', name: 'admin-architecture', component: () => import('@/pages/admin/ArchitecturePage.vue'), meta: { area: 'admin', title: 'Под капотом' } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

// Демо-авторизация: вход в раздел автоматически включает нужную роль.
router.beforeEach((to) => {
  const auth = useSession()
  if (to.meta.area === 'admin' && !auth.isAdmin) auth.loginAs('admin')
  if (to.meta.area === 'cabinet' && !auth.isClient) auth.loginAs('client')
})
router.afterEach((to) => {
  document.title = `${to.meta.title} — Ipanema Platform`
})
