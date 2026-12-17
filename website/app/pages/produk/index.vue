<script setup lang="ts">
import { Clock, RotateCcw, Search, SlidersHorizontal } from 'lucide-vue-next'
import { normalizeApiError } from '~/composables/useApi'
import type { ApiMeta } from '~/types/api'
import type { Product } from '~/types/product'
import { formatIndonesianTimestamp } from '~/utils/whatsapp'

const route = useRoute()
const router = useRouter()
const { fetchCategories, fetchBrands } = useProducts()
const { fetchBranches } = useBranches()
const { searchProducts } = useSearch()

const keyword = ref(String(route.query.q || ''))
const selectedBranch = ref(String(route.query.branch || ''))
const selectedCity = ref(String(route.query.city || ''))
const selectedCategory = ref(String(route.query.category || ''))
const selectedBrand = ref(String(route.query.brand || ''))
const availableOnly = ref(route.query.available_only === 'true' || route.query.available_only === '1')
const sort = ref(String(route.query.sort || 'featured'))
const page = ref(Math.max(1, Number(route.query.page || 1)))

const { data: filtersData } = await useAsyncData('catalog-filter-options', async () => {
  const [catRes, brandRes, branchRes] = await Promise.all([
    fetchCategories(),
    fetchBrands(),
    fetchBranches(),
  ])
  return {
    categories: catRes.data ?? [],
    brands: brandRes.data ?? [],
    branches: branchRes.data ?? [],
    cities: branchRes.meta?.cities ?? [],
  }
})

const products = ref<Product[]>([])
const meta = ref<ApiMeta>({})
const loading = ref(false)
const errorMsg = ref<string | null>(null)

async function loadResults() {
  loading.value = true
  errorMsg.value = null
  try {
    const res = await searchProducts({
      q: keyword.value.trim() || undefined,
      branch: selectedBranch.value || undefined,
      city: selectedCity.value || undefined,
      category: selectedCategory.value || undefined,
      brand: selectedBrand.value || undefined,
      available_only: availableOnly.value ? true : undefined,
      sort: sort.value || 'featured',
      page: page.value,
      per_page: 12,
    })
    products.value = res.data?.products ?? []
    meta.value = res.meta ?? {}
  } catch (err) {
    errorMsg.value = normalizeApiError(err)
    products.value = []
  } finally {
    loading.value = false
  }
}

// Initial SSR fetch
const { data: initialData, error: initialError } = await useAsyncData(
  () => `products-search-${route.fullPath}`,
  () =>
    searchProducts({
      q: keyword.value.trim() || undefined,
      branch: selectedBranch.value || undefined,
      city: selectedCity.value || undefined,
      category: selectedCategory.value || undefined,
      brand: selectedBrand.value || undefined,
      available_only: availableOnly.value ? true : undefined,
      sort: sort.value || 'featured',
      page: page.value,
      per_page: 12,
    }),
)

if (initialError.value) {
  errorMsg.value = normalizeApiError(initialError.value)
} else if (initialData.value) {
  products.value = initialData.value.data?.products ?? []
  meta.value = initialData.value.meta ?? {}
}

let debounceTimer: ReturnType<typeof setTimeout> | null = null

function syncQueryAndFetch(resetPage = true) {
  if (resetPage) page.value = 1

  const query: Record<string, string> = {}
  if (keyword.value.trim()) query.q = keyword.value.trim()
  if (selectedBranch.value) query.branch = selectedBranch.value
  if (selectedCity.value) query.city = selectedCity.value
  if (selectedCategory.value) query.category = selectedCategory.value
  if (selectedBrand.value) query.brand = selectedBrand.value
  if (availableOnly.value) query.available_only = 'true'
  if (sort.value && sort.value !== 'featured') query.sort = sort.value
  if (page.value > 1) query.page = String(page.value)

  router.replace({ query })
  loadResults()
}

watch(keyword, () => {
  if (debounceTimer) clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => {
    syncQueryAndFetch(true)
  }, 400)
})

watch([selectedBranch, selectedCity, selectedCategory, selectedBrand, availableOnly, sort], () => {
  syncQueryAndFetch(true)
})

