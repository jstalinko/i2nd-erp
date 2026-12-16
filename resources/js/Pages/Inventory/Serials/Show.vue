<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    serial: { type: Object, required: true },
});
</script>

<template>
    <Head :title="`IMEI ${serial.imei1}`" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-slate-900 px-2.5 py-0.5 font-mono text-xs font-semibold text-white">
                            {{ serial.imei1 }}
                        </span>
                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-800">
                            {{ serial.status_label }} ({{ serial.status }})
                        </span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">
                        {{ serial.variant.product_name }} — {{ serial.variant.variant_name }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        SKU: {{ serial.variant.sku }} · Kondisi: {{ serial.condition_label }} · Unit Cost: {{ serial.unit_cost }}
                    </p>
                </div>
                <Link
                    href="/inventory/serials"
                    class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    ← Daftar IMEI
                </Link>
            </div>

            <div class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-3">
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">IMEI2 / Serial Number</div>
                    <div class="mt-1 font-mono text-sm text-slate-900">
                        {{ serial.imei2 || '-' }} / {{ serial.serial_number || '-' }}
                    </div>
                </div>
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Lokasi Gudang Aktif</div>
                    <div class="mt-1 text-sm font-medium text-slate-900">
                        {{ serial.warehouse ? `${serial.warehouse.branch_code} / ${serial.warehouse.code} — ${serial.warehouse.name}` : 'Di luar gudang' }}
                    </div>
                </div>
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Diterima / Terjual (UTC)</div>
                    <div class="mt-1 text-xs text-slate-700">
                        In: {{ serial.received_at || '-' }}<br />
                        Sold: {{ serial.sold_at || '-' }}
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-900">Riwayat Pergerakan Unit (Immutable Ledger)</h2>
                </div>
                <div class="divide-y divide-slate-100">
                    <div v-for="(h, idx) in serial.history" :key="idx" class="flex flex-wrap items-center justify-between gap-2 px-5 py-3.5 text-sm">
                        <div>
                            <Link :href="`/inventory/movements/${h.movement_id}`" class="font-mono font-semibold text-slate-900 hover:underline">
                                {{ h.movement_number }}
                            </Link>
                            <span class="ml-2 rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700">
                                {{ h.movement_type_label }}
                            </span>
                            <div class="mt-1 text-xs text-slate-600">
                                {{ h.from_warehouse || 'Eksternal' }} → {{ h.to_warehouse || 'Eksternal' }}
                            </div>
                        </div>
                        <div class="text-right text-xs text-slate-500">
                            <div>{{ h.posted_at }}</div>
                            <div>Oleh: {{ h.posted_by || '-' }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
