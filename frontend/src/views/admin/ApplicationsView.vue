<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { del, get, post, put } from '../../api'
import type { Application } from '../../types'
import Alert from '../../components/Alert.vue'

const items = ref<Application[]>([])
const error = ref('')
const form = reactive({ id: null as number | null, name: '', description: '', url: '', isActive: true })

async function load() {
  items.value = (await get<{ applications: Application[] }>('/api/admin/applications')).applications
}

function edit(a: Application) {
  Object.assign(form, { id: a.id, name: a.name, description: a.description ?? '', url: a.url ?? '', isActive: a.isActive })
}

function reset() {
  Object.assign(form, { id: null, name: '', description: '', url: '', isActive: true })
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
    const body = { name: form.name, description: form.description, url: form.url, isActive: form.isActive }
    if (form.id) await put(`/api/admin/applications/${form.id}`, body)
    else await post('/api/admin/applications', body)
    reset()
  })
const toggle = (a: Application) => run(() => put(`/api/admin/applications/${a.id}`, { isActive: !a.isActive }))
const remove = (a: Application) => confirm(`Delete ${a.name}?`) && run(() => del(`/api/admin/applications/${a.id}`))

onMounted(load)
</script>

<template>
  <div class="max-w-4xl space-y-4">
    <div>
      <h1 class="text-xl font-semibold text-slate-900">Applications</h1>
      <p class="text-sm text-slate-600">For example GitHub, phpMyAdmin or one of our own applications.</p>
    </div>
    <Alert v-if="error">{{ error }}</Alert>
    <form class="card grid gap-3 p-4 sm:grid-cols-2" @submit.prevent="save">
      <div>
        <label class="label" for="a-name">Name</label>
        <input id="a-name" v-model="form.name" required maxlength="120" class="input" />
      </div>
      <div>
        <label class="label" for="a-url">URL (optional)</label>
        <input id="a-url" v-model="form.url" type="url" maxlength="255" class="input" />
      </div>
      <div class="sm:col-span-2">
        <label class="label" for="a-desc">Description (optional)</label>
        <input id="a-desc" v-model="form.description" maxlength="2000" class="input" />
      </div>
      <div class="flex items-center gap-3 sm:col-span-2">
        <label class="flex items-center gap-2 text-sm text-slate-700"><input v-model="form.isActive" type="checkbox" /> Active</label>
        <button class="btn-primary ml-auto">{{ form.id ? 'Save' : 'Add application' }}</button>
        <button v-if="form.id" type="button" class="btn-secondary" @click="reset">Cancel</button>
      </div>
    </form>
    <div class="card overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-200">
        <thead class="bg-slate-50"><tr><th class="th">Name</th><th class="th">Description</th><th class="th">Status</th><th class="th"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="a in items" :key="a.id" :class="{ 'opacity-60': !a.isActive }">
            <td class="td font-medium text-slate-900">
              <a v-if="a.url" :href="a.url" target="_blank" rel="noopener noreferrer" class="hover:underline">{{ a.name }}</a>
              <template v-else>{{ a.name }}</template>
            </td>
            <td class="td">{{ a.description }}</td>
            <td class="td">{{ a.isActive ? 'Active' : 'Inactive' }}</td>
            <td class="td">
              <div class="flex justify-end gap-1">
                <button class="btn-secondary" @click="edit(a)">Edit</button>
                <button class="btn-secondary" @click="toggle(a)">{{ a.isActive ? 'Deactivate' : 'Activate' }}</button>
                <button class="btn-secondary text-red-700" @click="remove(a)">Delete</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
