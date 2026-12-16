<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    purchases: { type: Object, required: true },
    filters: { type: Object, required: true },
    canCreate: { type: Boolean, default: false },
});

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');

function applyFilters() {
    router.get(
        '/used-phones',
        { search: search.value || undefined, status: status.value || undefined },
        { preserveState: true, replace: true }
    );
}

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function statusBadge(st) {
    switch (st) {
        case 'POSTED':
            return 'bg-emerald-100 text-emerald-800';
        case 'APPROVED':
            return 'bg-sky-100 text-sky-800';
        case 'PENDING_APPROVAL':
            return 'bg-amber-100 text-amber-800';
        case 'REJECTED':
        case 'CANCELLED':
            return 'bg-rose-100 text-rose-800';
        default:
            return 'bg-slate-200 text-slate-700';
    }
}
</script>

<template>
    <Head title="Pembelian HP Bekas" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Pembelian HP Bekas (Used Phone)</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Catat pembelian HP bekas dari pelanggan dengan inspeksi fisik/fungsi, validasi IMEI, approval harga, dan rilis QC ke stok.
                    </p>
                </div>
                <Link
                    v-if="canCreate"
                    href="/used-phones/create"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Beli HP Bekas
                </Link>
            </div>

            <form class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4" @submit.prevent="applyFilters">
                <input v-model="search" type="text" placeholder="Cari no. pembelian, pelanggan, IMEI, atau model..." class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                <select v-model="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Semua Status</option>
                    <option value="INSPECTED">INSPECTED</option>
                    <option value="PENDING_APPROVAL">PENDING_APPROVAL</option>
                    <option value="APPROVED">APPROVED</option>
                    <option value="POSTED">POSTED</option>
                    <option value="REJECTED">REJECTED</option>
                </select>
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white">Filter</button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">No. Pembelian</th>
                                <th class="px-4 py-3">Tanggal / Cabang</th>
                                <th class="px-4 py-3">Pelanggan Penjual</th>
                                <th class="px-4 py-3 text-right">Harga Disepakati</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="p in purchases.data" :key="p.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono font-semibold text-slate-900">
                                    <Link :href="`/used-phones/${p.id}`" class="hover:underline">{{ p.purchase_number }}</Link>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    {{ p.purchase_date }} · <span class="font-mono">{{ p.branch_code }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ p.customer_name }}</div>
                                    <div class="text-xs text-slate-500">{{ p.customer_phone || '-' }}</div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-slate-900">Rp {{ formatMoney(p.total) }}</td>
                                <td class="px-4 py-3">
                                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-medium', statusBadge(p.status)]">
                                        {{ p.status_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/used-phones/${p.id}`" class="text-xs font-medium text-indigo-600 hover:underline">Detail</Link>
                                </td>
                            </tr>
                            <tr v-if="purchases.data.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">Belum ada transaksi pembelian HP bekas.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
