<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    orders: { type: Object, required: true },
    statuses: { type: Array, required: true },
    filters: { type: Object, required: true },
    canCreate: { type: Boolean, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
});

function applyFilters() {
    router.get('/purchasing/orders', filterForm, { preserveState: true, replace: true });
}
</script>

<template>
    <Head title="Purchase Order" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Purchase Order (PO)</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Draft → Approval → Penerimaan Parsial/Penuh (Goods Receipt). PO disetujui tidak otomatis menambah stok.
                    </p>
                </div>
                <Link
                    v-if="canCreate"
                    href="/purchasing/orders/create"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Buat Purchase Order
                </Link>
            </div>

            <form class="flex flex-wrap gap-3 rounded-xl border border-slate-200 bg-white p-4" @submit.prevent="applyFilters">
                <input v-model="filterForm.search" type="text" placeholder="Cari nomor PO atau supplier..." class="min-w-[220px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                <select v-model="filterForm.status" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm" @change="applyFilters">
                    <option value="">Semua Status</option>
                    <option v-for="st in statuses" :key="st.value" :value="st.value">{{ st.label }}</option>
                </select>
                <button type="submit" class="rounded-lg border border-slate-300 bg-slate-50 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100">Filter</button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Nomor PO</th>
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Supplier</th>
                                <th class="px-4 py-3">Cabang / Gudang</th>
                                <th class="px-4 py-3 text-right">Grand Total</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="po in orders.data" :key="po.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900">{{ po.po_number }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ po.order_date }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ po.supplier_name }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ po.branch_code }} / {{ po.warehouse_code }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-900">{{ po.grand_total }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">{{ po.status_label }}</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/purchasing/orders/${po.id}`" class="font-medium text-slate-700 hover:underline">Detail</Link>
                                </td>
                            </tr>
                            <tr v-if="orders.data.length === 0">
                                <td colspan="7" class="px-5 py-8 text-center text-slate-500">Belum ada Purchase Order.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
