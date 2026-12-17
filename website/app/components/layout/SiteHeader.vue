<script setup lang="ts">
import { MapPin, Menu, Search, X } from 'lucide-vue-next'

const { data: config } = usePublicConfig()
const route = useRoute()
const router = useRouter()

const mobileOpen = ref(false)
const searchOpen = ref(false)
const headerQuery = ref('')
const searchInputRef = ref<HTMLInputElement | null>(null)

const brandName = computed(() => config.value?.company_name || 'i2ndstore')

const navLinks = [
  { label: 'Beranda', to: '/' },
  { label: 'Produk', to: '/produk' },
  { label: 'Cabang', to: '/cabang' },
  { label: 'Tentang', to: '/tentang-kami' },
  { label: 'Kontak', to: '/kontak' },
]

function isActive(to: string): boolean {
  if (to === '/') return route.path === '/'
  return route.path === to || route.path.startsWith(`${to}/`)
}

async function toggleSearch() {
  searchOpen.value = !searchOpen.value
  if (searchOpen.value) {
    mobileOpen.value = false
    await nextTick()
    searchInputRef.value?.focus()
  }
}

function submitHeaderSearch() {
  const q = headerQuery.value.trim()
  searchOpen.value = false
  mobileOpen.value = false
  router.push({ path: '/produk', query: q ? { q } : {} })
}

watch(
  () => route.fullPath,
  () => {
    mobileOpen.value = false
    searchOpen.value = false
  },
)
</script>

<template>
  <header class="sticky top-0 z-50 border-b border-neutral-200/70 bg-white/80 backdrop-blur-xl supports-[backdrop-filter]:bg-white/75">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
      <!-- Minimalist Brand Wordmark -->
      <NuxtLink to="/" class="group flex items-center gap-2.5 focus:outline-none">
        <img
          v-if="config?.logo_url"
          :src="config.logo_url"
          :alt="brandName"
          class="h-8 w-8 rounded-lg object-contain"
        />
        <span class="text-xl font-extrabold tracking-tight text-[#1d1d1f] transition group-hover:opacity-80">
          {{ brandName }}
        </span>
      </NuxtLink>

      <!-- Centered Clean Desktop Navigation -->
      <nav class="hidden items-center gap-1 md:flex" aria-label="Navigasi Utama">
        <NuxtLink
          v-for="link in navLinks"
          :key="link.to"
          :to="link.to"
          class="rounded-full px-4 py-1.5 text-[13px] font-medium transition-all duration-200"
          :class="
            isActive(link.to)
              ? 'bg-[#1d1d1f] text-white'
              : 'text-neutral-600 hover:bg-neutral-100 hover:text-[#1d1d1f]'
          "
        >
          {{ link.label }}
        </NuxtLink>
      </nav>

      <!-- Right Actions -->
      <div class="flex items-center gap-1.5 sm:gap-2">
        <button
          type="button"
          class="inline-flex h-9 items-center gap-2 rounded-full bg-[#f5f5f7] px-3.5 text-xs font-medium text-neutral-600 transition-all duration-200 hover:bg-neutral-200/80 hover:text-[#1d1d1f]"
          aria-label="Cari produk"
          @click="toggleSearch"
        >
          <Search class="h-3.5 w-3.5" />
          <span class="hidden sm:inline">Cari produk...</span>
        </button>

        <NuxtLink
          to="/cabang"
          class="hidden h-9 items-center gap-1.5 rounded-full border border-neutral-200 px-3.5 text-xs font-semibold text-[#1d1d1f] transition-all duration-200 hover:border-neutral-300 hover:bg-[#f5f5f7] lg:inline-flex"
        >
          <MapPin class="h-3.5 w-3.5 text-neutral-500" />
          Lokasi Toko
        </NuxtLink>

        <button
          type="button"
          class="inline-flex h-9 w-9 items-center justify-center rounded-full text-neutral-700 transition hover:bg-neutral-100 md:hidden"
          aria-label="Toggle menu"
          @click="mobileOpen = !mobileOpen"
        >
          <X v-if="mobileOpen" class="h-5 w-5" />
          <Menu v-else class="h-5 w-5" />
        </button>
      </div>
    </div>

    <!-- Smooth Spotlight Search Bar Dropdown -->
    <Transition
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="opacity-0 -translate-y-2"
      enter-to-class="opacity-100 translate-y-0"
      leave-active-class="transition duration-150 ease-in"
      leave-from-class="opacity-100 translate-y-0"
      leave-to-class="opacity-0 -translate-y-2"
    >
      <div v-if="searchOpen" class="border-t border-neutral-200/70 bg-white/95 backdrop-blur-xl">
        <div class="mx-auto max-w-3xl px-4 py-4 sm:px-6">
          <form class="relative flex items-center gap-2" @submit.prevent="submitHeaderSearch">
            <Search class="pointer-events-none absolute left-4 h-4 w-4 text-neutral-400" />
            <input
              ref="searchInputRef"
              v-model="headerQuery"
              type="search"
              placeholder="Cari iPhone, Samsung, Xiaomi, atau aksesoris..."
              class="w-full rounded-full bg-[#f5f5f7] py-2.5 pl-11 pr-4 text-sm text-[#1d1d1f] placeholder-neutral-400 transition focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1d1d1f]/15"
              @keydown.esc="searchOpen = false"
            />
            <button
              type="submit"
              class="shrink-0 rounded-full bg-[#1d1d1f] px-5 py-2.5 text-xs font-semibold text-white transition hover:bg-neutral-800"
            >
              Cari
            </button>
            <button
              type="button"
              class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-neutral-500 transition hover:bg-neutral-100"
              aria-label="Tutup pencarian"
              @click="searchOpen = false"
            >
              <X class="h-4 w-4" />
            </button>
          </form>
        </div>
      </div>
    </Transition>

    <!-- Mobile Navigation Drawer -->
    <Transition
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="opacity-0 -translate-y-2"
      enter-to-class="opacity-100 translate-y-0"
      leave-active-class="transition duration-150 ease-in"
      leave-from-class="opacity-100 translate-y-0"
      leave-to-class="opacity-0 -translate-y-2"
    >
      <div v-if="mobileOpen" class="border-t border-neutral-200/70 bg-white px-4 py-4 md:hidden">
        <form class="relative mb-3" @submit.prevent="submitHeaderSearch">
          <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-neutral-400" />
          <input
            v-model="headerQuery"
            type="search"
            placeholder="Cari produk di i2ndstore..."
            class="w-full rounded-full bg-[#f5f5f7] py-2.5 pl-10 pr-4 text-sm text-[#1d1d1f] focus:outline-none"
          />
        </form>
        <nav class="flex flex-col gap-1">
          <NuxtLink
            v-for="link in navLinks"
            :key="link.to"
            :to="link.to"
            class="rounded-2xl px-4 py-2.5 text-sm font-medium transition"
            :class="
              isActive(link.to)
                ? 'bg-[#1d1d1f] text-white'
                : 'text-neutral-700 hover:bg-[#f5f5f7]'
            "
          >
            {{ link.label }}
          </NuxtLink>
        </nav>
      </div>
    </Transition>
  </header>
</template>
