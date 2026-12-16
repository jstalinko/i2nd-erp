<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    receipts: { type: Object, required: true },
});
</script>

<template>
    <Head title="Goods Receipt" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Goods Receipt (Penerimaan Barang)</h1>
                <p class="mt-1 text-sm text-slate-600">Daftar penerimaan barang dari PO yang sudah diposting ke stok.</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">No. Receipt</th>
                                <th class="px-4 py-3">No. PO</th>
                                <th class="px-4 py-3">Supplier</th>
                                <th class="px-4 py-3">Gudang</th>
                                <th class="px-4 py-3 text-right">Total Cost</th>
                                <th class="px-4 py-3">Invoice AP</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="gr in receipts.data" :key="gr.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900">{{ gr.receipt_number }}</td>
                                <td class="px-4 py-3 font-mono text-xs">
                                    <Link :href="`/purchasing/orders/${gr.po_id}`" class="text-indigo-700 hover:underline">{{ gr.po_number }}</Link>
                                </td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ gr.supplier_name }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ gr.branch_code }} / {{ gr.warehouse_code }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ gr.total_cost }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ gr.invoice_number || '-' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/purchasing/receipts/${gr.id}`" class="font-medium text-slate-700 hover:underline">Detail</Link>
                                </td>
                            </tr>
                            <tr v-if="receipts.data.length === 0">
                                <td colspan="7" class="px-5 py-8 text-center text-slate-500">Belum ada Goods Receipt.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