function goToPage(target: number) {
  page.value = target
  syncQueryAndFetch(false)
  if (import.meta.client) {
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }
}

function resetFilters() {
  keyword.value = ''
  selectedBranch.value = ''
  selectedCity.value = ''
  selectedCategory.value = ''
  selectedBrand.value = ''
  availableOnly.value = false
  sort.value = 'featured'
  page.value = 1
  syncQueryAndFetch(false)
}

const hasActiveFilters = computed(
  () =>
    keyword.value.trim() !== '' ||
    selectedBranch.value !== '' ||
    selectedCity.value !== '' ||
    selectedCategory.value !== '' ||
    selectedBrand.value !== '' ||
    availableOnly.value,
)

useSeoMeta({
  title: 'Katalog & Pencarian Produk — i2ndstore',
  description: 'Cari dan filter produk handphone serta aksesoris berdasarkan cabang, kota, brand, dan kategori.',
})
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <!-- Header -->
    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 class="text-3xl font-extrabold tracking-tight text-[#1d1d1f] sm:text-4xl">
          Semua Produk
        </h1>
        <p class="mt-1 text-sm text-neutral-500">
          Cari dan pilih produk sesuai cabang, kategori, atau brand pilihan Anda.
        </p>
      </div>
      <div
        v-if="meta.stock_as_of"
        class="inline-flex items-center gap-1.5 text-xs font-medium text-neutral-400"
      >
        <Clock class="h-3.5 w-3.5" />
        {{ formatIndonesianTimestamp(meta.stock_as_of) }}
      </div>
    </div>

    <!-- Search & Filters Panel -->
    <div class="mt-6 rounded-[24px] bg-[#f5f5f7] p-4 sm:p-5">
      <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
        <!-- Debounced Search Input -->
        <div class="relative md:col-span-5">
          <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-neutral-400" />
          <input
            v-model="keyword"
            type="search"
            placeholder="Cari iPhone, Samsung, Xiaomi, atau aksesoris..."
            class="w-full rounded-full border border-neutral-200/80 bg-white py-2.5 pl-11 pr-4 text-sm text-[#1d1d1f] transition focus:border-[#1d1d1f] focus:outline-none"
          />
        </div>

        <!-- Branch Filter -->
        <div class="md:col-span-3">
          <select
            v-model="selectedBranch"
            aria-label="Filter Cabang"
            class="w-full rounded-full border border-neutral-200/80 bg-white px-4 py-2.5 text-sm font-medium text-neutral-700 focus:border-[#1d1d1f] focus:outline-none"
          >
            <option value="">Semua Cabang</option>
            <option
              v-for="b in filtersData?.branches || []"
              :key="b.id"
              :value="b.slug"
            >
              {{ b.name }}
            </option>
          </select>
        </div>

        <!-- Category Filter -->
        <div class="md:col-span-2">
          <select
            v-model="selectedCategory"
            aria-label="Filter Kategori"
            class="w-full rounded-full border border-neutral-200/80 bg-white px-4 py-2.5 text-sm font-medium text-neutral-700 focus:border-[#1d1d1f] focus:outline-none"
          >
            <option value="">Semua Kategori</option>
            <option
              v-for="c in filtersData?.categories || []"
              :key="c.id"
              :value="c.slug"
            >
              {{ c.name }}
            </option>
          </select>
        </div>

        <!-- Brand Filter -->
        <div class="md:col-span-2">
          <select
            v-model="selectedBrand"
            aria-label="Filter Brand"
            class="w-full rounded-full border border-neutral-200/80 bg-white px-4 py-2.5 text-sm font-medium text-neutral-700 focus:border-[#1d1d1f] focus:outline-none"
          >
            <option value="">Semua Brand</option>
            <option
              v-for="br in filtersData?.brands || []"
              :key="br.id"
              :value="br.slug"
            >
              {{ br.name }}
            </option>
          </select>
        </div>
      </div>

      <!-- Second Filter Row -->
      <div class="mt-3.5 flex flex-wrap items-center justify-between gap-3 border-t border-neutral-200/70 pt-3.5">
        <div class="flex flex-wrap items-center gap-3">
          <select
            v-if="filtersData?.cities?.length"
            v-model="selectedCity"
            aria-label="Filter Kota"
            class="rounded-full border border-neutral-200/80 bg-white px-3.5 py-1.5 text-xs font-medium text-neutral-700 focus:border-[#1d1d1f] focus:outline-none"
          >
            <option value="">Semua Kota</option>
            <option v-for="c in filtersData.cities" :key="c" :value="c">{{ c }}</option>
          </select>

          <label class="inline-flex cursor-pointer items-center gap-2 rounded-full bg-white px-3.5 py-1.5 text-xs font-semibold text-neutral-700 ring-1 ring-neutral-200/80">
            <input
              v-model="availableOnly"
              type="checkbox"
              class="h-3.5 w-3.5 rounded border-neutral-300 text-[#1d1d1f] focus:ring-[#1d1d1f]"
            />
            Hanya tersedia
          </label>

          <button
            v-if="hasActiveFilters"
            type="button"
            class="inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50"
            @click="resetFilters"
          >
            <RotateCcw class="h-3.5 w-3.5" />
            Reset
          </button>
        </div>

        <div class="flex items-center gap-2">
          <SlidersHorizontal class="h-3.5 w-3.5 text-neutral-400" />
          <select
            v-model="sort"
            aria-label="Urutkan"
            class="rounded-full border border-neutral-200/80 bg-white px-3.5 py-1.5 text-xs font-semibold text-neutral-700 focus:border-[#1d1d1f] focus:outline-none"
          >
            <option value="featured">Paling Populer</option>
            <option value="newest">Terbaru</option>
            <option value="price_asc">Harga Terendah</option>
            <option value="price_desc">Harga Tertinggi</option>
            <option value="name_asc">Nama A - Z</option>
            <option value="name_desc">Nama Z - A</option>
          </select>
        </div>
      </div>
    </div>

    <!-- Result Count -->
    <div class="mt-5 flex items-center justify-between text-xs font-medium text-slate-500">
      <span v-if="!loading && meta.total !== undefined">
        Menampilkan {{ products.length }} dari {{ meta.total }} produk
      </span>
      <span v-else-if="loading">Memuat produk...</span>
    </div>

    <!-- States & Grid -->
    <div v-if="loading" class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
      <ProductCardSkeleton v-for="i in 8" :key="i" />
    </div>

    <CommonStateMessage
      v-else-if="errorMsg"
      class="mt-6"
      type="error"
      title="Terjadi kesalahan saat mencari produk"
      :description="errorMsg"
      show-retry
      @retry="loadResults()"
    />

    <div
      v-else-if="products.length > 0"
      class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4"
    >
      <ProductCard
        v-for="product in products"
        :key="product.id"
        :product="product"
      />
    </div>

    <CommonStateMessage
      v-else
      class="mt-6"
      type="empty"
      title="Produk tidak ditemukan"
      description="Coba ubah kata kunci pencarian atau hapus beberapa filter cabang/brand."
    >
      <button
        v-if="hasActiveFilters"
        type="button"
        class="mt-4 rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
        @click="resetFilters"
      >
        Tampilkan Semua Produk
      </button>
    </CommonStateMessage>

    <!-- Pagination -->
    <div
      v-if="!loading && (meta.last_page || 1) > 1"
      class="mt-10 flex items-center justify-center gap-2"
    >
      <button
        type="button"
        :disabled="(meta.current_page || 1) <= 1"
        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
        @click="goToPage((meta.current_page || 1) - 1)"
      >
        Sebelumnya
      </button>
      <span class="px-3 text-sm font-semibold text-slate-600">
        Halaman {{ meta.current_page }} / {{ meta.last_page }}
      </span>
      <button
        type="button"
        :disabled="(meta.current_page || 1) >= (meta.last_page || 1)"
        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
        @click="goToPage((meta.current_page || 1) + 1)"
      >
        Berikutnya
      </button>
    </div>
  </div>
</template>
