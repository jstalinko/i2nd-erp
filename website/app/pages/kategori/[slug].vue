<script setup lang="ts">
import { ChevronRight, Search } from 'lucide-vue-next'
import { normalizeApiError } from '~/composables/useApi'

const route = useRoute()
const { fetchCategories, fetchProducts } = useProducts()
const { fetchBranches } = useBranches()

const slug = computed(() => String(route.params.slug || ''))
const searchKeyword = ref('')
const debouncedKeyword = ref('')
const selectedBranch = ref('')
const availableOnly = ref(false)
const page = ref(1)

let timer: ReturnType<typeof setTimeout> | null = null
watch(searchKeyword, (val) => {
  if (timer) clearTimeout(timer)
  timer = setTimeout(() => {
    debouncedKeyword.value = val.trim()
    page.value = 1
  }, 400)
})

watch([selectedBranch, availableOnly], () => {
  page.value = 1
})

const { data: metaData } = await useAsyncData('category-page-meta', async () => {
  const [cats, branches] = await Promise.all([fetchCategories(), fetchBranches()])
  return {
    categories: cats.data ?? [],
    branches: branches.data ?? [],
  }
})

const currentCategory = computed(() =>
  (metaData.value?.categories ?? []).find((c) => c.slug === slug.value) ?? null,
)

const { data: productsRes, pending, error, refresh } = await useAsyncData(
  () => `category-products-${slug.value}-${debouncedKeyword.value}-${selectedBranch.value}-${availableOnly.value}-${page.value}`,
  () =>
    fetchProducts({
      category: slug.value,
      q: debouncedKeyword.value || undefined,
      branch: selectedBranch.value || undefined,
      available_only: availableOnly.value ? true : undefined,
      page: page.value,
      per_page: 12,
    }),
  {
    watch: [slug, debouncedKeyword, selectedBranch, availableOnly, page],
  },
)

const products = computed(() => productsRes.value?.data ?? [])
const meta = computed(() => productsRes.value?.meta ?? {})
const errorMessage = computed(() => (error.value ? normalizeApiError(error.value) : null))

useSeoMeta({
  title: () => (currentCategory.value ? `Kategori ${currentCategory.value.name} — Katalog Cabang` : 'Kategori Produk'),
  description: () => `Daftar produk kategori ${currentCategory.value?.name || slug.value} yang tersedia di seluruh cabang kami.`,
})
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <nav class="flex items-center gap-1.5 text-xs font-medium text-slate-500">
      <NuxtLink to="/" class="hover:text-slate-900">Beranda</NuxtLink>
      <ChevronRight class="h-3.5 w-3.5" />
      <NuxtLink to="/produk" class="hover:text-slate-900">Produk</NuxtLink>
      <ChevronRight class="h-3.5 w-3.5" />
      <span class="font-semibold text-slate-900">{{ currentCategory?.name || slug }}</span>
    </nav>

    <div class="mt-4">
      <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
        {{ currentCategory?.name || slug }}
      </h1>
      <p class="mt-1 text-sm text-slate-500">
        Telusuri produk dalam kategori ini dan cek ketersediaan pada cabang terdekat.
      </p>
    </div>

    <!-- Filters -->
    <div class="mt-6 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-center">
      <div class="relative flex-1">
        <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
        <input
          v-model="searchKeyword"
          type="search"
          placeholder="Cari di kategori ini..."
          class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-4 text-sm focus:border-slate-900 focus:bg-white focus:outline-none"
        />
      </div>
      <select
        v-model="selectedBranch"
        aria-label="Filter Cabang"
        class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700"
      >
        <option value="">Semua Cabang</option>
        <option v-for="b in metaData?.branches || []" :key="b.id" :value="b.slug">{{ b.name }}</option>
      </select>
      <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-700">
        <input v-model="availableOnly" type="checkbox" class="h-4 w-4 rounded border-slate-300" />
        Hanya tersedia
      </label>
    </div>

    <div v-if="pending" class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
      <ProductCardSkeleton v-for="i in 4" :key="i" />
    </div>

    <CommonStateMessage
      v-else-if="errorMessage"
      class="mt-6"
      type="error"
      title="Gagal memuat produk kategori"
      :description="errorMessage"
      show-retry
      @retry="refresh()"
    />

    <div v-else-if="products.length > 0" class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
      <ProductCard v-for="product in products" :key="product.id" :product="product" />
    </div>

    <CommonStateMessage
      v-else
      class="mt-6"
      type="empty"
      title="Tidak ada produk ditemukan"
      description="Belum ada produk yang cocok dengan filter kategori ini."
    />

    <div v-if="!pending && (meta.last_page || 1) > 1" class="mt-8 flex items-center justify-center gap-3">
      <button
        type="button"
        :disabled="page <= 1"
        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 disabled:opacity-40"
        @click="page--"
      >
        Sebelumnya
      </button>
      <span class="text-sm font-semibold text-slate-600">Halaman {{ meta.current_page }} / {{ meta.last_page }}</span>
      <button
        type="button"
        :disabled="page >= (meta.last_page || 1)"
        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 disabled:opacity-40"
        @click="page++"
      >
        Berikutnya
      </button>
    </div>
  </div>
</template>
