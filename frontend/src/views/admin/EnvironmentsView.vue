<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { del, get, post, put } from '../../api'
import type { Environment } from '../../types'
import Alert from '../../components/Alert.vue'

const items = ref<Environment[]>([])
const error = ref('')
const form = reactive({ id: null as number | null, name: '', sortOrder: 0, isActive: true })

async function load() {
  items.value = (await get<{ environments: Environment[] }>('/api/admin/environments')).environments
}

function edit(e: Environment) {
  Object.assign(form, { id: e.id, name: e.name, sortOrder: e.sortOrder, isActive: e.isActive })
}

function reset() {
  Object.assign(form, { id: null, name: '', sortOrder: 0, isActive: true })
}

async function run(fn: () => Promise<unknown>) {
  error.value = ''
  try {
    await fn()
    await load()
  } catch (e: any) {
    error.value = e.message
  }
}

const save = () =>
  run(async () => {
    const body = { name: form.name, sortOrder: form.sortOrder, isActive: form.isActive }
    if (form.id) await put(`/api/admin/environments/${form.id}`, body)
    else await post('/api/admin/environments', body)
    reset()
  })
const toggle = (e: Environment) => run(() => put(`/api/admin/environments/${e.id}`, { isActive: !e.isActive }))
const remove = (e: Environment) => confirm(`Delete ${e.name}? It is hidden and no longer available for new requests. Existing requests keep their history.`) && run(() => del(`/api/admin/environments/${e.id}`))

onMounted(load)
</script>

<template>
  <div class="max-w-3xl space-y-4">
    <div>
      <h1 class="text-xl font-semibold text-slate-900">Environments</h1>
      <p class="text-sm text-slate-600">For example local, uat, preview, production, general. Inactive environments cannot be requested.</p>
    </div>
    <Alert v-if="error">{{ error }}</Alert>
    <form class="card flex flex-wrap items-end gap-3 p-4" @submit.prevent="save">
      <div class="min-w-48 flex-1">
        <label class="label" for="e-name">Name</label>
        <input id="e-name" v-model="form.name" required maxlength="64" class="input" />
      </div>
      <div class="w-28">
        <label class="label" for="e-order">Sort order</label>
        <input id="e-order" v-model.number="form.sortOrder" type="number" class="input" />
      </div>
      <label class="flex items-center gap-2 pb-2 text-sm text-slate-700"><input v-model="form.isActive" type="checkbox" /> Active</label>
      <button class="btn-primary">{{ form.id ? 'Save' : 'Add environment' }}</button>
      <button v-if="form.id" type="button" class="btn-secondary" @click="reset">Cancel</button>
    </form>
    <div class="card overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-200">
        <thead class="bg-slate-50"><tr><th class="th">Name</th><th class="th">Order</th><th class="th">Status</th><th class="th"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="e in items" :key="e.id" :class="{ 'opacity-60': !e.isActive }">
            <td class="td font-medium text-slate-900">{{ e.name }}</td>
            <td class="td">{{ e.sortOrder }}</td>
            <td class="td">{{ e.isActive ? 'Active' : 'Inactive' }}</td>
            <td class="td">
              <div class="flex justify-end gap-1">
                <button class="btn-secondary" @click="edit(e)">Edit</button>
                <button class="btn-secondary" @click="toggle(e)">{{ e.isActive ? 'Deactivate' : 'Activate' }}</button>
                <button class="btn-secondary text-red-700" @click="remove(e)">Delete</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
