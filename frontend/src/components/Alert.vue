<script setup lang="ts">
defineProps<{ kind?: 'error' | 'success' | 'info' }>()
</script>

<template>
  <div
    class="rounded-md px-4 py-2 text-sm"
    :class="{
      'bg-red-50 text-red-800 border border-red-200': kind === 'error' || !kind,
      'bg-emerald-50 text-emerald-800 border border-emerald-200': kind === 'success',
      'bg-sky-50 text-sky-800 border border-sky-200': kind === 'info',
    }"
  >
    <slot />
  </div>
</template>
