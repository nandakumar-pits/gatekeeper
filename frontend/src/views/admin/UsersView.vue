<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { del, get, post, put } from '../../api'
import type { AdminUser } from '../../types'
import Alert from '../../components/Alert.vue'

const users = ref<AdminUser[]>([])
const error = ref('')
const form = reactive({ id: null as number | null, name: '', email: '', isActive: true })
const busy = ref(false)

async function load() {
  users.value = (await get<{ users: AdminUser[] }>('/api/admin/users')).users
}

function edit(u: AdminUser) {
  Object.assign(form, { id: u.id, name: u.name, email: u.email, isActive: u.isActive })
}

function reset() {
  Object.assign(form, { id: null, name: '', email: '', isActive: true })
}

async function save() {
  error.value = ''
  busy.value = true
  try {
    const body = { name: form.name, email: form.email, isActive: form.isActive }
    if (form.id) await put(`/api/admin/users/${form.id}`, body)
    else await post('/api/admin/users', body)
    reset()
    await load()
  } catch (e: any) {
    error.value = e.message
  } finally {
    busy.value = false
  }
}

async function toggle(u: AdminUser) {
  error.value = ''
  try {
    await put(`/api/admin/users/${u.id}`, { isActive: !u.isActive })
    await load()
  } catch (e: any) {
    error.value = e.message
  }
}

async function remove(u: AdminUser) {
  if (!confirm(`Delete ${u.name}? They can no longer log in. Their requests keep their history.`)) return
  error.value = ''
  try {
    await del(`/api/admin/users/${u.id}`)
    await load()
  } catch (e: any) {
    error.value = e.message
  }
}

onMounted(load)
</script>

<template>
  <div class="space-y-4">
    <div>
      <h1 class="text-xl font-semibold text-slate-900">Users</h1>
      <p class="text-sm text-slate-600">Only active users can log in (with a code sent to their email). Admins come from the <code>ADMIN_EMAILS</code> setting.</p>
    </div>
    <Alert v-if="error">{{ error }}</Alert>

    <form class="card flex flex-wrap items-end gap-3 p-4" @submit.prevent="save">
      <div class="min-w-48 flex-1">
        <label class="label" for="u-name">Name</label>
        <input id="u-name" v-model="form.name" required maxlength="120" class="input" />
      </div>
      <div class="min-w-64 flex-1">
        <label class="label" for="u-email">Email</label>
        <input id="u-email" v-model="form.email" type="email" required maxlength="180" class="input" />
      </div>
      <label class="flex items-center gap-2 pb-2 text-sm text-slate-700"><input v-model="form.isActive" type="checkbox" /> Active</label>
      <button class="btn-primary" :disabled="busy">{{ form.id ? 'Save' : 'Add user' }}</button>
      <button v-if="form.id" type="button" class="btn-secondary" @click="reset">Cancel</button>
    </form>

    <div class="card overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-200">
        <thead class="bg-slate-50">
          <tr><th class="th">Name</th><th class="th">Email</th><th class="th">Status</th><th class="th"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="u in users" :key="u.id" :class="{ 'opacity-60': !u.isActive }">
            <td class="td font-medium text-slate-900">
              {{ u.name }}
              <span v-if="u.isAdmin" class="ml-1 rounded bg-brand-100 px-1.5 py-0.5 text-xs text-brand-800">admin</span>
            </td>
            <td class="td">{{ u.email }}</td>
            <td class="td">{{ u.isActive ? 'Active' : 'Inactive' }}</td>
            <td class="td">
              <div class="flex justify-end gap-1">
                <button class="btn-secondary" @click="edit(u)">Edit</button>
                <button class="btn-secondary" @click="toggle(u)">{{ u.isActive ? 'Deactivate' : 'Activate' }}</button>
                <button class="btn-secondary text-red-700" @click="remove(u)">Delete</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
