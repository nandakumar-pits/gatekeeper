<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { get, put } from '../../api'
import type { Application, Environment, UserRef } from '../../types'
import Alert from '../../components/Alert.vue'
import PersonPicker from '../../components/PersonPicker.vue'

interface Assignment { environmentId: number; applicationId: number; user: UserRef }
interface OpenCount { environmentId: number; applicationId: number; count: number }
interface Row { env: Environment; app: Application; userId: number | null; open: number }

const route = useRoute()
const router = useRouter()

const environments = ref<Environment[]>([])
const applications = ref<Application[]>([])
const users = ref<UserRef[]>([])
const assigned = ref<Record<string, number | null>>({})
const openCounts = ref<Record<string, number>>({})
const loaded = ref(false)
const error = ref('')
const saved = ref('')
const saving = ref<string | null>(null)

const key = (envId: number, appId: number) => `${envId}:${appId}`
const userById = computed(() => new Map(users.value.map((u) => [u.id, u])))

// View and selected environment live in the URL, so a reload or a shared link keeps them.
const view = computed<'environment' | 'person'>({
  get: () => (route.query.view === 'person' ? 'person' : 'environment'),
  set: (v) => router.replace({ query: { ...route.query, view: v === 'person' ? 'person' : undefined } }),
})
const selectedEnvId = computed<number | null>({
  get: () => {
    const id = Number(route.query.env)
    return environments.value.some((e) => e.id === id) ? id : (environments.value.find((e) => e.isActive) ?? environments.value[0])?.id ?? null
  },
  set: (id) => router.replace({ query: { ...route.query, env: id === null ? undefined : String(id) } }),
})

async function load() {
  const data = await get<{ environments: Environment[]; applications: Application[]; users: UserRef[]; assignments: Assignment[]; openRequests: OpenCount[] }>('/api/admin/responsibilities')
  environments.value = data.environments
  applications.value = data.applications
  users.value = data.users
  assigned.value = Object.fromEntries(data.assignments.map((a) => [key(a.environmentId, a.applicationId), a.user.id]))
  openCounts.value = Object.fromEntries(data.openRequests.map((o) => [key(o.environmentId, o.applicationId), o.count]))
  loaded.value = true
}

async function assign(env: Environment, app: Application, userId: number | null) {
  const k = key(env.id, app.id)
  error.value = ''
  saved.value = ''
  saving.value = k
  try {
    await put('/api/admin/responsibilities', { environmentId: env.id, applicationId: app.id, userId })
    assigned.value[k] = userId
    const name = userId === null ? 'nobody' : userById.value.get(userId)?.name
    const moved = openCounts.value[k] ? ` ${openCounts.value[k]} open request(s) moved to them.` : ''
    saved.value = `${app.name} on ${env.name}: ${name}.${userId === null ? '' : moved}`
  } catch (e: any) {
    error.value = e.message
  } finally {
    saving.value = null
  }
}

/** Takes the responsible person off a combination, after a confirmation. Not possible while requests are open. */
function remove(r: Row) {
  const name = r.userId === null ? '' : userById.value.get(r.userId)?.name ?? 'this person'
  if (!confirm(`Remove ${name} as responsible for ${r.app.name} on ${r.env.name}? Nobody can request this access until someone is assigned again.`)) return
  assign(r.env, r.app, null)
}

const removeTitle = (r: Row) =>
  r.open ? `${r.open} open request(s): assign someone else instead, so they move to that person.` : 'Remove the responsible person'

function row(env: Environment, app: Application): Row {
  const k = key(env.id, app.id)
  return { env, app, userId: assigned.value[k] ?? null, open: openCounts.value[k] ?? 0 }
}

/* ---------- By environment ---------- */

const envSearch = ref('')
const onlyUnassigned = ref(false)

// An application with no environments chosen exists in all of them.
const appliesTo = (app: Application, env: Environment) => app.environmentIds.length === 0 || app.environmentIds.includes(env.id)

function coverage(env: Environment) {
  const apps = applications.value.filter((a) => a.isActive && appliesTo(a, env))
  const done = apps.filter((a) => assigned.value[key(env.id, a.id)]).length
  return { done, total: apps.length }
}

const envList = computed(() => {
  const q = envSearch.value.trim().toLowerCase()
  return environments.value
    .filter((e) => q === '' || e.name.toLowerCase().includes(q))
    .sort((a, b) => Number(b.isActive) - Number(a.isActive))
})

const selectedEnv = computed(() => environments.value.find((e) => e.id === selectedEnvId.value) ?? null)

