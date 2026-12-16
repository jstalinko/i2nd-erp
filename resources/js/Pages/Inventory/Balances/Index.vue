<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    balances: { type: Object, required: true },
    branches: { type: Array, required: true },
    warehouses: { type: Array, required: true },
    filters: { type: Object, required: true },
    canAdjust: { type: Boolean, required: true },
});

const filterForm = reactive({
    branch_id: props.filters.branch_id ?? '',
    warehouse_id: props.filters.warehouse_id ?? '',
    search: props.filters.search ?? '',
    low_stock: Boolean(props.filters.low_stock),
});

const thresholdInputs = reactive({});

function applyFilters() {
    router.get('/inventory/balances', filterForm, { preserveState: true, replace: true });
}

function getThresholdValue(row) {
    if (thresholdInputs[row.id] === undefined) {
        thresholdInputs[row.id] = row.low_stock_threshold ?? '';
    }
    return thresholdInputs[row.id];
}

function saveThreshold(row) {
    router.patch(
        '/inventory/balances/threshold',
        {
            warehouse_id: row.warehouse_id,
            product_variant_id: row.product_variant_id,
            low_stock_threshold: thresholdInputs[row.id] === '' ? null : String(thresholdInputs[row.id]),
        },
        { preserveScroll: true }
    );
}
</script>

<template>
    <Head title="Saldo Stok per Gudang" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Saldo Stok Multi-Gudang</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Stok tersedia = stok fisik dikurangi reservasi aktif. Konfigurasikan batas low-stock per gudang & varian.
                    </p>
                </div>

                <Link
                    v-if="canAdjust"
                    href="/inventory/movements/create"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Catat Mutasi Stok
                </Link>
            </div>

            <form
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-12"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterForm.search"
                    type="text"
                    placeholder="Cari SKU atau nama produk/varian..."
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:col-span-4"
                />
                <select
                    v-model="filterForm.branch_id"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-3"
                    @change="applyFilters"
                >
                    <option value="">Semua Cabang</option>
                    <option v-for="b in branches" :key="b.id" :value="String(b.id)">{{ b.code }} — {{ b.name }}</option>
                </select>
                <select
                    v-model="filterForm.warehouse_id"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-3"
                    @change="applyFilters"
                >
                    <option value="">Semua Gudang</option>
                    <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.code }} — {{ w.name }}</option>
                </select>
                <label class="flex items-center gap-2 text-xs font-medium text-slate-700 sm:col-span-2">
                    <input v-model="filterForm.low_stock" type="checkbox" class="rounded border-slate-300" @change="applyFilters" />
                    Low Stock Saja
                </label>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Cabang / Gudang</th>
                                <th class="px-4 py-3">Produk & Varian</th>
                                <th class="px-4 py-3 text-right">Fisik</th>
                                <th class="px-4 py-3 text-right">Reservasi</th>
                                <th class="px-4 py-3 text-right">Tersedia</th>
                                <th class="px-4 py-3 text-right">Avg Cost</th>
                                <th class="px-4 py-3">Low-Stock Threshold</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="row in balances.data"
                                :key="row.id"
                                :class="row.is_low_stock ? 'bg-amber-50/70' : 'hover:bg-slate-50'"
                            >
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ row.warehouse_code }} — {{ row.warehouse_name }}</div>
                                    <div class="text-xs text-slate-500">{{ row.branch_code }} — {{ row.branch_name }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ row.product_name }}</div>
                                    <div class="font-mono text-xs text-slate-500">
                                        {{ row.variant_sku }} · {{ row.variant_name }} ({{ row.product_type }})
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-slate-900">
                                    {{ row.quantity }} {{ row.unit_abbreviation }}
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-amber-700">{{ row.reserved_quantity }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-slate-900">
                                    {{ row.available_quantity }}
                                    <span
                                        v-if="row.is_low_stock"
                                        class="ml-1 rounded bg-amber-200 px-1.5 py-0.5 text-[10px] font-semibold text-amber-900"
                                    >
                                        LOW
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-slate-600">{{ row.avg_unit_cost }}</td>
                                <td class="px-4 py-3">
                                    <div v-if="canAdjust" class="flex items-center gap-1.5">
                                        <input
                                            :value="getThresholdValue(row)"
                                            type="text"
                                            placeholder="-"
                                            class="w-24 rounded border border-slate-300 px-2 py-1 font-mono text-xs"
                                            @input="thresholdInputs[row.id] = $event.target.value"
                                        />
                                        <button
                                            type="button"
                                            class="rounded bg-slate-800 px-2 py-1 text-xs font-medium text-white hover:bg-slate-700"
                                            @click="saveThreshold(row)"
                                        >
                                            Set
                                        </button>
                                    </div>
                                    <span v-else class="font-mono text-xs text-slate-600">
                                        {{ row.low_stock_threshold ?? '-' }}
                                    </span>
                                </td>
                            </tr>
                            <tr v-if="balances.data.length === 0">
                                <td colspan="7" class="px-5 py-8 text-center text-slate-500">
                                    Belum ada saldo stok pada gudang yang dapat Anda akses.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
