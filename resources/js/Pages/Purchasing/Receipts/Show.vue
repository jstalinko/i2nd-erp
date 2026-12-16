<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    receipt: { type: Object, required: true },
    canReturn: { type: Boolean, required: true },
});

const returnForm = useForm({
    reason: '',
    items: props.receipt.items.map((item) => ({
        goods_receipt_item_id: item.id,
        product_type: item.product_type,
        variant_sku: item.variant_sku,
        product_name: item.product_name,
        returnable_qty: item.returnable_qty,
        available_serials: item.serials.filter((s) => s.status === 'AVAILABLE'),
        quantity: '0',
        serial_ids: [],
    })),
});

function postReturn() {
    const items = returnForm.items
        .filter((it) => (it.product_type === 'SERIALIZED' ? it.serial_ids.length > 0 : Number(it.quantity) > 0))
        .map((it) => ({
            goods_receipt_item_id: it.goods_receipt_item_id,
            quantity: it.product_type === 'SERIALIZED' ? String(it.serial_ids.length) : String(it.quantity),
            serial_ids: it.product_type === 'SERIALIZED' ? it.serial_ids : [],
        }));

    returnForm
        .transform(() => ({ reason: returnForm.reason, items }))
        .post(`/purchasing/receipts/${props.receipt.id}/returns`);
}
</script>

<template>
    <Head :title="`Receipt ${receipt.receipt_number}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-slate-900 px-2.5 py-0.5 font-mono text-xs font-semibold text-white">{{ receipt.receipt_number }}</span>
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">{{ receipt.status }}</span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ receipt.purchase_order.supplier_name }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        PO:
                        <Link :href="`/purchasing/orders/${receipt.purchase_order.id}`" class="font-mono text-indigo-700 hover:underline">{{ receipt.purchase_order.po_number }}</Link>
                        · Gudang: {{ receipt.branch.code }} / {{ receipt.warehouse.code }}
                        <span v-if="receipt.movement">
                            · Mutasi:
                            <Link :href="`/inventory/movements/${receipt.movement.id}`" class="font-mono text-indigo-700 hover:underline">{{ receipt.movement.movement_number }}</Link>
                        </span>
                    </p>
                </div>
                <Link href="/purchasing/receipts" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    ← Daftar Receipt
                </Link>
            </div>

            <!-- Linked Supplier Invoice summary -->
            <div v-if="receipt.supplier_invoice" class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-4">
                <div>
                    <div class="text-xs uppercase text-slate-500">Hutang Supplier (AP)</div>
                    <div class="mt-1 font-mono text-sm font-semibold text-slate-900">{{ receipt.supplier_invoice.invoice_number }}</div>
                    <div class="text-xs text-slate-500">Jatuh tempo: {{ receipt.supplier_invoice.due_date || '-' }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase text-slate-500">Total Tagihan</div>
                    <div class="mt-1 font-mono text-sm font-semibold text-slate-900">{{ receipt.supplier_invoice.total }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase text-slate-500">Credit Note (Retur)</div>
                    <div class="mt-1 font-mono text-sm font-semibold text-amber-700">{{ receipt.supplier_invoice.credit_note_total }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase text-slate-500">Sisa Hutang</div>
                    <div class="mt-1 font-mono text-sm font-bold text-slate-900">{{ receipt.supplier_invoice.outstanding }}</div>
                </div>
            </div>

            <!-- Items -->
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Varian</th>
                            <th class="px-4 py-3 text-right">Diterima</th>
                            <th class="px-4 py-3 text-right">Diretur</th>
                            <th class="px-4 py-3 text-right">Unit Cost</th>
                            <th class="px-4 py-3">IMEI Diterima</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in receipt.items" :key="item.id">
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }}</div>
                            </td>
                            <td class="px-4 py-3 text-right font-mono">{{ item.qty_received }}</td>
                            <td class="px-4 py-3 text-right font-mono text-rose-700">{{ item.returned_qty }}</td>
                            <td class="px-4 py-3 text-right font-mono">{{ item.unit_cost }}</td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <div v-for="s in item.serials" :key="s.id">
                                    <Link :href="`/inventory/serials/${s.id}`" class="text-indigo-700 hover:underline">{{ s.imei1 }}</Link>
                                    <span class="ml-1 text-slate-400">({{ s.status }})</span>
                                </div>
                                <span v-if="item.serials.length === 0" class="text-slate-400">-</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Return Form -->
            <form v-if="canReturn" class="space-y-4 rounded-xl border border-rose-200 bg-white p-6" @submit.prevent="postReturn">
                <div>
                    <h2 class="text-base font-semibold text-rose-900">Buat Retur ke Supplier</h2>
                    <p class="text-xs text-slate-600">Mengurangi stok gudang dan memotong saldo hutang supplier melalui credit note.</p>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700">Alasan Retur</label>
                    <input v-model="returnForm.reason" type="text" required placeholder="Contoh: Barang cacat pabrik" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>

                <div v-for="it in returnForm.items" :key="it.goods_receipt_item_id" class="rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="font-medium">{{ it.product_name }} ({{ it.variant_sku }})</span>
                        <span class="text-xs text-slate-500">Maksimal retur: {{ it.returnable_qty }}</span>
                    </div>
                    <div v-if="it.product_type === 'SERIALIZED'" class="mt-2 flex flex-wrap gap-2">
                        <label v-for="s in it.available_serials" :key="s.id" class="inline-flex items-center gap-1.5 rounded border border-slate-200 bg-white px-2.5 py-1 font-mono text-xs">
                            <input v-model="it.serial_ids" type="checkbox" :value="s.id" class="rounded" />
                            {{ s.imei1 }}
                        </label>
                        <span v-if="it.available_serials.length === 0" class="text-xs text-slate-400">Tidak ada serial AVAILABLE untuk diretur.</span>
                    </div>
                    <div v-else class="mt-2 max-w-xs">
                        <input v-model="it.quantity" type="text" class="block w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs" />
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" :disabled="returnForm.processing" class="rounded-lg bg-rose-700 px-5 py-2 text-sm font-medium text-white hover:bg-rose-800">
                        Posting Retur Pembelian
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
