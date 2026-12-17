<script setup lang="ts">
import {
  ChevronRight,
  Clock,
  ExternalLink,
  Info,
  MapPin,
  MessageCircle,
  Phone,
  Store,
} from 'lucide-vue-next'
import { normalizeApiError } from '~/composables/useApi'
import type { ProductVariant } from '~/types/product'
import { buildBranchProductWhatsappUrl, formatIndonesianTimestamp } from '~/utils/whatsapp'

const route = useRoute()
const runtimeConfig = useRuntimeConfig()
const { fetchProductDetail, fetchProductAvailability } = useProducts()

const slug = computed(() => String(route.params.slug || ''))
const selectedVariantId = ref<number | null>(null)
const selectedImageIndex = ref(0)
const branchCityFilter = ref('')

const { data: productRes, pending, error, refresh } = await useAsyncData(
  () => `product-detail-${slug.value}`,
  () => fetchProductDetail(slug.value),
)

const product = computed(() => productRes.value?.data ?? null)

watch(
  product,
  (p) => {
    if (p && p.variants.length > 0 && selectedVariantId.value === null) {
      // Auto-select first in-stock variant, or first variant
      const picked = p.variants.find((v) => v.availability.in_stock) ?? p.variants[0]
      if (picked) {
        selectedVariantId.value = picked.id
      }
    }
  },
  { immediate: true },
)

const selectedVariant = computed<ProductVariant | null>(() => {
  if (!product.value || product.value.variants.length === 0) return null
  return product.value.variants.find((v) => v.id === selectedVariantId.value) ?? product.value.variants[0] ?? null
})

const {
  data: availabilityRes,
  pending: availPending,
  error: availError,
  refresh: refreshAvail,
} = await useAsyncData(
  () => `product-availability-${slug.value}-${selectedVariantId.value ?? 'all'}`,
  () =>
    fetchProductAvailability(slug.value, {
      variant_id: selectedVariantId.value ?? undefined,
    }),
  {
    watch: [selectedVariantId],
  },
)

const availabilityData = computed(() => availabilityRes.value?.data ?? null)
const stockAsOf = computed(() => availabilityRes.value?.meta?.stock_as_of ?? productRes.value?.meta?.stock_as_of ?? null)
const disclaimer = computed(
  () =>
    availabilityRes.value?.meta?.disclaimer ||
    'Status ketersediaan stok dapat berubah sewaktu-waktu. Silakan konfirmasi kepada admin cabang melalui WhatsApp sebelum berkunjung.',
)

const availableCities = computed(() => {
  const branches = availabilityData.value?.branches ?? []
  return [...new Set(branches.map((b) => b.city).filter(Boolean))].sort()
})

const filteredBranches = computed(() => {
  const branches = availabilityData.value?.branches ?? []
  if (!branchCityFilter.value) return branches
  return branches.filter((b) => b.city === branchCityFilter.value)
})

const activePrice = computed(() => {
  if (selectedVariant.value?.price) return selectedVariant.value.price
  return product.value?.price ?? null
})

const imageFailed = ref(false)
watch(selectedImageIndex, () => {
  imageFailed.value = false
})

const placeholderImageUrl = computed(() => {
  const label = (product.value?.name || 'Produk').slice(0, 32)
  return `https://placehold.co/600x450/f1f5f9/334155.png?text=${encodeURIComponent(label)}`
})

const activeImageUrl = computed(() => {
  if (imageFailed.value) return placeholderImageUrl.value
  const list = product.value?.images ?? []
  return list[selectedImageIndex.value]?.url || product.value?.image || placeholderImageUrl.value
})

const productCanonicalUrl = computed(() => {
  const base = String(runtimeConfig.public.siteUrl || '').replace(/\/$/, '')
  return `${base}/produk/${slug.value}`
})

function branchWhatsappLink(branchWhatsapp: string | null, branchName: string): string | null {
  if (!product.value) return null
  return buildBranchProductWhatsappUrl({
    whatsapp: branchWhatsapp,
    branchName,
    productName: product.value.name,
    variantName: selectedVariant.value?.variant_name,
    productUrl: productCanonicalUrl.value,
  })
}

const errorMessage = computed(() => (error.value ? normalizeApiError(error.value) : null))

