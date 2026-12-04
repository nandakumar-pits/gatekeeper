<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { get, query } from '../../api'
import type { AccessRequest, Application, Environment, UserRef } from '../../types'
import Alert from '../../components/Alert.vue'
import ActionDialog from '../../components/ActionDialog.vue'
import RequestTable from '../../components/RequestTable.vue'
import { useRequestActions } from '../../components/useRequestActions'

const route = useRoute()
const router = useRouter()

const statuses = ['pending', 'approved', 'overdue', 'rejected', 'closed', 'cancelled', 'expired']
const filterKeys = ['environment', 'application', 'user', 'approver', 'status', 'from', 'to', 'q', 'includeDeleted'] as const
type Filters = Record<(typeof filterKeys)[number], string>

const filters = reactive<Filters>(Object.fromEntries(filterKeys.map((k) => [k, typeof route.query[k] === 'string' ? route.query[k] : ''])) as Filters)
const page = ref(Number(route.query.page) || 1)
const perPage = 25

const environments = ref<Environment[]>([])
const applications = ref<Application[]>([])
const users = ref<UserRef[]>([])
const requests = ref<AccessRequest[]>([])
const total = ref(0)
const error = ref('')

async function load() {
  error.value = ''
  router.replace({ query: Object.fromEntries(Object.entries({ ...filters, page: page.value > 1 ? String(page.value) : '' }).filter(([, v]) => v)) })
  try {
    const data = await get<{ requests: AccessRequest[]; total: number }>('/api/admin/requests' + query({ ...filters, page: page.value, perPage }))
    requests.value = data.requests
    total.value = data.total
  } catch (e: any) {
    error.value = e.message
  }
}

function resetFilters() {
  filterKeys.forEach((k) => (filters[k] = ''))
}

const exportUrl = () => '/api/admin/requests/export' + query({ ...filters })
const isoExportUrl = () => '/api/admin/requests/export-iso' + query({ ...filters })

watch(filters, () => {
  page.value = 1
  load()
})
watch(page, load)

const actions = useRequestActions(() => load())

onMounted(async () => {
  const [envs, apps, us] = await Promise.all([
    get<{ environments: Environment[] }>('/api/admin/environments'),
    get<{ applications: Application[] }>('/api/admin/applications'),
    get<{ users: UserRef[] }>('/api/admin/users'),
  ])
  environments.value = envs.environments
  applications.value = apps.applications
  users.value = us.users
  load()
})
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h1 class="text-xl font-semibold text-slate-900">All requests</h1>
      <div class="flex flex-wrap gap-2">
        <a :href="exportUrl()" class="btn-secondary">Export CSV</a>
        <a :href="isoExportUrl()" class="btn-secondary" title="Access control register (Excel) for ISO/IEC 42001 evidence">Export ISO 42001 register</a>
      </div>
    </div>

    <div class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
      <div>
        <label class="label" for="f-env">Environment</label>
        <select id="f-env" v-model="filters.environment" class="input">
          <option value="">All</option>
          <option v-for="e in environments" :key="e.id" :value="String(e.id)">{{ e.name }}</option>
        </select>
      </div>
      <div>
        <label class="label" for="f-app">Application</label>
        <select id="f-app" v-model="filters.application" class="input">
          <option value="">All</option>
          <option v-for="a in applications" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
        </select>
      </div>
      <div>
        <label class="label" for="f-user">Requester</label>
        <select id="f-user" v-model="filters.user" class="input">
          <option value="">Anyone</option>
          <option v-for="u in users" :key="u.id" :value="String(u.id)">{{ u.name }}</option>
        </select>
      </div>
      <div>
        <label class="label" for="f-approver">Responsible</label>
        <select id="f-approver" v-model="filters.approver" class="input">
          <option value="">Anyone</option>
          <option v-for="u in users" :key="u.id" :value="String(u.id)">{{ u.name }}</option>
        </select>
      </div>
      <div>
        <label class="label" for="f-status">Status</label>
        <select id="f-status" v-model="filters.status" class="input capitalize">
          <option value="">All</option>
          <option v-for="s in statuses" :key="s" :value="s">{{ s }}</option>
        </select>
      </div>
      <div>
        <label class="label" for="f-from">Requested from</label>
        <input id="f-from" v-model="filters.from" type="date" class="input" />
      </div>
      <div>
        <label class="label" for="f-to">Requested to</label>
        <input id="f-to" v-model.lazy="filters.to" type="date" class="input" />
      </div>
      <div>
        <label class="label" for="f-q">Search</label>
        <input id="f-q" v-model.lazy="filters.q" type="search" placeholder="Name, email or reason" class="input" />
      </div>
      <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2 lg:col-span-4">
        <label class="flex items-center gap-2 text-sm text-slate-700">
          <input v-model="filters.includeDeleted" type="checkbox" true-value="1" false-value="" class="rounded border-slate-300" />
          Include deleted requests
        </label>
        <button class="btn-secondary" @click="resetFilters">Clear filters</button>
      </div>
    </div>

    <Alert v-if="error || actions.error.value">{{ error || actions.error.value }}</Alert>
    <RequestTable :requests="requests" :hide-actions="[]" empty="No requests match these filters." @action="actions.ask" />

    <div class="flex items-center justify-between text-sm text-slate-600">
      <span>{{ total }} request{{ total === 1 ? '' : 's' }}</span>
      <div class="flex items-center gap-2">
        <button class="btn-secondary" :disabled="page <= 1" @click="page--">Previous</button>
        <span>Page {{ page }} of {{ Math.max(1, Math.ceil(total / perPage)) }}</span>
        <button class="btn-secondary" :disabled="page * perPage >= total" @click="page++">Next</button>
      </div>
    </div>

    <ActionDialog
      :open="!!actions.pending.value"
      :title="actions.dialog.value?.title ?? ''"
      :confirm-label="actions.dialog.value?.confirm ?? ''"
      :danger="actions.dialog.value?.danger"
      :hint="actions.dialog.value?.hint"
      :busy="actions.busy.value"
      @confirm="actions.confirm"
      @cancel="actions.cancel"
    />
  </div>
</template>
