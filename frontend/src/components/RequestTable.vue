<script setup lang="ts">
import { formatDate } from '../api'
import type { AccessRequest } from '../types'
import StatusBadge from './StatusBadge.vue'
import type { Action } from './useRequestActions'

// hideActions: buttons this list never shows, even when the user is allowed to do them elsewhere.
const props = withDefaults(defineProps<{ requests: AccessRequest[]; showRequester?: boolean; showApprover?: boolean; empty?: string; hideActions?: Action[] }>(), {
  showRequester: true,
  showApprover: true,
  empty: 'Nothing here.',
  hideActions: () => ['delete'],
})
const allowed = (r: AccessRequest, action: Action) => r.can[action] && !props.hideActions.includes(action)
const emit = defineEmits<{ action: [request: AccessRequest, action: Action] }>()
</script>

<template>
  <div class="card overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200">
      <thead class="bg-slate-50">
        <tr>
          <th class="th">#</th>
          <th class="th">Access</th>
          <th v-if="showRequester" class="th">Requester</th>
          <th v-if="showApprover" class="th">Responsible</th>
          <th class="th">Until</th>
          <th class="th">Status</th>
          <th class="th">Requested</th>
          <th class="th"></th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr v-if="requests.length === 0">
          <td colspan="8" class="td py-6 text-center text-slate-500">{{ empty }}</td>
        </tr>
        <tr v-for="r in requests" :key="r.id" :class="{ 'bg-red-50/50': r.overdue && !r.deletedAt, 'opacity-60': r.deletedAt }">
          <td class="td">
            <RouterLink :to="`/requests/${r.id}`" class="text-brand-700 hover:underline">#{{ r.id }}</RouterLink>
          </td>
          <td class="td">
            <div class="font-medium text-slate-900">{{ r.application.name }}</div>
            <div class="text-xs text-slate-500">{{ r.environment.name }}</div>
          </td>
          <td v-if="showRequester" class="td">{{ r.requester.name }}</td>
          <td v-if="showApprover" class="td">{{ r.approver.name }}</td>
          <td class="td whitespace-nowrap" :class="{ 'font-semibold text-red-700': r.overdue }">{{ formatDate(r.endDate) }}</td>
          <td class="td"><StatusBadge :status="r.status" :overdue="r.overdue && !r.deletedAt" :deleted="!!r.deletedAt" /></td>
          <td class="td whitespace-nowrap text-slate-500">{{ formatDate(r.createdAt) }}</td>
          <td class="td">
            <div class="flex justify-end gap-1 whitespace-nowrap">
              <button v-if="allowed(r, 'approve')" class="btn-success" @click="emit('action', r, 'approve')">Approve</button>
              <button v-if="allowed(r, 'reject')" class="btn-secondary" @click="emit('action', r, 'reject')">Reject</button>
              <button v-if="allowed(r, 'close')" class="btn-danger" @click="emit('action', r, 'close')">Close</button>
              <button v-if="allowed(r, 'cancel')" class="btn-secondary" @click="emit('action', r, 'cancel')">Cancel</button>
              <button v-if="allowed(r, 'delete')" class="btn-secondary text-red-700" @click="emit('action', r, 'delete')">Delete</button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
