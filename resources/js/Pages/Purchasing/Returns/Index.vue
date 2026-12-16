<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    returns: { type: Object, required: true },
});
</script>

<template>
    <Head title="Retur Pembelian" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Retur Pembelian ke Supplier</h1>
                <p class="mt-1 text-sm text-slate-600">Daftar dokumen retur pembelian yang mengurangi stok dan hutang supplier.</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">No. Retur</th>
                                <th class="px-4 py-3">Supplier</th>
                                <th class="px-4 py-3">Goods Receipt</th>
                                <th class="px-4 py-3">Alasan</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="ret in returns.data" :key="ret.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900">{{ ret.return_number }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ ret.supplier_name }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ ret.receipt_number }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ ret.reason }}</td>
                                <td class="px-4 py-3 text-right font-mono font-medium text-rose-700">{{ ret.total }}</td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/purchasing/returns/${ret.id}`" class="font-medium text-slate-700 hover:underline">Detail</Link>
                                </td>
                            </tr>
                            <tr v-if="returns.data.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">Belum ada retur pembelian.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
