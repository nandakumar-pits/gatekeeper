<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { formatDate, formatDateTime, get, post, put } from '../api'
import type { AccessRequest } from '../types'
import Alert from '../components/Alert.vue'
import ActionDialog from '../components/ActionDialog.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useRequestActions } from '../components/useRequestActions'

const props = defineProps<{ id: number }>()
const request = ref<AccessRequest | null>(null)
const error = ref('')
const done = ref('')
const editing = ref(false)
const edit = ref({ description: '', endDate: '' })
const saving = ref(false)
const editError = ref('')
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10)

function startEdit() {
  if (!request.value) return
  edit.value = { description: request.value.description, endDate: request.value.endDate.slice(0, 10) }
  editError.value = ''
  editing.value = true
}

async function saveEdit() {
  if (!request.value) return
  saving.value = true
  editError.value = ''
  try {
    request.value = (await put<{ request: AccessRequest }>(`/api/requests/${request.value.id}`, edit.value)).request
    editing.value = false
    done.value = 'Request updated.'
  } catch (e: any) {
    editError.value = e.message
  } finally {
    saving.value = false
  }
}

const comment = ref('')
const commenting = ref(false)
const commentError = ref('')

async function load() {
  error.value = ''
  try {
    request.value = (await get<{ request: AccessRequest }>(`/api/requests/${props.id}`)).request
  } catch (e: any) {
    error.value = e.message
  }
}

async function addComment() {
  if (!request.value || comment.value.trim() === '') return
  commenting.value = true
  commentError.value = ''
  try {
    request.value = (await post<{ request: AccessRequest }>(`/api/requests/${request.value.id}/comments`, { comment: comment.value })).request
    comment.value = ''
  } catch (e: any) {
    commentError.value = e.message
  } finally {
    commenting.value = false
  }
}

const actions = useRequestActions((updated) => {
  request.value = updated
  done.value = updated.deletedAt ? 'Request deleted.' : `Request ${updated.status}.`
})

const actionLabels: Record<string, string> = {
  created: 'Requested',
  approved: 'Approved',
  rejected: 'Rejected',
  closed: 'Closed (access removed)',
  cancelled: 'Cancelled by requester',
  expired: 'Expired without a decision',
  reassigned: 'Moved to another responsible person',
  reminded: 'Reminder email sent',
  deleted: 'Deleted by an admin',
  edited: 'Edited by the requester',
}

onMounted(load)
watch(() => props.id, load)
</script>

