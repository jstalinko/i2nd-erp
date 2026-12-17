<script setup lang="ts">
import { ArrowRight, Headphones, MapPin, Search, Smartphone, Sparkles, Tag } from 'lucide-vue-next'
import { normalizeApiError } from '~/composables/useApi'

const { data: config } = usePublicConfig()
const { fetchProducts, fetchCategories, fetchBrands } = useProducts()
const { fetchBranches } = useBranches()
const router = useRouter()

const searchKeyword = ref('')
const selectedBranchSlug = ref('')

const brandName = computed(() => config.value?.company_name || 'i2ndstore')

const { data: homeData, pending, error, refresh } = await useAsyncData('home-page-data', async () => {
  const [productsRes, categoriesRes, brandsRes, branchesRes] = await Promise.all([
    fetchProducts({ per_page: 8, sort: 'featured' }),
    fetchCategories(),
    fetchBrands(),
    fetchBranches(),
  ])

  return {
    products: productsRes.data ?? [],
    categories: categoriesRes.data ?? [],
    brands: brandsRes.data ?? [],
    branches: branchesRes.data ?? [],
  }
})

const spotlightProduct = computed(() => homeData.value?.products?.[0] ?? null)
const quickSuggestions = computed(() => {
  const brands = (homeData.value?.brands ?? []).slice(0, 4).map((b) => b.name)
  return brands.length > 0 ? brands : ['iPhone', 'Samsung', 'Xiaomi', 'Charger']
})

const errorMessage = computed(() => (error.value ? normalizeApiError(error.value) : null))

function handleSearchSubmit() {
  const query: Record<string, string> = {}
  if (searchKeyword.value.trim()) {
    query.q = searchKeyword.value.trim()
  }
  if (selectedBranchSlug.value) {
    query.branch = selectedBranchSlug.value
  }
  router.push({ path: '/produk', query })
}

function quickSearch(term: string) {
  router.push({ path: '/produk', query: { q: term } })
}

function categoryIcon(slug: string) {
  if (slug.includes('accessor') || slug.includes('aksesoris')) return Headphones
  if (slug.includes('used') || slug.includes('bekas')) return Sparkles
  if (slug.includes('phone') || slug.includes('smartphone')) return Smartphone
  return Tag
}

useSeoMeta({
  title: () => `${brandName.value} — Smartphone & Aksesoris Original`,
  description: () =>
    config.value?.short_description ||
    'Temukan smartphone baru, second berkualitas, dan aksesoris original di seluruh cabang i2ndstore.',
  ogTitle: () => brandName.value,
  ogDescription: () => config.value?.tagline || 'Temukan gadget impian Anda di cabang terdekat.',
})
</script>

