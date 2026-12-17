<script setup lang="ts">
import { ArrowRight, CheckCircle2, MapPin, ShieldCheck, Store } from 'lucide-vue-next'

const { data: config } = usePublicConfig()
const { fetchStockSummary } = useProducts()

const brandName = computed(() => config.value?.company_name || 'i2ndstore')

const { data: summaryRes } = await useAsyncData('about-stock-summary', () => fetchStockSummary())
const summary = computed(() => summaryRes.value?.data ?? null)

useSeoMeta({
  title: () => `Tentang Kami — ${brandName.value}`,
  description: () =>
    config.value?.short_description ||
    'Pusat smartphone baru, second berkualitas, dan aksesoris original di berbagai cabang.',
})
</script>

<template>
  <div class="mx-auto max-w-4xl px-4 py-14 sm:px-6 lg:px-8">
    <div class="rounded-[32px] bg-[#f5f5f7] p-8 sm:p-12">
      <p class="text-xs font-bold uppercase tracking-[0.18em] text-neutral-500">Tentang Kami</p>
      <h1 class="mt-3 text-3xl font-extrabold tracking-tight text-[#1d1d1f] sm:text-4xl">
        {{ brandName }}
      </h1>
      <p class="mt-4 text-base leading-relaxed text-neutral-600">
        {{
          config?.short_description ||
          'Pusat smartphone baru, second berkualitas, dan aksesoris original di berbagai cabang. Kami membantu Anda menemukan perangkat terbaik dengan informasi ketersediaan yang jelas dan layanan cepat langsung melalui admin cabang.'
        }}
      </p>

      <div v-if="summary" class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl bg-white p-5">
          <Store class="h-5 w-5 text-[#1d1d1f]" />
          <div class="mt-3 text-2xl font-extrabold text-[#1d1d1f]">{{ summary.active_branches_count }}</div>
          <div class="text-xs font-medium text-neutral-500">Cabang Melayani</div>
        </div>
        <div class="rounded-2xl bg-white p-5">
          <CheckCircle2 class="h-5 w-5 text-emerald-600" />
          <div class="mt-3 text-2xl font-extrabold text-[#1d1d1f]">{{ summary.in_stock_products_count }}</div>
          <div class="text-xs font-medium text-neutral-500">Pilihan Produk Tersedia</div>
        </div>
        <div class="rounded-2xl bg-white p-5">
          <ShieldCheck class="h-5 w-5 text-blue-600" />
          <div class="mt-3 text-2xl font-extrabold text-[#1d1d1f]">Original</div>
          <div class="text-xs font-medium text-neutral-500">Produk Terjamin &amp; Bergaransi</div>
        </div>
      </div>

      <div class="mt-8 flex flex-wrap gap-3">
        <NuxtLink
          to="/produk"
          class="inline-flex items-center gap-2 rounded-full bg-[#1d1d1f] px-6 py-3 text-sm font-semibold text-white transition hover:bg-neutral-800"
        >
          Jelajahi Produk
          <ArrowRight class="h-4 w-4" />
        </NuxtLink>
        <NuxtLink
          to="/cabang"
          class="inline-flex items-center gap-2 rounded-full bg-white px-6 py-3 text-sm font-semibold text-[#1d1d1f] ring-1 ring-neutral-200 transition hover:bg-neutral-50"
        >
          <MapPin class="h-4 w-4" />
          Lokasi Cabang
        </NuxtLink>
      </div>
    </div>
  </div>
</template>
