import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from './stores/auth'
import { setUnauthorizedHandler } from './api'

export const router = createRouter({
  history: createWebHistory('/'),
  routes: [
    { path: '/login', name: 'login', component: () => import('./views/LoginView.vue'), meta: { public: true } },
    { path: '/', redirect: '/requests/new' },
    { path: '/requests/new', name: 'request-new', component: () => import('./views/RequestAccessView.vue') },
    { path: '/requests/mine', name: 'my-requests', component: () => import('./views/MyRequestsView.vue') },
    { path: '/approvals', name: 'my-approvals', component: () => import('./views/MyApprovalsView.vue') },
    { path: '/requests/:id(\\d+)', name: 'request', component: () => import('./views/RequestDetailView.vue'), props: (r) => ({ id: Number(r.params.id) }) },
    { path: '/admin/requests', name: 'admin-requests', component: () => import('./views/admin/AllRequestsView.vue'), meta: { admin: true } },
    { path: '/admin/matrix', name: 'admin-matrix', component: () => import('./views/admin/MatrixView.vue'), meta: { admin: true } },
    { path: '/admin/users', name: 'admin-users', component: () => import('./views/admin/UsersView.vue'), meta: { admin: true } },
    { path: '/admin/environments', name: 'admin-environments', component: () => import('./views/admin/EnvironmentsView.vue'), meta: { admin: true } },
    { path: '/admin/applications', name: 'admin-applications', component: () => import('./views/admin/ApplicationsView.vue'), meta: { admin: true } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuth()
  await auth.load()

  if (!to.meta.public && !auth.user) {
    // Links in emails land here first, then come back after login.
    return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} }
  }
  if (to.name === 'login' && auth.user) {
    return '/'
  }
  if (to.meta.admin && !auth.isAdmin) {
    return '/'
  }
})

setUnauthorizedHandler(() => {
  const auth = useAuth()
  auth.user = null
  const current = router.currentRoute.value
  if (current.name !== 'login') {
    router.push({ name: 'login', query: { redirect: current.fullPath } })
  }
})
