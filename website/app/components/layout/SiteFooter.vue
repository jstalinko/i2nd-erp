<script setup lang="ts">
import { Mail, MapPin, MessageCircle, Phone } from 'lucide-vue-next'
import { buildBranchGeneralWhatsappUrl } from '~/utils/whatsapp'

const { data: config } = usePublicConfig()
const currentYear = new Date().getFullYear()
const brandName = computed(() => config.value?.company_name || 'i2ndstore')

const centralWaUrl = computed(() =>
  buildBranchGeneralWhatsappUrl({
    whatsapp: config.value?.contact?.whatsapp,
    branchName: brandName.value,
  }),
)
</script>

<template>
  <footer class="mt-20 border-t border-neutral-200/80 bg-[#f5f5f7]">
    <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 gap-10 md:grid-cols-12">
        <!-- Brand -->
        <div class="space-y-3 md:col-span-5">
          <NuxtLink to="/" class="inline-block text-xl font-extrabold tracking-tight text-[#1d1d1f]">
            {{ brandName }}
          </NuxtLink>
          <p class="max-w-sm text-sm leading-relaxed text-neutral-600">
            {{
              config?.short_description ||
              'Pusat smartphone baru, second berkualitas, dan aksesoris original di seluruh cabang i2ndstore.'
            }}
          </p>
          <a
            v-if="centralWaUrl"
            :href="centralWaUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="mt-2 inline-flex items-center gap-2 rounded-full bg-[#1d1d1f] px-5 py-2.5 text-xs font-semibold text-white transition-all duration-200 hover:bg-neutral-800"
          >
            <MessageCircle class="h-3.5 w-3.5" />
            Chat WhatsApp Kami
          </a>
        </div>

        <!-- Links -->
        <div class="md:col-span-3">
          <h3 class="text-xs font-semibold uppercase tracking-wider text-neutral-400">Belanja</h3>
          <ul class="mt-3.5 space-y-2.5 text-sm text-neutral-600">
            <li><NuxtLink to="/produk" class="transition hover:text-[#1d1d1f]">Semua Produk</NuxtLink></li>
            <li><NuxtLink to="/cabang" class="transition hover:text-[#1d1d1f]">Lokasi Cabang</NuxtLink></li>
            <li><NuxtLink to="/tentang-kami" class="transition hover:text-[#1d1d1f]">Tentang Kami</NuxtLink></li>
            <li><NuxtLink to="/kontak" class="transition hover:text-[#1d1d1f]">Hubungi Kami</NuxtLink></li>
          </ul>
        </div>

        <!-- Contact -->
        <div class="md:col-span-4">
          <h3 class="text-xs font-semibold uppercase tracking-wider text-neutral-400">Layanan Pelanggan</h3>
          <ul class="mt-3.5 space-y-2.5 text-sm text-neutral-600">
            <li v-if="config?.contact?.address" class="flex items-start gap-2.5">
              <MapPin class="mt-0.5 h-4 w-4 shrink-0 text-neutral-400" />
              <span>{{ config.contact.address }}</span>
            </li>
            <li v-if="config?.contact?.phone" class="flex items-center gap-2.5">
              <Phone class="h-4 w-4 shrink-0 text-neutral-400" />
              <span>{{ config.contact.phone }}</span>
            </li>
            <li v-if="config?.contact?.email" class="flex items-center gap-2.5">
              <Mail class="h-4 w-4 shrink-0 text-neutral-400" />
              <span>{{ config.contact.email }}</span>
            </li>
          </ul>
        </div>
      </div>

      <div class="mt-12 flex flex-col items-center justify-between gap-2 border-t border-neutral-200/80 pt-6 text-xs text-neutral-400 sm:flex-row">
        <p>&copy; {{ currentYear }} {{ brandName }}. Hak cipta dilindungi.</p>
        <p>Ketersediaan produk dapat berubah sewaktu-waktu. Konfirmasi via WhatsApp sebelum berkunjung.</p>
      </div>
    </div>
  </footer>
</template>
