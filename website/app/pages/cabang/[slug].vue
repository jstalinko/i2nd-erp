<script setup lang="ts">
import { ChevronRight, Clock, ExternalLink, MapPin, MessageCircle, Phone, Search, Store } from 'lucide-vue-next'
import { normalizeApiError } from '~/composables/useApi'
import { buildBranchGeneralWhatsappUrl } from '~/utils/whatsapp'

const route = useRoute()
const runtimeConfig = useRuntimeConfig()
const { fetchBranchDetail } = useBranches()
const { fetchProducts } = useProducts()

const slug = computed(() => String(route.params.slug || ''))
const searchKeyword = ref('')
const debouncedKeyword = ref('')
const page = ref(1)

let timer: ReturnType<typeof setTimeout> | null = null
watch(searchKeyword, (val) => {
  if (timer) clearTimeout(timer)
  timer = setTimeout(() => {
    debouncedKeyword.value = val.trim()
    page.value = 1
  }, 400)
})

const { data: branchRes, pending: branchPending, error: branchError, refresh: refreshBranch } = await useAsyncData(
  () => `branch-detail-${slug.value}`,
  () => fetchBranchDetail(slug.value),
)

const branch = computed(() => branchRes.value?.data ?? null)

const { data: productsRes, pending: productsPending, error: productsError, refresh: refreshProducts } = await useAsyncData(
  () => `branch-products-${slug.value}-${debouncedKeyword.value}-${page.value}`,
  () =>
    fetchProducts({
      branch: slug.value,
      available_only: true,
      q: debouncedKeyword.value || undefined,
      page: page.value,
      per_page: 12,
    }),
  {
    watch: [slug, debouncedKeyword, page],
  },
)

const products = computed(() => productsRes.value?.data ?? [])
const meta = computed(() => productsRes.value?.meta ?? {})

const dayLabels: Record<string, string> = {
  monday: 'Senin',
  tuesday: 'Selasa',
  wednesday: 'Rabu',
  thursday: 'Kamis',
  friday: 'Jumat',
  saturday: 'Sabtu',
  sunday: 'Minggu',
}

const waUrl = computed(() =>
  branch.value
    ? buildBranchGeneralWhatsappUrl({
        whatsapp: branch.value.whatsapp,
        branchName: branch.value.name,
      })
    : null,
)

const canonicalUrl = computed(() => {
  const base = String(runtimeConfig.public.siteUrl || '').replace(/\/$/, '')
  return `${base}/cabang/${slug.value}`
})

useSeoMeta({
  title: () => (branch.value ? `${branch.value.name} (${branch.value.city}) — Stok & Kontak Cabang` : 'Detail Cabang'),
  description: () =>
    branch.value
      ? `Alamat, jam operasional, kontak WhatsApp, dan daftar produk tersedia di ${branch.value.name}, ${branch.value.city}.`
      : 'Profil cabang dan produk yang tersedia.',
})

