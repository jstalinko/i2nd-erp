<script setup lang="ts">
import type { StockStatus } from '~/types/product'

const props = withDefaults(
  defineProps<{
    status: StockStatus
    label?: string
    size?: 'sm' | 'md'
  }>(),
  {
    label: undefined,
    size: 'sm',
  },
)

const displayLabel = computed(() => {
  if (props.label) return props.label
  switch (props.status) {
    case 'available':
      return 'Tersedia'
    case 'low_stock':
      return 'Stok Terbatas'
    case 'out_of_stock':
      return 'Tidak Tersedia'
    default:
      return 'Hubungi Admin'
  }
})

const badgeClasses = computed(() => {
  switch (props.status) {
    case 'available':
      return 'bg-white/90 text-emerald-700 ring-1 ring-emerald-500/20 backdrop-blur-md'
    case 'low_stock':
      return 'bg-white/90 text-amber-700 ring-1 ring-amber-500/25 backdrop-blur-md'
    case 'out_of_stock':
      return 'bg-white/90 text-neutral-500 ring-1 ring-neutral-300/60 backdrop-blur-md'
    default:
      return 'bg-white/90 text-sky-700 ring-1 ring-sky-500/20 backdrop-blur-md'
  }
})

const dotClasses = computed(() => {
  switch (props.status) {
    case 'available':
      return 'bg-emerald-500'
    case 'low_stock':
      return 'bg-amber-500'
    case 'out_of_stock':
      return 'bg-neutral-400'
    default:
      return 'bg-sky-500'
  }
})
</script>

<template>
  <span
    class="inline-flex items-center gap-1.5 rounded-full font-medium"
    :class="[badgeClasses, size === 'sm' ? 'px-2.5 py-1 text-[11px]' : 'px-3 py-1 text-xs']"
  >
    <span class="h-1.5 w-1.5 rounded-full" :class="dotClasses" />
    {{ displayLabel }}
  </span>
</template>
