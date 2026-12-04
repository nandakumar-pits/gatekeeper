<script setup lang="ts">
import { computed } from 'vue'
import type { Status } from '../types'

const props = defineProps<{ status: Status; overdue?: boolean; deleted?: boolean }>()

const classes: Record<Status, string> = {
  pending: 'bg-amber-100 text-amber-800',
  approved: 'bg-emerald-100 text-emerald-800',
  rejected: 'bg-red-100 text-red-800',
  closed: 'bg-slate-200 text-slate-700',
  cancelled: 'bg-slate-100 text-slate-500',
  expired: 'bg-slate-100 text-slate-500',
}
const cls = computed(() => classes[props.status])
</script>

<template>
  <span class="inline-flex items-center gap-1">
    <span class="rounded-full px-2 py-0.5 text-xs font-medium capitalize" :class="cls">{{ status }}</span>
    <span v-if="deleted" class="rounded-full bg-slate-700 px-2 py-0.5 text-xs font-medium text-white" title="Deleted by an admin. Only shown when deleted requests are included.">Deleted</span>
    <span v-if="overdue" class="rounded-full bg-red-600 px-2 py-0.5 text-xs font-medium text-white" title="The end date has passed. The responsible person must remove the access and close the request.">Overdue</span>
  </span>
</template>
