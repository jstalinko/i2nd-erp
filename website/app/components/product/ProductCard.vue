<script setup lang="ts">
import { ArrowUpRight, MapPin } from 'lucide-vue-next'
import type { Product } from '~/types/product'

const props = defineProps<{
  product: Product
}>()

const placeholderUrl = computed(() => {
  const label = (props.product.name || 'i2ndstore').slice(0, 32)
  return `https://placehold.co/600x450/f5f5f7/1d1d1f.png?text=${encodeURIComponent(label)}`
})

const imageFailed = ref(false)
const displayImageUrl = computed(() => {
  if (imageFailed.value || !props.product.image) {
    return placeholderUrl.value
  }
  return props.product.image
})
</script>

<template>
  <NuxtLink
    :to="`/produk/${product.slug}`"
    class="group flex flex-col overflow-hidden rounded-[24px] bg-[#f5f5f7] transition-all duration-300 ease-out hover:-translate-y-1 hover:bg-[#efeff2] hover:shadow-[0_20px_40px_-24px_rgba(0,0,0,0.18)]"
  >
    <!-- Product Visual Stage -->
    <div class="relative flex aspect-[4/3] w-full items-center justify-center overflow-hidden bg-white p-5">
      <img
        :src="displayImageUrl"
        :alt="product.name"
        loading="lazy"
        class="h-full w-full object-contain transition-transform duration-500 ease-out group-hover:scale-105"
        @error="imageFailed = true"
      />

      <!-- Top Floating Badges -->
      <div class="absolute inset-x-3.5 top-3.5 flex items-center justify-between gap-2">
        <CommonStockStatusBadge
          :status="product.availability.stock_status"
          :label="product.availability.stock_label"
        />
        <span
          v-if="product.is_featured"
          class="rounded-full bg-[#1d1d1f]/90 px-2.5 py-1 text-[10px] font-semibold tracking-wide text-white backdrop-blur-md"
        >
          Unggulan
        </span>
      </div>
    </div>

    <!-- Clean Minimalist Details -->
    <div class="flex flex-1 flex-col bg-white p-5">
      <div class="flex items-center justify-between gap-2">
        <span class="text-[11px] font-semibold uppercase tracking-wider text-neutral-400">
          {{ product.brand?.name || product.category?.name || 'i2ndstore' }}
        </span>
        <ArrowUpRight class="h-4 w-4 text-neutral-300 transition-all duration-300 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-[#1d1d1f]" />
      </div>

      <h3 class="mt-1.5 line-clamp-2 text-[15px] font-bold leading-snug text-[#1d1d1f]">
        {{ product.name }}
      </h3>

      <!-- Compact Variant Pills -->
      <div v-if="product.variants && product.variants.length > 0" class="mt-2.5 flex flex-wrap gap-1.5">
        <span
          v-for="variant in product.variants.slice(0, 2)"
          :key="variant.id"
          class="rounded-full bg-[#f5f5f7] px-2.5 py-0.5 text-[11px] font-medium text-neutral-600"
        >
          {{ variant.capacity || variant.variant_name }}
        </span>
        <span
          v-if="product.variants.length > 2"
          class="rounded-full bg-[#f5f5f7] px-2.5 py-0.5 text-[11px] font-medium text-neutral-400"
        >
          +{{ product.variants.length - 2 }}
        </span>
      </div>

      <!-- Price & Branch Count -->
      <div class="mt-auto pt-4">
        <p v-if="product.price" class="text-base font-bold tracking-tight text-[#1d1d1f]">
          {{ product.price.display }}
        </p>
        <p v-else class="text-sm font-semibold text-neutral-500">
          Hubungi admin
        </p>

        <div class="mt-2 flex items-center gap-1 text-xs">
          <MapPin
            class="h-3.5 w-3.5"
            :class="product.availability.available_branches > 0 ? 'text-emerald-600' : 'text-neutral-300'"
          />
          <span
            :class="product.availability.available_branches > 0 ? 'font-medium text-neutral-600' : 'text-neutral-400'"
          >
            {{
              product.availability.available_branches > 0
                ? `Tersedia di ${product.availability.available_branches} cabang`
                : 'Belum tersedia di cabang'
            }}
          </span>
        </div>
      </div>
    </div>
  </NuxtLink>
</template>