const envRows = computed<Row[]>(() => {
  const env = selectedEnv.value
  if (!env) return []
  return applications.value
    .filter((app) => appliesTo(app, env))
    .map((app) => row(env, app))
    .filter((r) => !onlyUnassigned.value || r.userId === null)
    .sort((a, b) => Number(b.app.isActive) - Number(a.app.isActive))
})

/* ---------- By person ---------- */

const personFilter = ref<string>('') // '' = everyone, or a user id
const personSearch = ref('')

interface Group { user: UserRef; rows: Row[] }

const groups = computed<Group[]>(() => {
  const q = personSearch.value.trim().toLowerCase()
  const matches = (r: Row) => q === '' || r.env.name.toLowerCase().includes(q) || r.app.name.toLowerCase().includes(q)
  const byUser = new Map<number, Row[]>()

  for (const env of environments.value) {
    for (const app of applications.value) {
      if (!appliesTo(app, env)) continue
      const r = row(env, app)
      if (r.userId !== null && matches(r)) byUser.set(r.userId, [...(byUser.get(r.userId) ?? []), r])
    }
  }

  return [...byUser.entries()]
    .filter(([id]) => personFilter.value === '' || id === Number(personFilter.value))
    .flatMap(([id, rows]) => {
      const user = userById.value.get(id)
      return user ? [{ user, rows }] : []
    })
    .sort((a, b) => a.user.name.localeCompare(b.user.name))
})

const responsiblePeople = computed(() => {
  const ids = new Set(Object.values(assigned.value).filter((id): id is number => id !== null))
  return users.value.filter((u) => ids.has(u.id)).sort((a, b) => a.name.localeCompare(b.name))
})

const totalOpen = (rows: Row[]) => rows.reduce((sum, r) => sum + r.open, 0)

watch(view, () => {
  error.value = ''
  saved.value = ''
})

