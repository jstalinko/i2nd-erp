<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    reports: { type: Object, required: true },
    branches: { type: Array, required: true },
    filters: { type: Object, required: true },
    canExport: { type: Boolean, default: false },
});

const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const branchId = ref(props.filters.branch_id ?? '');
const activeTab = ref('sales');

function applyFilter() {
    router.get(
        '/reports',
        {
            date_from: dateFrom.value,
            date_to: dateTo.value,
            branch_id: branchId.value || undefined,
        },
        { preserveState: true, replace: true }
    );
}

function exportUrl(dataset) {
    const params = new URLSearchParams({
        dataset,
        date_from: dateFrom.value,
        date_to: dateTo.value,
    });
    if (branchId.value) params.set('branch_id', branchId.value);
    return `/reports/export?${params.toString()}`;
}

function fmt(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}
</script>

<template>
    <Head title="Laporan Konsolidasi" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Laporan Konsolidasi Operasional</h1>
                    <p class="mt-1 text-sm text-slate-600">Penjualan, Inventori & Aging, Pembelian, Service, dan Ekspor CSV teraudit.</p>
                </div>
                <Link href="/finance/reports" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Buka Laporan Akuntansi (P&L / Neraca) →
                </Link>
            </div>

            <form class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 text-xs" @submit.prevent="applyFilter">
                <div>
                    <label class="block text-slate-600">Dari</label>
                    <input v-model="dateFrom" type="date" class="mt-1 rounded border border-slate-300 px-2.5 py-1.5" />
                </div>
                <div>
                    <label class="block text-slate-600">Sampai</label>
                    <input v-model="dateTo" type="date" class="mt-1 rounded border border-slate-300 px-2.5 py-1.5" />
                </div>
                <div>
                    <label class="block text-slate-600">Cabang</label>
                    <select v-model="branchId" class="mt-1 rounded border border-slate-300 px-2.5 py-1.5">
                        <option value="">Semua Cabang</option>
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                    </select>
                </div>
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-1.5 font-semibold text-white">Filter</button>
            </form>

            <!-- Tabs + Export -->
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="t in [{ k: 'sales', l: 'Penjualan & IMEI' }, { k: 'inventory', l: 'Inventori & Aging' }, { k: 'purchasing', l: 'Pembelian & PO' }, { k: 'service', l: 'Service & Teknisi' }]"
                        :key="t.k"
                        type="button"
                        :class="['rounded-lg px-3 py-1.5 text-xs font-semibold', activeTab === t.k ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-700']"
                        @click="activeTab = t.k"
                    >
                        {{ t.l }}
                    </button>
                </div>
                <div v-if="canExport" class="flex flex-wrap gap-2 text-xs">
                    <a :href="exportUrl('sales_by_imei')" class="rounded bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-700">CSV Sales IMEI</a>
                    <a :href="exportUrl('inventory_valuation')" class="rounded bg-indigo-600 px-3 py-1.5 font-semibold text-white hover:bg-indigo-700">CSV Valuasi Stok</a>
                    <a :href="exportUrl('service_by_technician')" class="rounded bg-slate-800 px-3 py-1.5 font-semibold text-white hover:bg-slate-900">CSV Service</a>
                </div>
            </div>

            <!-- Sales Tab -->
            <div v-if="activeTab === 'sales'" class="space-y-4 text-xs">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="text-slate-500">Total Diskon</div>
                        <div class="mt-1 font-mono text-base font-bold text-rose-700">Rp {{ fmt(reports.sales.total_discount) }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="text-slate-500">Total Retur Penjualan</div>
                        <div class="mt-1 font-mono text-base font-bold text-amber-700">Rp {{ fmt(reports.sales.total_returns) }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="text-slate-500">Komposisi Metode Pembayaran</div>
                        <div v-for="(val, m) in reports.sales.payment_mix" :key="m" class="flex justify-between font-mono">
                            <span>{{ m }}</span><span>Rp {{ fmt(val) }}</span>
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="font-semibold mb-2">Penjualan per Kasir</h3>
                        <table class="min-w-full divide-y divide-slate-100">
                            <tr v-for="c in reports.sales.by_cashier" :key="c.cashier">
                                <td class="py-1.5">{{ c.cashier }} ({{ c.count }} trx)</td>
                                <td class="py-1.5 text-right font-mono font-semibold">Rp {{ fmt(c.total) }}</td>
                            </tr>
                        </table>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="font-semibold mb-2">Penjualan per Brand</h3>
                        <table class="min-w-full divide-y divide-slate-100">
                            <tr v-for="b in reports.sales.by_brand" :key="b.brand">
                                <td class="py-1.5">{{ b.brand }} ({{ Number(b.qty) }} unit)</td>
                                <td class="py-1.5 text-right font-mono font-semibold">Rp {{ fmt(b.revenue) }}</td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Inventory Tab -->
            <div v-else-if="activeTab === 'inventory'" class="space-y-4 text-xs">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <h3 class="font-semibold mb-2">Valuasi Persediaan per Gudang ({{ reports.inventory.valuation.length }})</h3>
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="text-left text-slate-500"><tr><th class="py-1.5">Lokasi</th><th class="py-1.5">SKU / Produk</th><th class="py-1.5 text-right">Qty</th><th class="py-1.5 text-right">Avg Cost</th><th class="py-1.5 text-right">Valuasi</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(v, i) in reports.inventory.valuation" :key="i">
                                <td class="py-1.5 font-mono">{{ v.branch_code }}/{{ v.warehouse_code }}</td>
                                <td class="py-1.5">{{ v.sku }} — {{ v.product_name }}</td>
                                <td class="py-1.5 text-right font-mono">{{ Number(v.quantity) }}</td>
                                <td class="py-1.5 text-right font-mono">Rp {{ fmt(v.avg_unit_cost) }}</td>
                                <td class="py-1.5 text-right font-mono font-semibold">Rp {{ fmt(v.valuation) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Purchasing Tab -->
            <div v-else-if="activeTab === 'purchasing'" class="rounded-xl border border-slate-200 bg-white p-4 text-xs">
                <h3 class="font-semibold mb-2">Purchase Order Terbuka ({{ reports.purchasing.outstanding_pos.length }})</h3>
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="text-left text-slate-500"><tr><th class="py-1.5">PO</th><th class="py-1.5">Supplier</th><th class="py-1.5">Status</th><th class="py-1.5 text-right">Total</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="po in reports.purchasing.outstanding_pos" :key="po.po_number">
                            <td class="py-1.5 font-mono font-semibold">{{ po.po_number }}</td>
                            <td class="py-1.5">{{ po.supplier_name }}</td>
                            <td class="py-1.5 font-mono">{{ po.status }}</td>
                            <td class="py-1.5 text-right font-mono">Rp {{ fmt(po.grand_total) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Service Tab -->
            <div v-else-if="activeTab === 'service'" class="space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 font-mono">
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><div class="text-slate-500">Avg Turnaround</div><div class="font-bold">{{ reports.service.avg_turnaround_hours }} jam</div></div>
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><div class="text-slate-500">Pendapatan Jasa</div><div class="font-bold">Rp {{ fmt(reports.service.labor_revenue) }}</div></div>
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><div class="text-slate-500">Pendapatan Part</div><div class="font-bold">Rp {{ fmt(reports.service.parts_revenue) }}</div></div>
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><div class="text-slate-500">Margin Service</div><div class="font-bold text-emerald-700">Rp {{ fmt(reports.service.service_margin) }}</div></div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <h3 class="font-semibold mb-2">Performa Teknisi</h3>
                    <table class="min-w-full divide-y divide-slate-100">
                        <tr v-for="t in reports.service.by_technician" :key="t.technician">
                            <td class="py-1.5">{{ t.technician }} ({{ t.tickets }} tiket · {{ t.delivered }} selesai)</td>
                            <td class="py-1.5 text-right font-mono font-semibold">Rp {{ fmt(t.revenue) }}</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