useSeoMeta({
  title: () => (product.value ? `${product.value.name} — Cek Stok Cabang` : 'Detail Produk'),
  description: () =>
    product.value
      ? `Cek harga dan ketersediaan ${product.value.name}${product.value.brand ? ` (${product.value.brand.name})` : ''} di seluruh cabang kami. Hubungi admin cabang langsung via WhatsApp.`
      : 'Detail produk dan ketersediaan cabang.',
  ogTitle: () => product.value?.name || 'Detail Produk',
  ogDescription: () => product.value?.description || 'Cek ketersediaan produk di seluruh cabang kami.',
  ogImage: () => product.value?.image || undefined,
})

useHead({
  link: [{ rel: 'canonical', href: productCanonicalUrl }],
})
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <!-- Breadcrumbs -->
    <nav class="flex flex-wrap items-center gap-1.5 text-xs font-medium text-slate-500">
      <NuxtLink to="/" class="hover:text-slate-900">Beranda</NuxtLink>
      <ChevronRight class="h-3.5 w-3.5" />
      <NuxtLink to="/produk" class="hover:text-slate-900">Produk</NuxtLink>
      <template v-if="product?.category">
        <ChevronRight class="h-3.5 w-3.5" />
        <NuxtLink :to="`/kategori/${product.category.slug}`" class="hover:text-slate-900">
          {{ product.category.name }}
        </NuxtLink>
      </template>
      <template v-if="product">
        <ChevronRight class="h-3.5 w-3.5" />
        <span class="font-semibold text-slate-900">{{ product.name }}</span>
      </template>
    </nav>

    <!-- Loading -->
    <div v-if="pending" class="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-12">
      <div class="aspect-square animate-pulse rounded-3xl bg-slate-200 lg:col-span-5" />
      <div class="space-y-4 lg:col-span-7">
        <div class="h-8 w-2/3 animate-pulse rounded bg-slate-200" />
        <div class="h-10 w-1/3 animate-pulse rounded bg-slate-200" />
        <div class="h-32 w-full animate-pulse rounded-2xl bg-slate-100" />
      </div>
    </div>

    <!-- Error -->
    <CommonStateMessage
      v-else-if="errorMessage || !product"
      class="mt-8"
      type="error"
      title="Produk tidak ditemukan"
      :description="errorMessage || 'Produk yang Anda cari mungkin sudah tidak tersedia.'"
      show-retry
      @retry="refresh()"
    >
      <NuxtLink
        to="/produk"
        class="mt-3 text-sm font-semibold text-slate-700 underline hover:text-slate-900"
      >
        Kembali ke katalog produk
      </NuxtLink>
    </CommonStateMessage>

    <!-- Product Detail -->
    <template v-else>
    <div class="mt-6 grid grid-cols-1 gap-8 lg:grid-cols-12 lg:gap-12">
        <!-- Sticky Visual Stage (iBox / Apple Configurator Style) -->
        <div class="lg:col-span-6">
          <div class="lg:sticky lg:top-24">
            <div class="overflow-hidden rounded-[28px] bg-[#f5f5f7] p-4 sm:p-6">
              <div class="flex aspect-[4/3] items-center justify-center overflow-hidden rounded-2xl bg-white p-6">
                <img
                  :src="activeImageUrl"
                  :alt="product.images?.[selectedImageIndex]?.alt_text || product.name"
                  class="h-full w-full object-contain transition duration-500 ease-out"
                  @error="imageFailed = true"
                />
              </div>

              <div v-if="product.images && product.images.length > 1" class="mt-4 flex gap-2.5 overflow-x-auto pb-1">
                <button
                  v-for="(img, idx) in product.images"
                  :key="img.id ?? img.url"
                  type="button"
                  class="h-16 w-16 shrink-0 overflow-hidden rounded-2xl border-2 bg-white p-1.5 transition"
                  :class="selectedImageIndex === idx ? 'border-[#1d1d1f]' : 'border-transparent opacity-70 hover:opacity-100'"
                  @click="selectedImageIndex = idx"
                >
                  <img :src="img.url" :alt="img.alt_text" class="h-full w-full object-contain" />
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Product Summary & Apple-Style Variant Picker -->
        <div class="space-y-6 lg:col-span-6">
          <div class="border-b border-neutral-100 pb-6">
            <div class="flex flex-wrap items-center gap-2">
              <NuxtLink
                v-if="product.brand"
                :to="`/brand/${product.brand.slug}`"
                class="rounded-full bg-[#f5f5f7] px-3 py-1 text-xs font-semibold text-neutral-700 transition hover:bg-neutral-200"
              >
                {{ product.brand.name }}
              </NuxtLink>
              <NuxtLink
                v-if="product.category"
                :to="`/kategori/${product.category.slug}`"
                class="rounded-full bg-[#f5f5f7] px-3 py-1 text-xs font-medium text-neutral-500 transition hover:bg-neutral-200"
              >
                {{ product.category.name }}
              </NuxtLink>
              <CommonStockStatusBadge
                :status="(selectedVariant?.availability || product.availability).stock_status"
                :label="(selectedVariant?.availability || product.availability).stock_label"
                size="md"
              />
            </div>

            <h1 class="mt-4 text-3xl font-extrabold tracking-tight text-[#1d1d1f] sm:text-4xl">
              {{ product.name }}
            </h1>

            <div class="mt-4">
              <p v-if="activePrice" class="text-2xl font-bold tracking-tight text-[#1d1d1f] sm:text-3xl">
                {{ activePrice.display }}
              </p>
              <p v-else class="text-lg font-semibold text-neutral-500">
                Hubungi admin untuk informasi harga
              </p>
            </div>
          </div>

          <!-- Variant Selector (Locked Decision #4: variants[]) -->
          <div v-if="product.variants.length > 0" class="space-y-3">
            <h2 class="text-sm font-bold text-[#1d1d1f]">Pilih Varian</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <button
                v-for="variant in product.variants"
                :key="variant.id"
                type="button"
                class="flex flex-col rounded-2xl border p-4 text-left transition-all duration-200"
                :class="
                  selectedVariant?.id === variant.id
                    ? 'border-[#1d1d1f] bg-[#f5f5f7]/60 ring-1 ring-[#1d1d1f]'
                    : 'border-neutral-200 bg-white hover:border-neutral-400'
                "
                @click="selectedVariantId = variant.id"
              >
                <div class="flex items-start justify-between gap-2">
                  <span class="text-sm font-bold text-[#1d1d1f]">{{ variant.variant_name }}</span>
                  <span
                    class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                    :class="
                      variant.condition === 'NEW'
                        ? 'bg-sky-50 text-sky-700'
                        : 'bg-amber-50 text-amber-700'
                    "
                  >
                    {{ variant.condition_label }}
                  </span>
                </div>
                <div class="mt-1 flex flex-wrap gap-x-2 text-xs text-neutral-500">
                  <span v-if="variant.capacity">{{ variant.capacity }}</span>
                  <span v-if="variant.color">{{ variant.color }}</span>
                </div>
                <div class="mt-3 flex items-center justify-between gap-2">
                  <span class="text-sm font-bold text-[#1d1d1f]">
                    {{ variant.price ? variant.price.display : 'Hubungi admin' }}
                  </span>
                  <CommonStockStatusBadge
                    :status="variant.availability.stock_status"
                    :label="variant.availability.stock_label"
                  />
                </div>
              </button>
            </div>
          </div>

          <!-- Description & Specifications -->
          <div
            v-if="product.description || (product.specifications && Object.keys(product.specifications).length > 0)"
            class="space-y-4 rounded-[24px] bg-[#f5f5f7] p-6"
          >
            <div v-if="product.description">
              <h2 class="text-sm font-bold text-[#1d1d1f]">Tentang Produk</h2>
              <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-neutral-600">
                {{ product.description }}
              </p>
            </div>

            <div v-if="product.specifications && Object.keys(product.specifications).length > 0">
              <h2 class="text-sm font-bold text-[#1d1d1f]">Spesifikasi</h2>
              <dl class="mt-2 divide-y divide-neutral-200/70 rounded-2xl bg-white px-4">
                <div
                  v-for="(val, key) in product.specifications"
                  :key="key"
                  class="grid grid-cols-3 gap-3 py-3 text-xs sm:text-sm"
                >
                  <dt class="font-medium text-neutral-500">{{ key }}</dt>
                  <dd class="col-span-2 font-semibold text-[#1d1d1f]">{{ val }}</dd>
                </div>
              </dl>
            </div>
          </div>
        </div>
      </div>

      <!-- Branch Stock Availability Section (Core Feature — Status Only, No Unit Counts) -->
      <section class="mt-12">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl">
              Ketersediaan di Cabang
            </h2>
            <p class="mt-1 text-sm text-slate-500">
              Menampilkan status stok untuk
              <span class="font-semibold text-slate-800">
                {{ product.name }}{{ selectedVariant ? ` — ${selectedVariant.variant_name}` : '' }}
              </span>.
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <select
              v-if="availableCities.length > 1"
              v-model="branchCityFilter"
              aria-label="Filter Kota Cabang"
              class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 focus:border-slate-900 focus:outline-none"
            >
              <option value="">Semua Kota</option>
              <option v-for="c in availableCities" :key="c" :value="c">{{ c }}</option>
            </select>

            <span v-if="stockAsOf" class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-500">
              <Clock class="h-3.5 w-3.5" />
              {{ formatIndonesianTimestamp(stockAsOf) }}
            </span>
          </div>
        </div>

        <!-- Disclaimer Banner -->
        <div class="mt-4 flex items-start gap-2.5 rounded-2xl border border-sky-200/80 bg-sky-50/70 px-4 py-3 text-xs text-sky-900">
          <Info class="mt-0.5 h-4 w-4 shrink-0 text-sky-600" />
          <p>{{ disclaimer }}</p>
        </div>

        <!-- Availability Loading -->
        <div v-if="availPending" class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
          <div v-for="i in 4" :key="i" class="h-40 animate-pulse rounded-2xl bg-slate-200/70" />
        </div>

        <!-- Availability Error -->
        <CommonStateMessage
          v-else-if="availError"
          class="mt-5"
          type="error"
          title="Gagal memuat ketersediaan cabang"
          :description="normalizeApiError(availError)"
          show-retry
          @retry="refreshAvail()"
        />

        <!-- Branch Availability Cards -->
        <div v-else-if="filteredBranches.length > 0" class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
          <div
            v-for="branch in filteredBranches"
            :key="branch.branch_id"
            class="flex flex-col justify-between rounded-2xl border bg-white p-5 transition"
            :class="branch.in_stock ? 'border-slate-200 shadow-sm' : 'border-slate-200/70 bg-slate-50/60 opacity-80'"
          >
            <div>
              <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                  <span
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                    :class="branch.in_stock ? 'bg-slate-900 text-white' : 'bg-slate-200 text-slate-500'"
                  >
                    <Store class="h-5 w-5" />
                  </span>
                  <div>
                    <NuxtLink
                      :to="`/cabang/${branch.branch_slug}`"
                      class="text-base font-bold text-slate-900 hover:text-sky-700"
                    >
                      {{ branch.branch_name }}
                    </NuxtLink>
                    <p class="text-xs font-medium text-slate-500">{{ branch.city }}, {{ branch.province }}</p>
                  </div>
                </div>
                <CommonStockStatusBadge
                  :status="branch.stock_status"
                  :label="branch.stock_label"
                  size="md"
                />
              </div>

              <div class="mt-4 space-y-1.5 text-xs text-slate-600 sm:text-sm">
                <p class="flex items-start gap-2">
                  <MapPin class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                  <span>{{ branch.address }}</span>
                </p>
                <p v-if="branch.phone" class="flex items-center gap-2">
                  <Phone class="h-4 w-4 shrink-0 text-slate-400" />
                  <span>{{ branch.phone }}</span>
                </p>
              </div>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-neutral-100 pt-4">
              <a
                v-if="branch.in_stock && branchWhatsappLink(branch.whatsapp, branch.branch_name)"
                :href="branchWhatsappLink(branch.whatsapp, branch.branch_name)!"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex flex-1 items-center justify-center gap-2 rounded-full bg-emerald-600 px-5 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-700 sm:text-sm"
              >
                <MessageCircle class="h-4 w-4" />
                Tanya via WhatsApp
              </a>
              <span
                v-else-if="!branch.in_stock"
                class="inline-flex flex-1 items-center justify-center rounded-full bg-[#f5f5f7] px-4 py-2.5 text-xs font-medium text-neutral-500"
              >
                Stok sedang tidak tersedia di cabang ini
              </span>
              <span
                v-else
                class="inline-flex flex-1 items-center justify-center rounded-full bg-[#f5f5f7] px-4 py-2.5 text-xs font-medium text-neutral-500"
              >
                Kontak WhatsApp cabang belum diatur
              </span>

              <a
                v-if="branch.google_maps_url"
                :href="branch.google_maps_url"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1.5 rounded-full border border-neutral-200 bg-white px-4 py-2.5 text-xs font-semibold text-neutral-700 transition hover:bg-[#f5f5f7] sm:text-sm"
              >
                <ExternalLink class="h-4 w-4" />
                Lokasi
              </a>
            </div>
          </div>
        </div>

        <CommonStateMessage
          v-else
          class="mt-5"
          type="empty"
          title="Belum ada data cabang"
          description="Tidak ada cabang yang cocok dengan filter kota yang dipilih."
        />
      </section>
    </template>
  </div>
</template>
