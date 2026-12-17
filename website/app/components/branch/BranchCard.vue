<script setup lang="ts">
import { Clock, ExternalLink, MapPin, MessageCircle, Phone } from 'lucide-vue-next'
import type { Branch } from '~/types/branch'
import { buildBranchGeneralWhatsappUrl } from '~/utils/whatsapp'

const props = defineProps<{
  branch: Branch
}>()

const waUrl = computed(() =>
  buildBranchGeneralWhatsappUrl({
    whatsapp: props.branch.whatsapp,
    branchName: props.branch.name,
  }),
)

const todayHours = computed(() => {
  const hours = props.branch.opening_hours
  if (!hours) return null
  return hours.monday || Object.values(hours)[0] || null
})
</script>

<template>
  <div class="group flex flex-col justify-between rounded-[24px] border border-neutral-200/80 bg-white p-6 transition-all duration-300 ease-out hover:-translate-y-0.5 hover:border-neutral-300 hover:shadow-[0_18px_36px_-24px_rgba(0,0,0,0.16)]">
    <div>
      <div class="flex items-start justify-between gap-3">
        <div>
          <span class="inline-block rounded-full bg-[#f5f5f7] px-3 py-0.5 text-[11px] font-semibold text-neutral-600">
            {{ branch.city }}
          </span>
          <NuxtLink
            :to="`/cabang/${branch.slug}`"
            class="mt-2 block text-lg font-bold tracking-tight text-[#1d1d1f] transition group-hover:text-blue-600"
          >
            {{ branch.name }}
          </NuxtLink>
        </div>
      </div>

      <div class="mt-4 space-y-2 text-[13px] leading-relaxed text-neutral-600">
        <p class="flex items-start gap-2.5">
          <MapPin class="mt-0.5 h-4 w-4 shrink-0 text-neutral-400" />
          <span>{{ branch.address }}, {{ branch.province }}</span>
        </p>
        <p v-if="branch.phone" class="flex items-center gap-2.5">
          <Phone class="h-4 w-4 shrink-0 text-neutral-400" />
          <span>{{ branch.phone }}</span>
        </p>
        <p v-if="todayHours" class="flex items-center gap-2.5">
          <Clock class="h-4 w-4 shrink-0 text-neutral-400" />
          <span>Buka {{ todayHours }}</span>
        </p>
      </div>
    </div>

    <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-neutral-100 pt-4">
      <NuxtLink
        :to="`/cabang/${branch.slug}`"
        class="inline-flex flex-1 items-center justify-center rounded-full bg-[#1d1d1f] px-4 py-2 text-xs font-semibold text-white transition hover:bg-neutral-800"
      >
        Lihat Stok
      </NuxtLink>
      <a
        v-if="branch.google_maps_url"
        :href="branch.google_maps_url"
        target="_blank"
        rel="noopener noreferrer"
        class="inline-flex items-center gap-1.5 rounded-full border border-neutral-200 px-3.5 py-2 text-xs font-semibold text-neutral-700 transition hover:bg-[#f5f5f7]"
      >
        <ExternalLink class="h-3.5 w-3.5" />
        Peta
      </a>
      <a
        v-if="waUrl"
        :href="waUrl"
        target="_blank"
        rel="noopener noreferrer"
        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700"
      >
        <MessageCircle class="h-3.5 w-3.5" />
        WhatsApp
      </a>
    </div>
  </div>
</template>
