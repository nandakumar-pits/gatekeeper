<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { get, post } from '../api'
import type { AccessRequest, CatalogEnvironment } from '../types'
import Alert from '../components/Alert.vue'

const router = useRouter()
const catalog = ref<CatalogEnvironment[]>([])
const loading = ref(true)
const environmentId = ref<number | null>(null)
const applicationId = ref<number | null>(null)
const endDate = ref('')
const description = ref('')
const busy = ref(false)
const error = ref('')

const today = new Date()
const minDate = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`

const applications = computed(() => catalog.value.find((e) => e.id === environmentId.value)?.applications ?? [])
const selectedApp = computed(() => applications.value.find((a) => a.id === applicationId.value))

watch(environmentId, () => {
  if (!applications.value.some((a) => a.id === applicationId.value)) applicationId.value = null
})

onMounted(async () => {
  try {
    catalog.value = (await get<{ environments: CatalogEnvironment[] }>('/api/catalog')).environments
  } catch (e: any) {
    error.value = e.message
  } finally {
    loading.value = false
  }
})

async function submit() {
  error.value = ''
  busy.value = true
  try {
    const res = await post<{ request: AccessRequest }>('/api/requests', {
      environmentId: environmentId.value,
      applicationId: applicationId.value,
      endDate: endDate.value,
      description: description.value,
    })
    router.push(`/requests/${res.request.id}`)
  } catch (e: any) {
    error.value = e.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="max-w-2xl">
    <h1 class="mb-1 text-xl font-semibold text-slate-900">Request access</h1>
    <p class="mb-5 text-sm text-slate-600">The responsible person gets an email and decides. Access ends on the date you choose.</p>

    <Alert v-if="!loading && catalog.length === 0" kind="info">No access can be requested yet: an admin has to add environments and applications and assign a responsible person to each one.</Alert>

    <form v-else class="card space-y-4 p-6" @submit.prevent="submit">
      <Alert v-if="error">{{ error }}</Alert>
      <div class="grid gap-4 sm:grid-cols-2">
        <div>
          <label class="label" for="env">Environment</label>
          <select id="env" v-model="environmentId" required class="input">
            <option :value="null" disabled>Choose…</option>
            <option v-for="e in catalog" :key="e.id" :value="e.id">{{ e.name }}</option>
          </select>
        </div>
        <div>
          <label class="label" for="app">Application</label>
          <select id="app" v-model="applicationId" required class="input" :disabled="!environmentId">
            <option :value="null" disabled>Choose…</option>
            <option v-for="a in applications" :key="a.id" :value="a.id">{{ a.name }}</option>
          </select>
        </div>
      </div>
      <p v-if="selectedApp" class="text-sm text-slate-600">
        Responsible person: <span class="font-medium text-slate-900">{{ selectedApp.approver.name }}</span>
        <span v-if="selectedApp.description"> · {{ selectedApp.description }}</span>
      </p>
      <div>
        <label class="label" for="end">Needed until (last day)</label>
        <input id="end" v-model="endDate" type="date" :min="minDate" required class="input sm:w-56" />
      </div>
      <div>
        <label class="label" for="desc">Why do you need it?</label>
        <textarea id="desc" v-model="description" rows="4" maxlength="2000" required class="input" placeholder="Ticket, task and what you need to do"></textarea>
      </div>
      <div class="flex justify-end">
        <button class="btn-primary" :disabled="busy">Send request</button>
      </div>
    </form>
  </div>
</template>
