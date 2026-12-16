<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    order: { type: Object, required: true },
    canSubmit: { type: Boolean, required: true },
    canApprove: { type: Boolean, required: true },
    canCancel: { type: Boolean, required: true },
    canReceive: { type: Boolean, required: true },
});

const rejectForm = useForm({ rejected_reason: '' });

const receiptForm = useForm({
    notes: '',
    allow_over_receipt: false,
    items: props.order.items.map((item) => ({
        purchase_order_item_id: item.id,
        product_type: item.product_type,
        variant_sku: item.variant_sku,
        product_name: item.product_name,
        outstanding_quantity: item.outstanding_quantity,
        qty_received: Number(item.outstanding_quantity) > 0 ? item.outstanding_quantity : '0',
        unit_cost: item.unit_price,
        imeis_text: '',
    })),
});

function submitPo() {
    router.post(`/purchasing/orders/${props.order.id}/submit`);
}

function approvePo() {
    router.post(`/purchasing/orders/${props.order.id}/approve`);
}

function rejectPo() {
    rejectForm.post(`/purchasing/orders/${props.order.id}/reject`);
}

function cancelPo() {
    if (!confirm(`Batalkan PO ${props.order.po_number}?`)) {
        return;
    }
    router.post(`/purchasing/orders/${props.order.id}/cancel`);
}

function postReceipt() {
    const itemsToPost = receiptForm.items
        .filter((it) => Number(it.qty_received) > 0)
        .map((it) => {
            const payload = {
                purchase_order_item_id: it.purchase_order_item_id,
                qty_received: String(it.qty_received),
                unit_cost: String(it.unit_cost),
            };
            if (it.product_type === 'SERIALIZED') {
                const lines = it.imeis_text
                    .split(/\r?\n/)
                    .map((l) => l.trim())
                    .filter((l) => l.length > 0);
                payload.new_serials = lines.map((line) => {
                    const parts = line.split(',').map((p) => p.trim());
                    return {
                        imei1: parts[0] ?? '',
                        imei2: parts[1] || null,
                        serial_number: parts[2] || null,
                        unit_cost: String(it.unit_cost),
                    };
                });
            }
            return payload;
        });

    receiptForm
        .transform(() => ({
            notes: receiptForm.notes,
            allow_over_receipt: receiptForm.allow_over_receipt,
            items: itemsToPost,
        }))
        .post(`/purchasing/orders/${props.order.id}/receipts`);
}
</script>

