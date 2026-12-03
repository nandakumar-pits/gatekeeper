<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from './stores/auth'

const auth = useAuth()
const route = useRoute()
const router = useRouter()

const showNav = computed(() => auth.user && route.name !== 'login')

const userTabs = [
  { to: '/requests/new', label: 'Request access' },
  { to: '/requests/mine', label: 'My requests' },
  { to: '/approvals', label: 'My approvals' },
]
const adminTabs = [
  { to: '/admin/requests', label: 'All requests' },
  { to: '/admin/matrix', label: 'Responsible people' },
  { to: '/admin/users', label: 'Users' },
  { to: '/admin/environments', label: 'Environments' },
  { to: '/admin/applications', label: 'Applications' },
]

async function logout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="min-h-screen">
    <header v-if="showNav" class="bg-ink-900 shadow-sm">
      <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3">
        <RouterLink to="/" class="flex items-center gap-2 text-lg font-bold tracking-tight text-accent-400 hover:text-accent-300">
          <svg aria-hidden="true" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6l7-3z" />
            <circle cx="12" cy="11" r="2" />
            <path d="M12 13v3" />
          </svg>
          GateKeeper
        </RouterLink>
        <nav class="flex flex-wrap gap-1">
          <RouterLink v-for="t in userTabs" :key="t.to" :to="t.to" class="rounded-md px-3 py-1.5 text-sm text-slate-300 hover:bg-ink-800 hover:text-white" active-class="!bg-brand-700 !text-white font-medium">{{ t.label }}</RouterLink>
        </nav>
        <nav v-if="auth.isAdmin" class="flex flex-wrap gap-1 border-l border-slate-700 pl-4">
          <span class="self-center pr-1 text-xs font-semibold tracking-wide text-slate-500 uppercase">Admin</span>
          <RouterLink v-for="t in adminTabs" :key="t.to" :to="t.to" class="rounded-md px-3 py-1.5 text-sm text-slate-300 hover:bg-ink-800 hover:text-white" active-class="!bg-brand-700 !text-white font-medium">{{ t.label }}</RouterLink>
        </nav>
        <div class="ml-auto flex items-center gap-3 text-sm text-slate-300">
          <span :title="auth.user?.email">{{ auth.user?.name }}</span>
          <button class="btn border border-slate-600 text-slate-200 hover:bg-ink-800 hover:text-white" @click="logout">Log out</button>
        </div>
      </div>
    </header>
    <main class="mx-auto max-w-7xl px-4 py-6">
      <RouterView />
    </main>
  </div>
</template>
