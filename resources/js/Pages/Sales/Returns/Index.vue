<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    returns: { type: Object, required: true },
});

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function statusClass(status) {
    switch (status) {
        case 'POSTED':
            return 'bg-emerald-100 text-emerald-800';
        case 'APPROVED':
            return 'bg-indigo-100 text-indigo-800';
        case 'REJECTED':
            return 'bg-rose-100 text-rose-800';
        default:
            return 'bg-amber-100 text-amber-800';
    }
}
</script>

<template>
    <Head title="Retur Penjualan" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Retur Penjualan</h1>
                <p class="mt-1 text-sm text-slate-600">Kelola persetujuan dan posting retur penjualan tanpa mengubah invoice asli.</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">No. Retur</th>
                                <th class="px-4 py-3">Cabang</th>
                                <th class="px-4 py-3">Invoice Asal</th>
                                <th class="px-4 py-3">Alasan</th>
                                <th class="px-4 py-3 text-right">Nilai Refund</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="r in returns.data" :key="r.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono font-semibold text-slate-900">
                                    <Link :href="`/sales/returns/${r.id}`" class="hover:underline">{{ r.return_number }}</Link>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ r.branch_code }}</td>
                                <td class="px-4 py-3 font-mono text-xs">
                                    <Link :href="`/sales/${r.sale_id}`" class="text-indigo-600 hover:underline">{{ r.invoice_number }}</Link>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-700">{{ r.reason }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold">Rp {{ formatMoney(r.refund_total) }}</td>
                                <td class="px-4 py-3">
                                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-medium', statusClass(r.status)]">
                                        {{ r.status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/sales/returns/${r.id}`" class="text-xs font-medium text-indigo-600 hover:underline">Detail</Link>
                                </td>
                            </tr>
                            <tr v-if="returns.data.length === 0">
                                <td colspan="7" class="px-5 py-8 text-center text-slate-500">Belum ada dokumen retur penjualan.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
