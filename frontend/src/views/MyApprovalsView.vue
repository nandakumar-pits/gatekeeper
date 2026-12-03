<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { get } from '../api'
import type { AccessRequest } from '../types'
import Alert from '../components/Alert.vue'
import ActionDialog from '../components/ActionDialog.vue'
import RequestTable from '../components/RequestTable.vue'
import { useRequestActions } from '../components/useRequestActions'

const requests = ref<AccessRequest[]>([])
const error = ref('')

const toDecide = computed(() => requests.value.filter((r) => r.status === 'pending'))
const active = computed(() =>
  requests.value.filter((r) => r.status === 'approved').sort((a, b) => Number(b.overdue) - Number(a.overdue) || a.endDate.localeCompare(b.endDate)),
)
const history = computed(() => requests.value.filter((r) => r.status !== 'pending' && r.status !== 'approved'))
const overdueCount = computed(() => active.value.filter((r) => r.overdue).length)

async function load() {
  try {
    requests.value = (await get<{ requests: AccessRequest[] }>('/api/approvals')).requests
  } catch (e: any) {
    error.value = e.message
  }
}

const actions = useRequestActions(() => load())
onMounted(load)
</script>

<template>
  <div class="space-y-6">
    <h1 class="text-xl font-semibold text-slate-900">My approvals</h1>
    <Alert v-if="error || actions.error.value">{{ error || actions.error.value }}</Alert>
    <Alert v-if="overdueCount > 0">
      {{ overdueCount }} access grant{{ overdueCount === 1 ? '' : 's' }} passed the end date. Remove the access, then close the request. You get a reminder email every day until you do.
    </Alert>

    <section>
      <h2 class="mb-2 font-medium text-slate-800">Waiting for your decision ({{ toDecide.length }})</h2>
      <RequestTable :requests="toDecide" :show-approver="false" empty="No requests are waiting for you." @action="actions.ask" />
    </section>
    <section>
      <h2 class="mb-2 font-medium text-slate-800">Access you granted ({{ active.length }})</h2>
      <RequestTable :requests="active" :show-approver="false" empty="No active access." @action="actions.ask" />
    </section>
    <section>
      <h2 class="mb-2 font-medium text-slate-800">History</h2>
      <RequestTable :requests="history" :show-approver="false" empty="No history yet." @action="actions.ask" />
    </section>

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
