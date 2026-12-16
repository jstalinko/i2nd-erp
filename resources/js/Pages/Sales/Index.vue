<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    sales: { type: Object, required: true },
    branches: { type: Array, required: true },
    filters: { type: Object, required: true },
    canUsePos: { type: Boolean, default: false },
});

const search = ref(props.filters.search ?? '');
const branchId = ref(props.filters.branch_id ?? '');

function applyFilters() {
    router.get(
        '/sales',
        {
            search: search.value || undefined,
            branch_id: branchId.value || undefined,
        },
        { preserveState: true, replace: true }
    );
}

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}
</script>

<template>
    <Head title="Riwayat Penjualan" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Riwayat Penjualan</h1>
                    <p class="mt-1 text-sm text-slate-600">Daftar invoice penjualan POS yang sudah diposting sesuai cakupan cabang.</p>
                </div>
                <Link
                    v-if="canUsePos"
                    href="/sales/pos"
                    class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                >
                    + Buka Kasir POS
                </Link>
            </div>

            <form
                class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="search"
                    type="text"
                    placeholder="Cari no. invoice / pelanggan..."
                    class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <select v-model="branchId" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Semua Cabang</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">
                        {{ b.code }} — {{ b.name }}
                    </option>
                </select>
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white">
                    Filter
                </button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Invoice</th>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Cabang / Gudang</th>
                                <th class="px-4 py-3">Pelanggan</th>
                                <th class="px-4 py-3">Kasir</th>
                                <th class="px-4 py-3 text-right">Grand Total</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="s in sales.data" :key="s.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono font-semibold text-slate-900">
                                    <Link :href="`/sales/${s.id}`" class="hover:underline">{{ s.invoice_number }}</Link>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ s.sale_date ? new Date(s.sale_date).toLocaleString('id-ID') : '-' }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ s.branch_code }} / {{ s.warehouse_code }}</td>
                                <td class="px-4 py-3 text-slate-800">{{ s.customer_name }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ s.cashier_name || '-' }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-slate-900">Rp {{ formatMoney(s.grand_total) }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                        {{ s.status }}
                                    </span>
                                    <span v-if="s.returns_count > 0" class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800">
                                        {{ s.returns_count }} retur
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex gap-3 text-xs">
                                        <Link :href="`/sales/${s.id}`" class="font-medium text-indigo-600 hover:underline">Detail</Link>
                                        <Link :href="`/sales/${s.id}/receipt`" class="font-medium text-slate-700 hover:underline">Struk</Link>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="sales.data.length === 0">
                                <td colspan="8" class="px-5 py-8 text-center text-slate-500">Belum ada transaksi penjualan.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
