<script setup lang="ts">
import { Search } from 'lucide-vue-next'
import { normalizeApiError } from '~/composables/useApi'

const { fetchBranches } = useBranches()

const keyword = ref('')
const debouncedKeyword = ref('')
const selectedCity = ref('')

let timer: ReturnType<typeof setTimeout> | null = null
watch(keyword, (val) => {
  if (timer) clearTimeout(timer)
  timer = setTimeout(() => {
    debouncedKeyword.value = val.trim()
  }, 350)
})

const { data: branchesRes, pending, error, refresh } = await useAsyncData(
  () => `branches-directory-${debouncedKeyword.value}-${selectedCity.value}`,
  () =>
    fetchBranches({
      q: debouncedKeyword.value || undefined,
      city: selectedCity.value || undefined,
    }),
  {
    watch: [debouncedKeyword, selectedCity],
  },
)

const branches = computed(() => branchesRes.value?.data ?? [])
const cities = computed(() => branchesRes.value?.meta?.cities ?? [])
const errorMessage = computed(() => (error.value ? normalizeApiError(error.value) : null))

useSeoMeta({
  title: 'Daftar Cabang & Lokasi Toko — i2ndstore',
  description: 'Temukan alamat lengkap, jam operasional, peta Google Maps, dan nomor WhatsApp admin seluruh cabang kami.',
})
</script>

<template>
  <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <div>
      <h1 class="text-3xl font-extrabold tracking-tight text-[#1d1d1f] sm:text-4xl">
        Lokasi Cabang
      </h1>
      <p class="mt-1 text-sm text-neutral-500">
        Temukan cabang i2ndstore terdekat untuk melihat ketersediaan produk dan menghubungi admin cabang.
      </p>
    </div>

    <!-- Search & City Filter -->
    <div class="mt-6 flex flex-col gap-3 rounded-[24px] bg-[#f5f5f7] p-4 sm:flex-row">
      <div class="relative flex-1">
        <Search class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-neutral-400" />
        <input
          v-model="keyword"
          type="search"
          placeholder="Cari nama cabang, kota, atau alamat..."
          class="w-full rounded-full border border-neutral-200/80 bg-white py-2.5 pl-11 pr-4 text-sm focus:border-[#1d1d1f] focus:outline-none"
        />
      </div>
      <select
        v-model="selectedCity"
        aria-label="Filter Kota"
        class="rounded-full border border-neutral-200/80 bg-white px-4 py-2.5 text-sm font-medium text-neutral-700 focus:border-[#1d1d1f] focus:outline-none sm:w-56"
      >
        <option value="">Semua Kota</option>
        <option v-for="city in cities" :key="city" :value="city">{{ city }}</option>
      </select>
    </div>

    <div v-if="pending" class="mt-6 grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
      <div v-for="i in 6" :key="i" class="h-52 animate-pulse rounded-2xl bg-slate-200/70" />
    </div>

    <CommonStateMessage
      v-else-if="errorMessage"
      class="mt-6"
      type="error"
      title="Gagal memuat daftar cabang"
      :description="errorMessage"
      show-retry
      @retry="refresh()"
    />

    <div v-else-if="branches.length > 0" class="mt-6 grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
      <BranchCard v-for="branch in branches" :key="branch.id" :branch="branch" />
    </div>

    <CommonStateMessage
      v-else
      class="mt-6"
      type="empty"
      title="Cabang tidak ditemukan"
      description="Coba ubah kata kunci pencarian atau pilih kota lain."
    />
  </div>
</template>
