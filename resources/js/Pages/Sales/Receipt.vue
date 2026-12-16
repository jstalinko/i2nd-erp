<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    receipt: { type: Object, required: true },
});

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function triggerPrint() {
    window.print();
}
</script>

<template>
    <Head :title="`Struk ${receipt.invoice_number}`" />

    <div class="min-h-screen bg-slate-100 px-4 py-6 print:bg-white print:p-0">
        <!-- Toolbar (hidden when printing) -->
        <div class="mx-auto mb-4 flex max-w-md items-center justify-between print:hidden">
            <Link :href="`/sales/${receipt.id}`" class="text-sm font-medium text-slate-700 hover:underline">
                ← Kembali ke Invoice
            </Link>
            <button
                type="button"
                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
                @click="triggerPrint"
            >
                Cetak Struk
            </button>
        </div>

        <!-- Printable Receipt Card -->
        <div class="mx-auto max-w-md rounded-xl border border-slate-200 bg-white p-6 font-mono text-xs text-slate-900 shadow-xs print:max-w-full print:border-0 print:shadow-none">
            <div class="border-b border-dashed border-slate-300 pb-3 text-center">
                <div class="text-base font-bold">{{ receipt.company.name }}</div>
                <div class="mt-0.5 font-semibold">{{ receipt.branch.name }} ({{ receipt.branch.code }})</div>
                <div v-if="receipt.branch.address" class="mt-0.5 text-[11px] text-slate-600">{{ receipt.branch.address }}</div>
                <div v-if="receipt.branch.phone" class="text-[11px] text-slate-600">Telp: {{ receipt.branch.phone }}</div>
            </div>

            <div class="space-y-1 border-b border-dashed border-slate-300 py-3 text-[11px]">
                <div class="flex justify-between">
                    <span>No. Invoice</span>
                    <span class="font-bold">{{ receipt.invoice_number }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Tanggal</span>
                    <span>{{ receipt.sale_date ? new Date(receipt.sale_date).toLocaleString('id-ID') : '-' }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Kasir</span>
                    <span>{{ receipt.cashier || '-' }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Pelanggan</span>
                    <span>{{ receipt.customer }}</span>
                </div>
            </div>

            <div class="space-y-2 border-b border-dashed border-slate-300 py-3">
                <div v-for="(item, idx) in receipt.items" :key="idx">
                    <div class="font-semibold">{{ item.product_name }}</div>
                    <div class="flex justify-between text-[11px] text-slate-700">
                        <span>{{ Number(item.quantity) }} x Rp {{ formatMoney(item.unit_price) }}</span>
                        <span>Rp {{ formatMoney(item.line_total) }}</span>
                    </div>
                    <div v-if="Number(item.discount_amount) > 0" class="text-[10px] text-slate-500">
                        Diskon: -Rp {{ formatMoney(item.discount_amount) }}
                    </div>
                    <div v-if="item.imeis.length > 0" class="text-[10px] text-slate-600">
                        IMEI: {{ item.imeis.join(', ') }}
                    </div>
                </div>
            </div>

            <div class="space-y-1 border-b border-dashed border-slate-300 py-3 text-[11px]">
                <div class="flex justify-between">
                    <span>Subtotal</span>
                    <span>Rp {{ formatMoney(receipt.subtotal) }}</span>
                </div>
                <div v-if="Number(receipt.discount_total) > 0" class="flex justify-between">
                    <span>Diskon</span>
                    <span>-Rp {{ formatMoney(receipt.discount_total) }}</span>
                </div>
                <div v-if="Number(receipt.tax_total) > 0" class="flex justify-between">
                    <span>Pajak</span>
                    <span>Rp {{ formatMoney(receipt.tax_total) }}</span>
                </div>
                <div class="flex justify-between pt-1 text-sm font-bold">
                    <span>GRAND TOTAL</span>
                    <span>Rp {{ formatMoney(receipt.grand_total) }}</span>
                </div>
            </div>

            <div class="space-y-1 py-3 text-[11px]">
                <div v-for="(p, idx) in receipt.payments" :key="idx" class="flex justify-between">
                    <span>Bayar ({{ p.method }})</span>
                    <span>Rp {{ formatMoney(p.amount) }}</span>
                </div>
                <div class="flex justify-between font-semibold">
                    <span>Kembalian</span>
                    <span>Rp {{ formatMoney(receipt.change_total) }}</span>
                </div>
                <div v-if="receipt.receivable_outstanding && Number(receipt.receivable_outstanding) > 0" class="flex justify-between font-bold">
                    <span>Sisa Piutang</span>
                    <span>Rp {{ formatMoney(receipt.receivable_outstanding) }}</span>
                </div>
            </div>

            <div class="border-t border-dashed border-slate-300 pt-3 text-center text-[11px] text-slate-600">
                <div>Terima kasih telah berbelanja!</div>
                <div class="mt-0.5">Simpan struk ini untuk keperluan klaim garansi / retur.</div>
            </div>
        </div>
    </div>
</template>