onMounted(load)
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Responsible people</h1>
        <p class="text-sm text-slate-600">One person per environment and application. They approve requests and close them when the access ends. Combinations without anyone cannot be requested.</p>
      </div>
      <div class="inline-flex rounded-md border border-slate-300 bg-white p-0.5 text-sm" role="tablist">
        <button
          v-for="tab in [{ id: 'environment', label: 'By environment' }, { id: 'person', label: 'By person' }] as const"
          :key="tab.id"
          type="button"
          role="tab"
          :aria-selected="view === tab.id"
          class="cursor-pointer rounded px-3 py-1 font-medium"
          :class="view === tab.id ? 'bg-brand-700 text-white' : 'text-slate-700 hover:bg-slate-50'"
          @click="view = tab.id"
        >
          {{ tab.label }}
        </button>
      </div>
    </div>

    <Alert v-if="error">{{ error }}</Alert>
    <Alert v-if="saved" kind="success">{{ saved }}</Alert>
    <Alert v-if="loaded && (environments.length === 0 || applications.length === 0)" kind="info">Add environments and applications first.</Alert>

    <!-- By environment: pick one environment, assign people to its applications. -->
    <div v-else-if="loaded && view === 'environment'" class="grid gap-4 md:grid-cols-[15rem_1fr]">
      <nav class="card self-start p-2" aria-label="Environments">
        <input v-model="envSearch" class="input mb-2" placeholder="Find environment…" aria-label="Find environment" />
        <ul class="max-h-[70vh] space-y-0.5 overflow-auto">
          <li v-for="env in envList" :key="env.id">
            <button
              type="button"
              class="flex w-full cursor-pointer items-center justify-between gap-2 rounded px-2 py-1.5 text-left text-sm"
              :class="[env.id === selectedEnvId ? 'bg-brand-50 font-medium text-brand-800' : 'text-slate-700 hover:bg-slate-50', { 'opacity-50': !env.isActive }]"
              :aria-current="env.id === selectedEnvId ? 'true' : undefined"
              @click="selectedEnvId = env.id"
            >
              <span class="truncate">{{ env.name }}<span v-if="!env.isActive" class="text-xs"> (inactive)</span></span>
              <span
                class="shrink-0 rounded-full px-1.5 text-xs"
                :class="env.isActive && coverage(env).done < coverage(env).total ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600'"
                :title="`${coverage(env).done} of ${coverage(env).total} active applications have a responsible person`"
              >
                {{ coverage(env).done }}/{{ coverage(env).total }}
              </span>
            </button>
          </li>
          <li v-if="envList.length === 0" class="px-2 py-1.5 text-sm text-slate-500">No environment matches.</li>
        </ul>
      </nav>

      <section v-if="selectedEnv" class="card">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3">
          <h2 class="font-semibold text-slate-900">
            {{ selectedEnv.name }}
            <span v-if="!selectedEnv.isActive" class="text-sm font-normal text-slate-500">(inactive)</span>
          </h2>
          <label class="flex items-center gap-2 text-sm text-slate-700">
            <input v-model="onlyUnassigned" type="checkbox" class="rounded border-slate-300" />
            Only without a responsible person
          </label>
        </div>
        <table class="min-w-full divide-y divide-slate-200">
          <thead class="bg-slate-50">
            <tr>
              <th class="th">Application</th>
              <th class="th">Responsible</th>
              <th class="th text-right">Open requests</th>
              <th class="th"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="r in envRows" :key="r.app.id" :class="{ 'opacity-50': !r.app.isActive }">
              <td class="td font-medium text-slate-900">
                {{ r.app.name }}<span v-if="!r.app.isActive" class="text-xs font-normal"> (inactive)</span>
              </td>
              <td class="td">
                <PersonPicker
                  :users="users"
                  :model-value="r.userId"
                  :disabled="saving === key(r.env.id, r.app.id)"
                  :label="`Responsible for ${r.app.name} on ${r.env.name}`"
                  @change="assign(r.env, r.app, $event)"
                />
              </td>
              <td class="td text-right">{{ r.open || '–' }}</td>
              <td class="td text-right">
                <button
                  v-if="r.userId !== null"
                  type="button"
                  class="btn-secondary text-red-700"
                  :disabled="r.open > 0 || saving === key(r.env.id, r.app.id)"
                  :title="removeTitle(r)"
                  @click="remove(r)"
                >
                  Remove
                </button>
              </td>
            </tr>
            <tr v-if="envRows.length === 0">
              <td colspan="4" class="td text-center text-slate-500">Every application in {{ selectedEnv.name }} has a responsible person.</td>
            </tr>
          </tbody>
        </table>
      </section>
    </div>

    <!-- By person: who is responsible for what; responsibilities can be removed here, assigned in the By environment tab. -->
    <div v-else-if="loaded" class="space-y-3">
      <div class="card grid gap-3 p-4 sm:grid-cols-2">
        <div>
          <label class="label" for="p-person">Person</label>
          <select id="p-person" v-model="personFilter" class="input">
            <option value="">Everyone</option>
            <option v-for="u in responsiblePeople" :key="u.id" :value="String(u.id)">{{ u.name }}{{ u.isActive ? '' : ' (inactive)' }}</option>
          </select>
        </div>
        <div>
          <label class="label" for="p-search">Environment or application</label>
          <input id="p-search" v-model="personSearch" class="input" placeholder="e.g. production, GitHub" />
        </div>
      </div>

      <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200">
          <thead class="bg-slate-50">
            <tr>
              <th class="th">Environment</th>
              <th class="th">Application</th>
              <th class="th text-right">Open requests</th>
              <th class="th"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody v-for="g in groups" :key="g.user.id" class="divide-y divide-slate-100">
            <tr class="bg-slate-50/70">
              <th colspan="4" scope="rowgroup" class="px-3 py-2 text-left text-sm">
                <span class="font-semibold text-slate-900">{{ g.user.name }}</span>
                <span class="text-slate-500"> · {{ g.user.email }}</span>
                <span v-if="!g.user.isActive" class="ml-2 rounded bg-red-100 px-1.5 text-xs text-red-700">inactive: reassign</span>
                <span class="ml-2 text-xs font-normal text-slate-500">
                  {{ g.rows.length }} combination{{ g.rows.length === 1 ? '' : 's' }}<template v-if="totalOpen(g.rows)">, {{ totalOpen(g.rows) }} open request{{ totalOpen(g.rows) === 1 ? '' : 's' }}</template>
                </span>
              </th>
            </tr>
            <tr v-for="r in g.rows" :key="key(r.env.id, r.app.id)">
              <td class="td" :class="{ 'opacity-50': !r.env.isActive }">{{ r.env.name }}<span v-if="!r.env.isActive" class="text-xs"> (inactive)</span></td>
              <td class="td" :class="{ 'opacity-50': !r.app.isActive }">{{ r.app.name }}<span v-if="!r.app.isActive" class="text-xs"> (inactive)</span></td>
              <td class="td text-right">{{ r.open || '–' }}</td>
              <td class="td w-px text-right">
                <button
                  type="button"
                  class="btn-secondary text-red-700"
                  :disabled="r.open > 0 || saving === key(r.env.id, r.app.id)"
                  :title="removeTitle(r)"
                  @click="remove(r)"
                >
                  Remove
                </button>
              </td>
            </tr>
          </tbody>
          <tbody v-if="groups.length === 0">
            <tr><td colspan="4" class="td text-center text-slate-500">Nothing matches these filters.</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
