<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    invoices: { type: Object, required: true },
});
</script>

<template>
    <Head title="Hutang Supplier (AP)" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Hutang Supplier (Accounts Payable)</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Tercipta otomatis saat Goods Receipt diposting dan berkurang oleh Retur Pembelian (pembayaran diproses pada modul Finance).
                </p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">No. Invoice</th>
                                <th class="px-4 py-3">Supplier</th>
                                <th class="px-4 py-3">PO / Receipt</th>
                                <th class="px-4 py-3">Jatuh Tempo</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="px-4 py-3 text-right">Credit Note</th>
                                <th class="px-4 py-3 text-right">Sisa Hutang</th>
                                <th class="px-4 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="inv in invoices.data" :key="inv.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900">{{ inv.invoice_number }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ inv.supplier_name }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ inv.po_number }} / {{ inv.receipt_number }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ inv.due_date || '-' }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ inv.total }}</td>
                                <td class="px-4 py-3 text-right font-mono text-amber-700">{{ inv.credit_note_total }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-slate-900">{{ inv.outstanding }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">{{ inv.status_label }}</span>
                                </td>
                            </tr>
                            <tr v-if="invoices.data.length === 0">
                                <td colspan="8" class="px-5 py-8 text-center text-slate-500">Belum ada hutang supplier.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