<template>
  <div class="max-w-3xl space-y-4">
    <RouterLink to="/requests/mine" class="text-sm text-slate-500 hover:text-slate-700">← Back</RouterLink>
    <Alert v-if="error">{{ error }}</Alert>
    <Alert v-if="actions.error.value">{{ actions.error.value }}</Alert>
    <Alert v-if="done" kind="success">{{ done }}</Alert>

    <template v-if="request">
      <div class="card p-6">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="text-sm text-slate-500">Request #{{ request.id }}</p>
            <h1 class="text-xl font-semibold text-slate-900">{{ request.application.name }} on {{ request.environment.name }}</h1>
          </div>
          <StatusBadge :status="request.status" :overdue="request.overdue && !request.deletedAt" :deleted="!!request.deletedAt" />
        </div>

        <Alert v-if="request.deletedAt" class="mb-4">Deleted on {{ formatDateTime(request.deletedAt) }}<template v-if="request.deletedBy"> by {{ request.deletedBy.name }}</template>. It is hidden from lists unless an admin includes deleted requests.</Alert>
        <Alert v-if="request.overdue && request.can.close" class="mb-4">
          The end date has passed. Remove {{ request.requester.name }}'s access, then close this request.
        </Alert>

        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
          <div><dt class="text-slate-500">Requested by</dt><dd class="text-slate-900">{{ request.requester.name }} <span class="text-slate-500">({{ request.requester.email }})</span></dd></div>
          <div><dt class="text-slate-500">Responsible</dt><dd class="text-slate-900">{{ request.approver.name }}</dd></div>
          <div v-if="!editing"><dt class="text-slate-500">Needed until</dt><dd class="text-slate-900" :class="{ 'font-semibold text-red-700': request.overdue }">{{ formatDate(request.endDate) }}</dd></div>
          <div><dt class="text-slate-500">Requested on</dt><dd class="text-slate-900">{{ formatDateTime(request.createdAt) }}</dd></div>
          <div v-if="request.application.url" class="sm:col-span-2">
            <dt class="text-slate-500">Application URL</dt>
            <dd><a :href="request.application.url" target="_blank" rel="noopener noreferrer" class="text-brand-700 hover:underline">{{ request.application.url }}</a></dd>
          </div>
          <div v-if="!editing" class="sm:col-span-2"><dt class="text-slate-500">Reason</dt><dd class="whitespace-pre-line text-slate-900">{{ request.description }}</dd></div>
          <div v-if="request.decisionNote" class="sm:col-span-2"><dt class="text-slate-500">Decision note</dt><dd class="whitespace-pre-line text-slate-900">{{ request.decisionNote }}</dd></div>
          <div v-if="request.closeNote" class="sm:col-span-2"><dt class="text-slate-500">Close note</dt><dd class="whitespace-pre-line text-slate-900">{{ request.closeNote }}</dd></div>
        </dl>

        <form v-if="editing" class="mt-4 space-y-3 sm:col-span-2" @submit.prevent="saveEdit">
          <Alert v-if="editError">{{ editError }}</Alert>
          <div>
            <label class="label" for="edit-end">Needed until</label>
            <input id="edit-end" v-model="edit.endDate" type="date" required :min="today" class="input" />
          </div>
          <div>
            <label class="label" for="edit-desc">Reason</label>
            <textarea id="edit-desc" v-model="edit.description" required rows="4" maxlength="2000" class="input" />
          </div>
          <p class="text-xs text-slate-500">The environment and application cannot change. Cancel this request and make a new one for that.</p>
          <div class="flex gap-2">
            <button class="btn-primary" :disabled="saving">Save changes</button>
            <button type="button" class="btn-secondary" @click="editing = false">Cancel</button>
          </div>
        </form>

        <div v-if="!editing && (request.can.approve || request.can.reject || request.can.close || request.can.cancel || request.can.delete || request.can.edit)" class="mt-6 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
          <button v-if="request.can.approve" class="btn-success" @click="actions.ask(request, 'approve')">Approve</button>
          <button v-if="request.can.reject" class="btn-secondary" @click="actions.ask(request, 'reject')">Reject</button>
          <button v-if="request.can.close" class="btn-danger" @click="actions.ask(request, 'close')">Access removed: close request</button>
          <button v-if="request.can.edit" class="btn-secondary" @click="startEdit">Edit request</button>
          <button v-if="request.can.cancel" class="btn-secondary" @click="actions.ask(request, 'cancel')">Cancel my request</button>
          <button v-if="request.can.delete" class="btn-secondary ml-auto text-red-700" @click="actions.ask(request, 'delete')">Delete request</button>
        </div>
      </div>

      <div class="card p-6">
        <h2 class="mb-3 font-medium text-slate-800">Comments</h2>
        <ul v-if="request.comments?.length" class="mb-4 space-y-3">
          <li v-for="c in request.comments" :key="c.id" class="rounded-md bg-slate-50 p-3 text-sm">
            <p class="text-xs text-slate-500"><span class="font-medium text-slate-700">{{ c.author.name }}</span> · {{ formatDateTime(c.createdAt) }}</p>
            <p class="mt-1 whitespace-pre-line text-slate-900">{{ c.body }}</p>
          </li>
        </ul>
        <p v-else class="mb-4 text-sm text-slate-500">No comments yet.</p>
        <form v-if="request.can.comment" class="space-y-2" @submit.prevent="addComment">
          <Alert v-if="commentError">{{ commentError }}</Alert>
          <label class="label" for="new-comment">Add a comment</label>
          <textarea id="new-comment" v-model="comment" rows="3" maxlength="2000" class="input" />
          <div class="flex justify-end"><button class="btn-primary" :disabled="commenting || comment.trim() === ''">Add comment</button></div>
        </form>
      </div>

      <div class="card p-6">
        <h2 class="mb-3 font-medium text-slate-800">History</h2>
        <ol class="space-y-3 border-l border-slate-200 pl-4">
          <li v-for="e in request.events" :key="e.id" class="text-sm">
            <p class="text-slate-900">
              <span class="font-medium">{{ actionLabels[e.action] ?? e.action }}</span>
              <span class="text-slate-500"> · {{ e.actor?.name ?? 'System' }} · {{ formatDateTime(e.createdAt) }}</span>
            </p>
            <p v-if="e.note" class="whitespace-pre-line text-slate-600">{{ e.note }}</p>
          </li>
        </ol>
      </div>
    </template>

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
