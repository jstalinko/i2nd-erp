<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    serials: { type: Object, required: true },
    warehouses: { type: Array, required: true },
    statuses: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    warehouse_id: props.filters.warehouse_id ?? '',
    status: props.filters.status ?? '',
});

function applyFilters() {
    router.get('/inventory/serials', filterForm, { preserveState: true, replace: true });
}
</script>

<template>
    <Head title="IMEI & Serial Number" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Pelacakan IMEI & Serial Unit</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Scan atau cari IMEI1, IMEI2, atau serial number untuk melihat status, lokasi gudang aktif, dan histori mutasi unit.
                </p>
            </div>

            <form
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-12"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterForm.search"
                    type="text"
                    placeholder="Scan / ketik IMEI1, IMEI2, Serial Number, atau SKU..."
                    class="rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm sm:col-span-5"
                />
                <select
                    v-model="filterForm.warehouse_id"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-3"
                    @change="applyFilters"
                >
                    <option value="">Semua Gudang</option>
                    <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.code }} — {{ w.name }}</option>
                </select>
                <select
                    v-model="filterForm.status"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-3"
                    @change="applyFilters"
                >
                    <option value="">Semua Status</option>
                    <option v-for="st in statuses" :key="st.value" :value="st.value">{{ st.label }} ({{ st.value }})</option>
                </select>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 sm:col-span-1"
                >
                    Cari
                </button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">IMEI / SN</th>
                                <th class="px-4 py-3">Produk & Varian</th>
                                <th class="px-4 py-3">Lokasi Aktif</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Unit Cost</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="s in serials.data" :key="s.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs">
                                    <div class="font-semibold text-slate-900">{{ s.imei1 }}</div>
                                    <div v-if="s.imei2" class="text-slate-500">IMEI2: {{ s.imei2 }}</div>
                                    <div v-if="s.serial_number" class="text-slate-400">SN: {{ s.serial_number }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ s.product_name }}</div>
                                    <div class="text-xs text-slate-500">{{ s.variant_sku }} — {{ s.variant_name }} ({{ s.condition_label }})</div>
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    <span v-if="s.warehouse_code">{{ s.branch_code }} / {{ s.warehouse_code }}</span>
                                    <span v-else class="text-xs text-slate-400">Di luar gudang</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">
                                        {{ s.status_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-slate-700">{{ s.unit_cost }}</td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/inventory/serials/${s.id}`" class="font-medium text-slate-700 hover:underline">
                                        Histori
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="serials.data.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">Tidak ada serial ditemukan.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
