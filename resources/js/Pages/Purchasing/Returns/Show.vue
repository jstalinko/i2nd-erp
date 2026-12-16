<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    purchaseReturn: { type: Object, required: true },
});
</script>

<template>
    <Head :title="`Retur ${purchaseReturn.return_number}`" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <span class="rounded bg-rose-700 px-2.5 py-0.5 font-mono text-xs font-semibold text-white">{{ purchaseReturn.return_number }}</span>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ purchaseReturn.supplier.name }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Receipt:
                        <Link :href="`/purchasing/receipts/${purchaseReturn.goods_receipt.id}`" class="font-mono text-indigo-700 hover:underline">{{ purchaseReturn.goods_receipt.receipt_number }}</Link>
                        · Alasan: {{ purchaseReturn.reason }} · Total Credit Note: <span class="font-mono font-semibold text-slate-900">{{ purchaseReturn.total }}</span>
                    </p>
                </div>
                <Link href="/purchasing/returns" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    ← Daftar Retur
                </Link>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Varian</th>
                            <th class="px-4 py-3 text-right">Qty</th>
                            <th class="px-4 py-3 text-right">Unit Cost</th>
                            <th class="px-4 py-3 text-right">Total</th>
                            <th class="px-4 py-3">IMEI Diretur</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in purchaseReturn.items" :key="item.id">
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }}</div>
                            </td>
                            <td class="px-4 py-3 text-right font-mono">{{ item.quantity }}</td>
                            <td class="px-4 py-3 text-right font-mono">{{ item.unit_cost }}</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold">{{ item.line_total }}</td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <div v-for="s in item.serials" :key="s.id">{{ s.imei1 }}</div>
                                <span v-if="item.serials.length === 0" class="text-slate-400">-</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
