<script setup lang="ts">
import { AlertCircle, SearchX } from 'lucide-vue-next'

defineProps<{
  type: 'empty' | 'error'
  title: string
  description?: string
  showRetry?: boolean
}>()

defineEmits<{
  retry: []
}>()
</script>

<template>
  <div class="flex flex-col items-center justify-center rounded-2xl border border-slate-200 bg-white px-6 py-12 text-center">
    <div
      class="flex h-12 w-12 items-center justify-center rounded-full"
      :class="type === 'error' ? 'bg-rose-50 text-rose-600' : 'bg-slate-100 text-slate-500'"
    >
      <AlertCircle v-if="type === 'error'" class="h-6 w-6" />
      <SearchX v-else class="h-6 w-6" />
    </div>
    <h3 class="mt-4 text-base font-semibold text-slate-900">{{ title }}</h3>
    <p v-if="description" class="mt-1 max-w-md text-sm text-slate-500">{{ description }}</p>
    <button
      v-if="showRetry"
      type="button"
      class="mt-5 inline-flex items-center rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white transition hover:bg-slate-800"
      @click="$emit('retry')"
    >
      Coba Lagi
    </button>
    <slot />
  </div>
</template>