<template>
  <div>
    <!-- Editorial iBox / Digimap-Inspired Hero -->
    <section class="relative overflow-hidden bg-[#f5f5f7]">
      <div class="pointer-events-none absolute -top-24 right-0 h-96 w-96 rounded-full bg-gradient-to-br from-sky-200/40 via-indigo-100/30 to-transparent blur-3xl" />
      <div class="pointer-events-none absolute -bottom-24 left-0 h-80 w-80 rounded-full bg-gradient-to-tr from-emerald-100/40 to-transparent blur-3xl" />

      <div class="relative mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8 lg:py-20">
        <div class="grid grid-cols-1 items-center gap-10 lg:grid-cols-12 lg:gap-12">
          <!-- Left: Editorial Copy & Seamless Pill Search -->
          <div class="lg:col-span-7">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-neutral-500">
              {{ brandName }}
            </p>
            <h1 class="mt-3 text-4xl font-extrabold leading-[1.08] tracking-tight text-[#1d1d1f] sm:text-5xl lg:text-[54px]">
              Temukan gadget impian di cabang terdekat.
            </h1>
            <p class="mt-4 max-w-xl text-base leading-relaxed text-neutral-600 sm:text-lg">
              Cek pilihan smartphone baru, second berkualitas, dan aksesoris original di seluruh toko {{ brandName }}.
            </p>

            <!-- Sleek Glass Pill Search -->
            <form
              class="mt-8 rounded-[28px] border border-neutral-200/90 bg-white p-2 shadow-[0_16px_40px_-20px_rgba(0,0,0,0.12)] transition focus-within:border-neutral-400 sm:flex sm:items-center sm:gap-2 sm:rounded-full"
              @submit.prevent="handleSearchSubmit"
            >
              <div class="relative flex-1">
                <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-neutral-400" />
                <input
                  v-model="searchKeyword"
                  type="search"
                  placeholder="Cari iPhone 15 Pro, Samsung A55, Charger..."
                  class="w-full rounded-full bg-transparent py-3 pl-11 pr-4 text-sm text-[#1d1d1f] placeholder-neutral-400 focus:outline-none"
                />
              </div>

              <div class="mt-2 border-t border-neutral-100 pt-2 sm:mt-0 sm:w-44 sm:border-l sm:border-t-0 sm:pl-2 sm:pt-0">
                <select
                  v-model="selectedBranchSlug"
                  aria-label="Pilih Cabang"
                  class="w-full cursor-pointer rounded-full bg-[#f5f5f7] px-3.5 py-2.5 text-xs font-semibold text-neutral-700 focus:outline-none sm:bg-transparent"
                >
                  <option value="">Semua Cabang</option>
                  <option
                    v-for="branch in homeData?.branches || []"
                    :key="branch.id"
                    :value="branch.slug"
                  >
                    {{ branch.name }}
                  </option>
                </select>
              </div>

              <button
                type="submit"
                class="mt-2 w-full rounded-full bg-[#1d1d1f] px-6 py-3 text-sm font-semibold text-white transition-all duration-200 hover:bg-neutral-800 sm:mt-0 sm:w-auto"
              >
                Cari
              </button>
            </form>

            <!-- Quick Trending Chips -->
            <div class="mt-4 flex flex-wrap items-center gap-2">
              <span class="text-xs font-medium text-neutral-400">Populer:</span>
              <button
                v-for="term in quickSuggestions"
                :key="term"
                type="button"
                class="rounded-full border border-neutral-200/80 bg-white/80 px-3 py-1 text-xs font-medium text-neutral-700 transition hover:border-neutral-400 hover:bg-white"
                @click="quickSearch(term)"
              >
                {{ term }}
              </button>
            </div>
          </div>

          <!-- Right: Spotlight Featured Card (Apple/iBox Bento Look) -->
          <div class="lg:col-span-5">
            <NuxtLink
              v-if="spotlightProduct"
              :to="`/produk/${spotlightProduct.slug}`"
              class="group block overflow-hidden rounded-[32px] bg-[#1d1d1f] p-6 text-white shadow-[0_30px_60px_-28px_rgba(0,0,0,0.35)] transition-all duration-500 ease-out hover:-translate-y-1 sm:p-7"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-semibold uppercase tracking-[0.16em] text-neutral-400">
                  Pilihan Utama
                </span>
                <CommonStockStatusBadge
                  :status="spotlightProduct.availability.stock_status"
                  :label="spotlightProduct.availability.stock_label"
                />
              </div>

              <h2 class="mt-2 text-2xl font-bold tracking-tight text-white">
                {{ spotlightProduct.name }}
              </h2>
              <p v-if="spotlightProduct.price" class="mt-1 text-sm font-medium text-neutral-300">
                Mulai dari <span class="font-bold text-white">{{ spotlightProduct.price.display }}</span>
              </p>

              <div class="mt-5 flex aspect-[4/3] items-center justify-center overflow-hidden rounded-2xl bg-white p-5">
                <img
                  :src="spotlightProduct.image || `https://placehold.co/600x450/f5f5f7/1d1d1f.png?text=${encodeURIComponent(spotlightProduct.name)}`"
                  :alt="spotlightProduct.name"
                  class="h-full w-full object-contain transition-transform duration-500 ease-out group-hover:scale-105"
                />
              </div>

              <div class="mt-5 flex items-center justify-between text-xs font-semibold text-white">
                <span class="inline-flex items-center gap-1.5 text-neutral-300">
                  <MapPin class="h-3.5 w-3.5 text-emerald-400" />
                  {{
                    spotlightProduct.availability.available_branches > 0
                      ? `Tersedia di ${spotlightProduct.availability.available_branches} cabang`
                      : 'Cek ketersediaan cabang'
                  }}
                </span>
                <span class="inline-flex items-center gap-1 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#1d1d1f] transition group-hover:bg-neutral-200">
                  Lihat Detail
                  <ArrowRight class="h-3.5 w-3.5 transition group-hover:translate-x-0.5" />
                </span>
              </div>
            </NuxtLink>

            <div
              v-else-if="pending"
              class="aspect-[4/4] animate-pulse rounded-[32px] bg-neutral-200/80"
            />
          </div>
        </div>
      </div>
    </section>

    <!-- Main Catalog Content -->
    <div class="mx-auto max-w-7xl space-y-16 px-4 py-14 sm:px-6 lg:px-8">
      <CommonStateMessage
        v-if="errorMessage"
        type="error"
        title="Gagal memuat katalog"
        :description="errorMessage"
        show-retry
        @retry="refresh()"
      />

      <template v-else>
        <!-- Category Showcase Strip (iBox Style) -->
        <section v-if="homeData?.categories?.length">
          <div class="flex items-end justify-between gap-4">
            <h2 class="text-2xl font-bold tracking-tight text-[#1d1d1f]">Kategori</h2>
            <NuxtLink
              to="/produk"
              class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 transition hover:text-blue-700"
            >
              Semua produk
              <ArrowRight class="h-3.5 w-3.5" />
            </NuxtLink>
          </div>

          <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
            <NuxtLink
              v-for="cat in homeData.categories"
              :key="cat.id"
              :to="`/kategori/${cat.slug}`"
              class="group flex items-center justify-between rounded-[22px] bg-[#f5f5f7] p-5 transition-all duration-300 ease-out hover:-translate-y-0.5 hover:bg-[#1d1d1f] hover:text-white"
            >
              <div class="flex items-center gap-3.5">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-white text-[#1d1d1f] shadow-sm transition group-hover:bg-white/15 group-hover:text-white">
                  <component :is="categoryIcon(cat.slug)" class="h-5 w-5" />
                </span>
                <div>
                  <div class="text-sm font-bold">{{ cat.name }}</div>
                  <div class="text-xs text-neutral-500 transition group-hover:text-neutral-300">
                    {{ cat.products_count }} produk
                  </div>
                </div>
              </div>
              <ArrowRight class="h-4 w-4 text-neutral-400 transition group-hover:translate-x-0.5 group-hover:text-white" />
            </NuxtLink>
          </div>
        </section>

        <!-- Minimalist Brand Pills -->
        <section v-if="homeData?.brands?.length">
          <h2 class="text-2xl font-bold tracking-tight text-[#1d1d1f]">Pilih Berdasarkan Brand</h2>
          <div class="no-scrollbar mt-5 flex gap-2.5 overflow-x-auto pb-1 sm:flex-wrap">
            <NuxtLink
              v-for="brand in homeData.brands"
              :key="brand.id"
              :to="`/brand/${brand.slug}`"
              class="inline-flex shrink-0 items-center gap-2 rounded-full border border-neutral-200 bg-white px-5 py-2.5 text-sm font-semibold text-[#1d1d1f] transition-all duration-200 hover:border-[#1d1d1f] hover:bg-[#1d1d1f] hover:text-white"
            >
              <span>{{ brand.name }}</span>
              <span class="text-xs opacity-60">{{ brand.products_count }}</span>
            </NuxtLink>
          </div>
        </section>

        <!-- Featured / Popular Products -->
        <section>
          <div class="flex items-end justify-between gap-4">
            <div>
              <h2 class="text-2xl font-bold tracking-tight text-[#1d1d1f] sm:text-3xl">
                Produk Pilihan
              </h2>
              <p class="mt-1 text-sm text-neutral-500">
                Pilih produk untuk melihat detail varian dan cabang terdekat.
              </p>
            </div>
            <NuxtLink
              to="/produk"
              class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-[#f5f5f7] px-4 py-2 text-xs font-semibold text-[#1d1d1f] transition hover:bg-neutral-200/80"
            >
              Lihat Semua
              <ArrowRight class="h-3.5 w-3.5" />
            </NuxtLink>
          </div>

          <div v-if="pending" class="mt-7 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <ProductCardSkeleton v-for="i in 4" :key="i" />
          </div>

          <div
            v-else-if="homeData?.products?.length"
            class="mt-7 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4"
          >
            <ProductCard
              v-for="product in homeData.products"
              :key="product.id"
              :product="product"
            />
          </div>

          <CommonStateMessage
            v-else
            class="mt-7"
            type="empty"
            title="Belum ada produk"
            description="Produk akan segera tersedia di katalog kami."
          />
        </section>
      </template>
    </div>

    <!-- Store Locator Band (Soft Gray Architectural Band like Digimap / Apple Store) -->
    <section v-if="homeData?.branches?.length" class="border-t border-neutral-100 bg-[#f5f5f7]/70 py-16">
      <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex items-end justify-between gap-4">
          <div>
            <h2 class="text-2xl font-bold tracking-tight text-[#1d1d1f] sm:text-3xl">
              Kunjungi Cabang {{ brandName }}
            </h2>
            <p class="mt-1 text-sm text-neutral-500">
              Temukan lokasi toko terdekat dan hubungi admin cabang langsung melalui WhatsApp.
            </p>
          </div>
          <NuxtLink
            to="/cabang"
            class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white px-4 py-2 text-xs font-semibold text-[#1d1d1f] shadow-sm ring-1 ring-neutral-200 transition hover:bg-neutral-50"
          >
            Semua Cabang
            <ArrowRight class="h-3.5 w-3.5" />
          </NuxtLink>
        </div>

        <div class="mt-8 grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
          <BranchCard
            v-for="branch in homeData.branches.slice(0, 6)"
            :key="branch.id"
            :branch="branch"
          />
        </div>
      </div>
    </section>
  </div>
</template>
