<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import type { UserRef } from '../types'

/** A person dropdown you can type in. Emits the chosen user id, or null for "Nobody". */
const props = withDefaults(defineProps<{ users: UserRef[]; modelValue: number | null; disabled?: boolean; label?: string; allowNobody?: boolean }>(), {
  disabled: false,
  label: 'Responsible person',
  allowNobody: true,
})
const emit = defineEmits<{ change: [userId: number | null] }>()

const open = ref(false)
const search = ref('')
const highlighted = ref(0)
const input = ref<HTMLInputElement | null>(null)

const current = computed(() => props.users.find((u) => u.id === props.modelValue) ?? null)

interface Option { id: number | null; name: string; email?: string }
const options = computed<Option[]>(() => {
  const q = search.value.trim().toLowerCase()
  const people = props.users
    .filter((u) => u.isActive)
    .filter((u) => q === '' || u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q))
    .map((u) => ({ id: u.id, name: u.name, email: u.email }))
  return props.allowNobody && q === '' ? [{ id: null, name: 'Nobody' }, ...people] : people
})

async function show() {
  if (props.disabled) return
  open.value = true
  search.value = ''
  highlighted.value = Math.max(0, options.value.findIndex((o) => o.id === props.modelValue))
  await nextTick()
  input.value?.focus()
}

function choose(option: Option) {
  open.value = false
  if (option.id !== props.modelValue) emit('change', option.id)
}

function onKey(event: KeyboardEvent) {
  if (event.key === 'ArrowDown') {
    highlighted.value = Math.min(options.value.length - 1, highlighted.value + 1)
  } else if (event.key === 'ArrowUp') {
    highlighted.value = Math.max(0, highlighted.value - 1)
  } else if (event.key === 'Enter') {
    const option = options.value[highlighted.value]
    if (option) choose(option)
  } else if (event.key === 'Escape') {
    open.value = false
  } else {
    return
  }
  event.preventDefault()
}

// Closing on blur waits a moment, so a click on an option still counts.
function onBlur() {
  setTimeout(() => (open.value = false), 150)
}
</script>

<template>
  <div class="relative min-w-48">
    <button
      v-if="!open"
      type="button"
      class="input flex items-center justify-between gap-2 text-left"
      :class="{ 'border-dashed text-slate-400': !current, 'cursor-not-allowed opacity-50': disabled }"
      :disabled="disabled"
      :aria-label="label"
      @click="show"
    >
      <span class="truncate">
        {{ current ? current.name : 'Nobody' }}
        <span v-if="current && !current.isActive" class="text-red-600">(inactive)</span>
      </span>
      <span aria-hidden="true" class="text-slate-400">▾</span>
    </button>
    <template v-else>
      <input
        ref="input"
        v-model="search"
        class="input"
        :aria-label="label"
        placeholder="Type a name or email…"
        role="combobox"
        aria-expanded="true"
        @input="highlighted = 0"
        @keydown="onKey"
        @blur="onBlur"
      />
      <ul class="absolute z-20 mt-1 max-h-64 w-full min-w-56 overflow-auto rounded-md border border-slate-200 bg-white py-1 text-sm shadow-lg" role="listbox">
        <li v-if="options.length === 0" class="px-3 py-2 text-slate-500">No active person matches.</li>
        <li
          v-for="(option, i) in options"
          :key="option.id ?? 'nobody'"
          role="option"
          :aria-selected="option.id === modelValue"
          class="cursor-pointer px-3 py-1.5"
          :class="[i === highlighted ? 'bg-brand-50' : '', option.id === null ? 'text-slate-500 italic' : 'text-slate-900']"
          @mousedown.prevent="choose(option)"
          @mouseenter="highlighted = i"
        >
          {{ option.name }}
          <span v-if="option.email" class="block text-xs text-slate-500">{{ option.email }}</span>
        </li>
      </ul>
    </template>
  </div>
</template>
