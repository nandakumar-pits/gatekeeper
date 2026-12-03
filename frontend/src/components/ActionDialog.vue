<script setup lang="ts">
import { ref, watch } from 'vue'

// Asks for an optional note before approve / reject / close.
const props = defineProps<{ open: boolean; title: string; confirmLabel: string; danger?: boolean; busy?: boolean; hint?: string }>()
const emit = defineEmits<{ confirm: [note: string]; cancel: [] }>()
const note = ref('')

watch(() => props.open, (open) => {
  if (open) note.value = ''
})
</script>

<template>
  <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @click.self="emit('cancel')">
    <div class="card w-full max-w-md p-5">
      <h2 class="mb-2 text-lg font-semibold text-slate-900">{{ title }}</h2>
      <p v-if="hint" class="mb-3 text-sm text-slate-600">{{ hint }}</p>
      <label class="label" for="action-note">Note (optional, sent in the email)</label>
      <textarea id="action-note" v-model="note" rows="3" maxlength="1000" class="input"></textarea>
      <div class="mt-4 flex justify-end gap-2">
        <button class="btn-secondary" :disabled="busy" @click="emit('cancel')">Back</button>
        <button :class="danger ? 'btn-danger' : 'btn-primary'" :disabled="busy" @click="emit('confirm', note)">{{ confirmLabel }}</button>
      </div>
    </div>
  </div>
</template>
