<script setup lang="ts">
import { Mail, MapPin, MessageCircle, Phone } from 'lucide-vue-next'
import { buildBranchGeneralWhatsappUrl } from '~/utils/whatsapp'

const { data: config } = usePublicConfig()
const { fetchBranches } = useBranches()

const { data: branchesRes } = await useAsyncData('contact-branches', () => fetchBranches())
const branches = computed(() => branchesRes.value?.data ?? [])

const centralWaUrl = computed(() =>
  buildBranchGeneralWhatsappUrl({
    whatsapp: config.value?.contact?.whatsapp,
    branchName: config.value?.company_name || 'Pusat',
  }),
)

useSeoMeta({
  title: () => `Kontak Kami — ${config.value?.company_name || 'i2ndstore'}`,
  description: 'Hubungi kantor pusat atau admin cabang kami secara langsung melalui WhatsApp atau telepon.',
})
</script>

<template>
  <div class="mx-auto max-w-6xl space-y-10 px-4 py-10 sm:px-6 lg:px-8">
    <!-- Central Contact -->
    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
      <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
        Hubungi Kami
      </h1>
      <p class="mt-2 text-sm text-slate-600">
        Untuk pertanyaan umum Anda dapat menghubungi kontak pusat, atau langsung menghubungi admin cabang terdekat untuk konfirmasi stok produk.
      </p>

      <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div v-if="config?.contact?.address" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
          <MapPin class="h-5 w-5 text-slate-700" />
          <div class="mt-2 text-xs font-bold uppercase text-slate-400">Alamat Pusat</div>
          <p class="mt-1 text-sm font-medium text-slate-800">{{ config.contact.address }}</p>
        </div>
        <div v-if="config?.contact?.phone" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
          <Phone class="h-5 w-5 text-slate-700" />
          <div class="mt-2 text-xs font-bold uppercase text-slate-400">Telepon</div>
          <p class="mt-1 text-sm font-medium text-slate-800">{{ config.contact.phone }}</p>
        </div>
        <div v-if="config?.contact?.email" class="rounded-2xl border border-slate-100 bg-slate-50 p-4">
          <Mail class="h-5 w-5 text-slate-700" />
          <div class="mt-2 text-xs font-bold uppercase text-slate-400">Email</div>
          <p class="mt-1 text-sm font-medium text-slate-800">{{ config.contact.email }}</p>
        </div>
      </div>

      <div v-if="centralWaUrl" class="mt-6">
        <a
          :href="centralWaUrl"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-700"
        >
          <MessageCircle class="h-4 w-4" />
          Chat WhatsApp Kantor Pusat
        </a>
      </div>
    </section>

    <!-- Branch Contacts -->
    <section v-if="branches.length > 0">
      <h2 class="text-xl font-extrabold tracking-tight text-slate-900">
        Kontak WhatsApp Admin Cabang
      </h2>
      <p class="mt-1 text-sm text-slate-500">
        Pilih cabang yang ingin Anda hubungi untuk menanyakan ketersediaan stok atau harga.
      </p>
      <div class="mt-5 grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
        <BranchCard v-for="branch in branches" :key="branch.id" :branch="branch" />
      </div>
    </section>
  </div>
</template>
