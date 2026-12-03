import { computed, ref } from 'vue'
import { post } from '../api'
import type { AccessRequest } from '../types'

export type Action = 'approve' | 'reject' | 'close' | 'cancel'

const labels: Record<Action, { title: string; confirm: string; danger: boolean; hint: string }> = {
  approve: { title: 'Approve access', confirm: 'Approve', danger: false, hint: 'Give the access now. You must remove it and close this request after the end date.' },
  reject: { title: 'Reject request', confirm: 'Reject', danger: true, hint: 'The requester gets an email with your note.' },
  close: { title: 'Close access', confirm: 'Close', danger: true, hint: 'Confirm that you removed the access. The requester is told by email.' },
  cancel: { title: 'Cancel request', confirm: 'Cancel request', danger: true, hint: 'Withdraw your request.' },
}

/** State for the note dialog shared by the request lists and the detail page. */
export function useRequestActions(onDone: (updated: AccessRequest) => void) {
  const pending = ref<{ request: AccessRequest; action: Action } | null>(null)
  const busy = ref(false)
  const error = ref('')

  const dialog = computed(() => (pending.value ? labels[pending.value.action] : null))

  function ask(request: AccessRequest, action: Action) {
    error.value = ''
    pending.value = { request, action }
  }

  async function confirm(note: string) {
    if (!pending.value) return
    busy.value = true
    try {
      const { request, action } = pending.value
      const res = await post<{ request: AccessRequest }>(`/api/requests/${request.id}/${action}`, { note })
      pending.value = null
      onDone(res.request)
    } catch (e: any) {
      error.value = e.message
      pending.value = null
    } finally {
      busy.value = false
    }
  }

  return { pending, dialog, busy, error, ask, confirm, cancel: () => (pending.value = null) }
}
