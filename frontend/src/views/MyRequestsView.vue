<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { get } from '../api'
import type { AccessRequest } from '../types'
import Alert from '../components/Alert.vue'
import ActionDialog from '../components/ActionDialog.vue'
import RequestTable from '../components/RequestTable.vue'
import { useRequestActions } from '../components/useRequestActions'

const requests = ref<AccessRequest[]>([])
const error = ref('')

async function load() {
  try {
    requests.value = (await get<{ requests: AccessRequest[] }>('/api/requests/mine')).requests
  } catch (e: any) {
    error.value = e.message
  }
}

const actions = useRequestActions(() => load())
onMounted(load)
</script>

<template>
  <div class="space-y-4">
    <div class="flex items-center justify-between">
      <h1 class="text-xl font-semibold text-slate-900">My requests</h1>
      <RouterLink to="/requests/new" class="btn-primary">New request</RouterLink>
    </div>
    <Alert v-if="error || actions.error.value">{{ error || actions.error.value }}</Alert>
    <!-- Closing is the responsible person's job, done from My approvals, so it is never offered here. -->
    <RequestTable :requests="requests" :show-requester="false" :hide-actions="['close']" empty="You have not requested any access yet." @action="actions.ask" />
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
