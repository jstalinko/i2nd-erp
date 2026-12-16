<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    stats: { type: Object, required: true },
    kpi: { type: Object, default: null },
    filters: { type: Object, default: () => ({}) },
    branches: { type: Array, default: () => [] },
    recentBranches: { type: Array, required: true },
});

const page = usePage();
const activeContext = computed(() => page.props.activeContext);

const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');
const branchId = ref(props.filters.branch_id ?? '');

function applyFilter() {
    router.get(
        '/dashboard',
        {
            date_from: dateFrom.value || undefined,
            date_to: dateTo.value || undefined,
            branch_id: branchId.value || undefined,
        },
        { preserveState: true, replace: true }
    );
}

function fmt(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}
</script>

<template>
    <Head title="Dashboard Operasional & Owner" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Dashboard Owner & Operasional</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Angka direkonsiliasi langsung dari dokumen posted; item belum final ditandai secara eksplisit.
                    </p>
                </div>
                <form class="flex flex-wrap items-center gap-2 text-xs" @submit.prevent="applyFilter">
                    <input v-model="dateFrom" type="date" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                    <input v-model="dateTo" type="date" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
                    <select v-model="branchId" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                        <option value="">Semua Cabang</option>
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                    </select>
                    <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 font-semibold text-white">Filter</button>
                </form>
            </div>

            <!-- Owner KPIs -->
            <div v-if="kpi" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs font-medium uppercase text-slate-500">Penjualan Periode / Hari Ini</div>
                    <div class="mt-1.5 font-mono text-xl font-bold text-slate-900">Rp {{ fmt(kpi.sales_period) }}</div>
                    <div class="mt-1 text-xs text-emerald-700">Hari ini: Rp {{ fmt(kpi.sales_today) }} ({{ kpi.invoices_period_count }} inv)</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs font-medium uppercase text-slate-500">Laba Kotor (Gross Profit)</div>
                    <div class="mt-1.5 font-mono text-xl font-bold text-emerald-700">Rp {{ fmt(kpi.gross_profit) }}</div>
                    <div class="mt-1 text-xs text-slate-500">Pembelian periode: Rp {{ fmt(kpi.purchase_value) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs font-medium uppercase text-slate-500">Nilai Persediaan & Stok</div>
                    <div class="mt-1.5 font-mono text-xl font-bold text-slate-900">Rp {{ fmt(kpi.inventory_value) }}</div>
                    <div class="mt-1 text-xs text-amber-700">
                        Low stock: {{ kpi.low_stock_count }} · Transit: {{ Number(kpi.stock_in_transit_qty) }} unit
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs font-medium uppercase text-slate-500">Kas Net & AP / AR</div>
                    <div class="mt-1.5 font-mono text-xl font-bold text-indigo-700">Rp {{ fmt(kpi.cash_net_flow) }}</div>
                    <div class="mt-1 text-xs text-slate-600">
                        AP: Rp {{ fmt(kpi.ap_outstanding) }} · AR: Rp {{ fmt(kpi.ar_outstanding) }}
                    </div>
                </div>
            </div>

            <!-- Unposted / Pending Indicators -->
            <div v-if="kpi" class="flex flex-wrap items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                <span class="font-semibold uppercase">Indikator Belum Final:</span>
                <span>PO Terbuka: <strong>{{ kpi.unposted_indicators.open_purchase_orders }}</strong></span>
                <span>· Retur Pending: <strong>{{ kpi.unposted_indicators.pending_sale_returns }}</strong></span>
                <span>· Transfer In-Transit: <strong>{{ kpi.unposted_indicators.in_transit_transfers }}</strong></span>
            </div>

            <!-- Organization + Service Summary -->
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                <div v-if="kpi" class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-7">
                    <h2 class="text-sm font-semibold text-slate-900 mb-3">Perbandingan Cabang (Periode Aktif)</h2>
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="text-left text-slate-500">
                            <tr><th class="py-2">Cabang</th><th class="py-2 text-right">Invoice</th><th class="py-2 text-right">Penjualan</th><th class="py-2 text-right">Laba Kotor</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="b in kpi.branch_comparison" :key="b.branch_id">
                                <td class="py-2 font-medium">{{ b.branch_code }} — {{ b.branch_name }}</td>
                                <td class="py-2 text-right font-mono">{{ b.invoices_count }}</td>
                                <td class="py-2 text-right font-mono">Rp {{ fmt(b.sales_total) }}</td>
                                <td class="py-2 text-right font-mono font-semibold text-emerald-700">Rp {{ fmt(b.gross_profit) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-5 text-xs space-y-3">
                    <h2 class="text-sm font-semibold text-slate-900">Status Tiket Service & Fondasi</h2>
                    <div v-if="kpi && Object.keys(kpi.service_status_summary).length > 0" class="flex flex-wrap gap-2">
                        <span v-for="(cnt, st) in kpi.service_status_summary" :key="st" class="rounded-full bg-indigo-50 px-2.5 py-1 font-mono text-indigo-800">
                            {{ st }}: <strong>{{ cnt }}</strong>
                        </span>
                    </div>
                    <div v-else class="text-slate-400">Belum ada tiket service pada cakupan ini.</div>

                    <div class="grid grid-cols-2 gap-2 border-t border-slate-100 pt-3">
                        <div class="rounded bg-slate-50 p-2.5">
                            <div class="text-slate-500">Cabang Aktif</div>
                            <div class="mt-0.5 text-base font-bold text-slate-900">{{ stats.active_branches }} / {{ stats.total_branches }}</div>
                        </div>
                        <div class="rounded bg-slate-50 p-2.5">
                            <div class="text-slate-500">Gudang Aktif</div>
                            <div class="mt-0.5 text-base font-bold text-slate-900">{{ stats.active_warehouses }} / {{ stats.total_warehouses }}</div>
                        </div>
                    </div>
                    <div class="text-slate-500">
                        Konteks: {{ activeContext?.company?.currency_code ?? '-' }} · {{ activeContext?.company?.timezone ?? '-' }}
                    </div>
                </div>
            </div>

            <!-- Branch Preview -->
            <div class="rounded-xl border border-slate-200 bg-white">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Daftar Cabang</h2>
                    <Link href="/branches" class="text-xs font-medium text-indigo-600 hover:underline">Lihat semua →</Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-left uppercase text-slate-500">
                            <tr><th class="px-4 py-2.5">Kode</th><th class="px-4 py-2.5">Nama Cabang</th><th class="px-4 py-2.5">Kota</th><th class="px-4 py-2.5">Gudang</th><th class="px-4 py-2.5">Status</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="branch in recentBranches" :key="branch.id">
                                <td class="px-4 py-2.5 font-mono font-medium"><Link :href="`/branches/${branch.id}`" class="hover:underline">{{ branch.code }}</Link></td>
                                <td class="px-4 py-2.5 font-medium">{{ branch.name }}</td>
                                <td class="px-4 py-2.5 text-slate-600">{{ branch.city }}, {{ branch.province }}</td>
                                <td class="px-4 py-2.5">{{ branch.warehouses_count }}</td>
                                <td class="px-4 py-2.5">
                                    <span :class="['rounded-full px-2 py-0.5 text-[10px] font-semibold', branch.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700']">
                                        {{ branch.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