<template>
    <Head :title="`PO ${order.po_number}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-slate-900 px-2.5 py-0.5 font-mono text-xs font-semibold text-white">{{ order.po_number }}</span>
                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-800">{{ order.status_label }}</span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ order.supplier.name }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ order.branch.code }} / {{ order.warehouse.code }} — {{ order.warehouse.name }} · Order: {{ order.order_date }} · Grand Total: <span class="font-mono font-semibold text-slate-900">{{ order.grand_total }}</span>
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <Link href="/purchasing/orders" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        ← Daftar PO
                    </Link>
                    <button v-if="order.status === 'DRAFT' && canSubmit" type="button" class="rounded-lg bg-indigo-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-indigo-800" @click="submitPo">
                        Ajukan Approval
                    </button>
                    <button v-if="order.status === 'PENDING_APPROVAL' && canApprove" type="button" class="rounded-lg bg-emerald-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-emerald-800" @click="approvePo">
                        Approve PO
                    </button>
                    <button
                        v-if="['DRAFT', 'PENDING_APPROVAL', 'APPROVED'].includes(order.status) && order.goods_receipts.length === 0 && canCancel"
                        type="button"
                        class="rounded-lg border border-rose-300 bg-white px-3.5 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50"
                        @click="cancelPo"
                    >
                        Batalkan
                    </button>
                </div>
            </div>

            <div v-if="order.rejected_reason" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                PO Ditolak: {{ order.rejected_reason }}
            </div>

            <!-- Items table -->
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Varian</th>
                                <th class="px-4 py-3 text-right">Order</th>
                                <th class="px-4 py-3 text-right">Diterima</th>
                                <th class="px-4 py-3 text-right">Sisa</th>
                                <th class="px-4 py-3 text-right">Harga Satuan</th>
                                <th class="px-4 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in order.items" :key="item.id">
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                    <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }} ({{ item.product_type }})</div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ item.quantity }} {{ item.unit_abbreviation }}</td>
                                <td class="px-4 py-3 text-right font-mono text-emerald-700">{{ item.received_quantity }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-amber-700">{{ item.outstanding_quantity }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ item.unit_price }}</td>
                                <td class="px-4 py-3 text-right font-mono font-medium">{{ item.line_total }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Reject form when pending -->
            <form v-if="order.status === 'PENDING_APPROVAL' && canApprove" class="flex flex-wrap gap-2 rounded-xl border border-rose-200 bg-white p-4" @submit.prevent="rejectPo">
                <input v-model="rejectForm.rejected_reason" type="text" required placeholder="Alasan penolakan PO..." class="min-w-[240px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                <button type="submit" :disabled="rejectForm.processing" class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-medium text-white hover:bg-rose-800">Tolak PO</button>
            </form>

            <!-- Goods Receipt Form (Partial / Full + IMEI Scan) -->
            <form
                v-if="order.can_receive_goods && canReceive"
                class="space-y-4 rounded-xl border border-emerald-200 bg-white p-6"
                @submit.prevent="postReceipt"
            >
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Penerimaan Barang (Goods Receipt)</h2>
                    <p class="text-xs text-slate-600">
                        Mendukung penerimaan parsial. Untuk produk SERIALIZED, masukkan 1 IMEI per baris (format: <code>IMEI1</code> atau <code>IMEI1,IMEI2,SN</code>).
                    </p>
                </div>

                <div v-for="(it, idx) in receiptForm.items" :key="it.purchase_order_item_id" class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <div class="font-medium text-slate-900">
                            {{ it.product_name }} <span class="font-mono text-xs text-slate-500">({{ it.variant_sku }} · {{ it.product_type }})</span>
                        </div>
                        <div class="text-xs text-amber-700">Sisa outstanding: {{ it.outstanding_quantity }}</div>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Qty Diterima (0 untuk lewati)</label>
                            <input v-model="it.qty_received" type="text" class="mt-1 block w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-sm" />
                            <p v-if="receiptForm.errors[`items.${idx}.qty_received`]" class="mt-1 text-xs text-rose-600">
                                {{ receiptForm.errors[`items.${idx}.qty_received`] }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Unit Cost</label>
                            <input v-model="it.unit_cost" type="text" class="mt-1 block w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-sm" />
                        </div>
                    </div>
                    <div v-if="it.product_type === 'SERIALIZED' && Number(it.qty_received) > 0">
                        <label class="block text-xs font-medium text-slate-700">Scan / Input IMEI ({{ it.qty_received }} baris)</label>
                        <textarea v-model="it.imeis_text" rows="3" placeholder="351234567890123" class="mt-1 block w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs" />
                    </div>
                </div>

                <p v-if="receiptForm.errors.imei" class="text-xs text-rose-600">{{ receiptForm.errors.imei }}</p>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4">
                    <label v-if="canApprove" class="flex items-center gap-2 text-xs text-slate-700">
                        <input v-model="receiptForm.allow_over_receipt" type="checkbox" class="rounded border-slate-300" />
                        Override over-receipt (hanya pemegang izin purchases.approve)
                    </label>
                    <button type="submit" :disabled="receiptForm.processing" class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-medium text-white hover:bg-emerald-800">
                        {{ receiptForm.processing ? 'Memproses...' : 'Posting Goods Receipt' }}
                    </button>
                </div>
            </form>

            <!-- Receipt history -->
            <div v-if="order.goods_receipts.length > 0" class="rounded-xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-5 py-3.5 text-sm font-semibold text-slate-900">
                    Riwayat Goods Receipt ({{ order.goods_receipts.length }})
                </div>
                <div class="divide-y divide-slate-100">
                    <div v-for="gr in order.goods_receipts" :key="gr.id" class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                        <div>
                            <Link :href="`/purchasing/receipts/${gr.id}`" class="font-mono font-semibold text-indigo-700 hover:underline">{{ gr.receipt_number }}</Link>
                            <span class="ml-2 text-xs text-slate-500">oleh {{ gr.received_by }} · {{ gr.received_at }}</span>
                        </div>
                        <div class="font-mono font-medium text-slate-900">{{ gr.total_cost }}</div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