useHead({
  link: [{ rel: 'canonical', href: canonicalUrl }],
})
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <nav class="flex items-center gap-1.5 text-xs font-medium text-slate-500">
      <NuxtLink to="/" class="hover:text-slate-900">Beranda</NuxtLink>
      <ChevronRight class="h-3.5 w-3.5" />
      <NuxtLink to="/cabang" class="hover:text-slate-900">Cabang</NuxtLink>
      <ChevronRight class="h-3.5 w-3.5" />
      <span class="font-semibold text-slate-900">{{ branch?.name || slug }}</span>
    </nav>

    <div v-if="branchPending" class="mt-6 h-56 animate-pulse rounded-3xl bg-slate-200/70" />

    <CommonStateMessage
      v-else-if="branchError || !branch"
      class="mt-6"
      type="error"
      title="Cabang tidak ditemukan"
      :description="branchError ? normalizeApiError(branchError) : 'Data cabang tidak tersedia.'"
      show-retry
      @retry="refreshBranch()"
    />

    <template v-else>
      <!-- Branch Profile Header Card -->
      <section class="mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <div class="grid grid-cols-1 gap-8 lg:grid-cols-12">
          <div class="space-y-4 lg:col-span-7">
            <div class="flex items-center gap-3">
              <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-900 text-white">
                <Store class="h-6 w-6" />
              </span>
              <div>
                <span class="text-xs font-bold uppercase tracking-wider text-emerald-700">Cabang Aktif</span>
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
                  {{ branch.name }}
                </h1>
              </div>
            </div>

            <div class="space-y-2.5 text-sm text-slate-600">
              <p class="flex items-start gap-2.5">
                <MapPin class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                <span>
                  {{ branch.address }}, {{ branch.city }}, {{ branch.province }}
                  <template v-if="branch.postal_code"> {{ branch.postal_code }}</template>
                </span>
              </p>
              <p v-if="branch.phone" class="flex items-center gap-2.5">
                <Phone class="h-4 w-4 shrink-0 text-slate-400" />
                <span>{{ branch.phone }}</span>
              </p>
            </div>

            <div class="flex flex-wrap gap-3 pt-2">
              <a
                v-if="waUrl"
                :href="waUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-700"
              >
                <MessageCircle class="h-4 w-4" />
                Hubungi Admin via WhatsApp
              </a>
              <a
                v-if="branch.google_maps_url"
                :href="branch.google_maps_url"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-800 transition hover:bg-slate-50"
              >
                <ExternalLink class="h-4 w-4" />
                Buka Google Maps
              </a>
            </div>
          </div>

          <!-- Opening Hours -->
          <div
            v-if="branch.opening_hours && Object.keys(branch.opening_hours).length > 0"
            class="rounded-2xl border border-slate-100 bg-slate-50 p-5 lg:col-span-5"
          >
            <h2 class="flex items-center gap-2 text-sm font-bold text-slate-900">
              <Clock class="h-4 w-4 text-slate-500" />
              Jam Operasional
            </h2>
            <dl class="mt-3 space-y-1.5 text-xs sm:text-sm">
              <div
                v-for="(hours, day) in branch.opening_hours"
                :key="day"
                class="flex items-center justify-between border-b border-slate-200/60 pb-1.5 last:border-0"
              >
                <dt class="font-medium text-slate-600">{{ dayLabels[day] || day }}</dt>
                <dd class="font-semibold text-slate-900">{{ hours }}</dd>
              </div>
            </dl>
          </div>
        </div>
      </section>

      <!-- Products Available at This Branch -->
      <section class="mt-10">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl">
              Produk Tersedia di {{ branch.name }}
            </h2>
            <p class="mt-1 text-sm text-slate-500">
              Menampilkan produk yang berstatus tersedia di cabang ini.
            </p>
          </div>
          <div class="relative w-full sm:w-72">
            <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              v-model="searchKeyword"
              type="search"
              placeholder="Cari produk di cabang ini..."
              class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-10 pr-4 text-sm focus:border-slate-900 focus:outline-none"
            />
          </div>
        </div>

        <div v-if="productsPending" class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
          <ProductCardSkeleton v-for="i in 4" :key="i" />
        </div>

        <CommonStateMessage
          v-else-if="productsError"
          class="mt-6"
          type="error"
          title="Gagal memuat produk cabang"
          :description="normalizeApiError(productsError)"
          show-retry
          @retry="refreshProducts()"
        />

        <div v-else-if="products.length > 0" class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
          <ProductCard v-for="product in products" :key="product.id" :product="product" />
        </div>

        <CommonStateMessage
          v-else
          class="mt-6"
          type="empty"
          title="Belum ada produk tersedia"
          description="Saat ini belum ada produk yang cocok dengan pencarian di cabang ini. Anda dapat menghubungi admin cabang untuk menanyakan stok terbaru."
        />

        <div v-if="!productsPending && (meta.last_page || 1) > 1" class="mt-8 flex items-center justify-center gap-3">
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
      </section>
    </template>
  </div>
</template>
