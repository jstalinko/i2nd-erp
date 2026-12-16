<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    sale: { type: Object, required: true },
    returnWarehouses: { type: Array, required: true },
    defaultReturnWarehouseId: { type: Number, default: null },
    canCreateReturn: { type: Boolean, default: false },
});

const showReturnForm = ref(false);

const returnDraftItems = ref(
    props.sale.items.map((item) => ({
        sale_item_id: item.id,
        product_name: item.product_name,
        variant_sku: item.variant_sku,
        tracking_type: item.tracking_type,
        returnable_quantity: Number(item.returnable_quantity),
        quantity: '0',
        condition: 'NEEDS_INSPECTION',
        restock_warehouse_id: props.defaultReturnWarehouseId ?? '',
        selected_serial_ids: [],
        available_serials: item.serials.filter((s) => s.active_serial_key !== null),
    }))
);

const returnForm = useForm({
    reason: '',
    items: [],
});

const hasReturnableItems = computed(() =>
    props.sale.items.some((item) => Number(item.returnable_quantity) > 0)
);

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function toggleSerial(draft, serialId) {
    if (draft.selected_serial_ids.includes(serialId)) {
        draft.selected_serial_ids = draft.selected_serial_ids.filter((id) => id !== serialId);
    } else {
        draft.selected_serial_ids = [...draft.selected_serial_ids, serialId];
    }
    draft.quantity = String(draft.selected_serial_ids.length);
}

function submitReturn() {
    const selected = returnDraftItems.value
        .filter((d) => Number(d.quantity || 0) > 0)
        .map((d) => ({
            sale_item_id: d.sale_item_id,
            quantity: String(d.quantity),
            condition: d.condition,
            restock_warehouse_id: d.restock_warehouse_id ? Number(d.restock_warehouse_id) : null,
            ...(d.tracking_type === 'SERIALIZED' ? { serial_ids: d.selected_serial_ids } : {}),
        }));

    returnForm.items = selected;
    returnForm.post(`/sales/${props.sale.id}/returns`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="`Invoice ${sale.invoice_number}`" />

    <AppLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <Link href="/sales" class="text-xs font-medium text-slate-500 hover:underline">← Riwayat Penjualan</Link>
                    </div>
                    <h1 class="mt-1 font-mono text-2xl font-bold text-slate-900">{{ sale.invoice_number }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ sale.branch.code }} — {{ sale.branch.name }} / {{ sale.warehouse.code }} · Kasir: {{ sale.cashier?.name || '-' }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">
                        {{ sale.status }} (Immutable)
                    </span>
                    <Link
                        :href="`/sales/${sale.id}/receipt`"
                        class="rounded-lg bg-slate-900 px-3.5 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        Cetak Struk
                    </Link>
                    <button
                        v-if="canCreateReturn && hasReturnableItems"
                        type="button"
                        class="rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2 text-sm font-medium text-amber-900 hover:bg-amber-100"
                        @click="showReturnForm = !showReturnForm"
                    >
                        {{ showReturnForm ? 'Tutup Form Retur' : 'Ajukan Retur Penjualan' }}
                    </button>
                </div>
            </div>

            <!-- Inline Sales Return Form -->
            <form
                v-if="showReturnForm"
                class="space-y-4 rounded-xl border border-amber-200 bg-amber-50/50 p-5"
                @submit.prevent="submitReturn"
            >
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Ajukan Retur Penjualan</h2>
                    <p class="text-xs text-slate-600">
                        Retur memerlukan persetujuan manager. Unit IMEI yang diretur akan masuk ke gudang inspeksi dengan status <strong>RETURNED</strong> (tidak otomatis dijual kembali).
                    </p>
                </div>

                <div v-if="Object.keys(returnForm.errors).length > 0" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                    <div v-for="(msg, field) in returnForm.errors" :key="field">{{ msg }}</div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700">Alasan Retur</label>
                    <input
                        v-model="returnForm.reason"
                        type="text"
                        required
                        placeholder="Contoh: Layar berkedip / pelanggan tukar tipe"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    />
                </div>

                <div class="space-y-3">
                    <div
                        v-for="draft in returnDraftItems"
                        :key="draft.sale_item_id"
                        class="rounded-lg border border-slate-200 bg-white p-3 text-xs"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-semibold text-slate-900">{{ draft.product_name }}</span>
                                <span class="ml-2 font-mono text-slate-500">{{ draft.variant_sku }}</span>
                                <span class="ml-2 text-slate-500">Sisa bisa diretur: {{ draft.returnable_quantity }}</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <select
                                    v-model="draft.restock_warehouse_id"
                                    class="rounded border border-slate-300 px-2 py-1 text-xs"
                                >
                                    <option v-for="w in returnWarehouses" :key="w.id" :value="w.id">
                                        {{ w.code }} — {{ w.name }} ({{ w.type }})
                                    </option>
                                </select>
                                <input
                                    v-if="draft.tracking_type !== 'SERIALIZED'"
                                    v-model="draft.quantity"
                                    type="number"
                                    min="0"
                                    :max="draft.returnable_quantity"
                                    step="1"
                                    class="w-20 rounded border border-slate-300 px-2 py-1 font-mono text-xs"
                                />
                            </div>
                        </div>

                        <div v-if="draft.tracking_type === 'SERIALIZED'" class="mt-2 flex flex-wrap gap-2">
                            <label
                                v-for="s in draft.available_serials"
                                :key="s.id"
                                class="inline-flex items-center gap-1.5 rounded border border-slate-200 bg-slate-50 px-2 py-1 font-mono text-[11px]"
                            >
                                <input
                                    type="checkbox"
                                    :checked="draft.selected_serial_ids.includes(s.id)"
                                    @change="toggleSerial(draft, s.id)"
                                />
                                <span>{{ s.imei1 }}</span>
                            </label>
                            <span v-if="draft.available_serials.length === 0" class="text-slate-400">Semua unit IMEI sudah diretur.</span>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="returnForm.processing"
                        class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700 disabled:opacity-50"
                    >
                        {{ returnForm.processing ? 'Mengirim...' : 'Kirim Pengajuan Retur' }}
                    </button>
                </div>
            </form>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Pelanggan</div>
                    <div class="mt-1 font-semibold text-slate-900">{{ sale.customer?.name || 'Walk-in Customer' }}</div>
                    <div class="text-xs text-slate-500">{{ sale.customer?.phone || '-' }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Grand Total</div>
                    <div class="mt-1 font-mono text-lg font-bold text-slate-900">Rp {{ formatMoney(sale.grand_total) }}</div>
                    <div class="text-xs text-slate-500">Diskon: Rp {{ formatMoney(sale.discount_total) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Dibayar / Kembalian</div>
                    <div class="mt-1 font-mono text-base font-semibold text-emerald-700">Rp {{ formatMoney(sale.paid_total) }}</div>
                    <div class="text-xs text-slate-500">Kembalian: Rp {{ formatMoney(sale.change_total) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Referensi Dokumen</div>
                    <div class="mt-1 text-xs">
                        Stok:
                        <Link v-if="sale.movement" :href="`/inventory/movements/${sale.movement.id}`" class="font-mono font-medium text-indigo-600 hover:underline">
                            {{ sale.movement.movement_number }}
                        </Link>
                        <span v-else>-</span>
                    </div>
                    <div class="mt-0.5 text-xs">
                        Jurnal: <span class="font-mono font-medium text-slate-800">{{ sale.journal?.transaction_number || '-' }}</span>
                    </div>
                </div>
            </div>

            <!-- Items Table -->
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Item Penjualan</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Produk / SKU</th>
                                <th class="px-4 py-3 text-right">Qty</th>
                                <th class="px-4 py-3 text-right">Retur</th>
                                <th class="px-4 py-3 text-right">Harga</th>
                                <th class="px-4 py-3 text-right">Diskon</th>
                                <th class="px-4 py-3 text-right">HPP Snapshot</th>
                                <th class="px-4 py-3 text-right">Line Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in sale.items" :key="item.id">
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                    <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }}</div>
                                    <div v-if="item.serials.length > 0" class="mt-1 flex flex-wrap gap-1">
                                        <span
                                            v-for="s in item.serials"
                                            :key="s.id"
                                            class="rounded bg-indigo-50 px-1.5 py-0.5 font-mono text-[10px] text-indigo-800"
                                        >
                                            IMEI: {{ s.imei1 }} ({{ s.status }})
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ Number(item.quantity) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-amber-700">{{ Number(item.returned_quantity) }}</td>
                                <td class="px-4 py-3 text-right font-mono">Rp {{ formatMoney(item.unit_price) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-rose-600">Rp {{ formatMoney(item.discount_amount) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-500">Rp {{ formatMoney(item.unit_cost) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-slate-900">Rp {{ formatMoney(item.line_total) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Split Payments + Receivable + Journal -->
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-sm font-semibold text-slate-900">Alokasi Pembayaran (Split Payment)</h2>
                    <div class="mt-3 space-y-2 text-sm">
                        <div
                            v-for="p in sale.payments"
                            :key="p.id"
                            class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2"
                        >
                            <div>
                                <div class="font-medium text-slate-900">{{ p.method_name }}</div>
                                <div class="font-mono text-xs text-slate-500">{{ p.payment_number }} · {{ p.account_name }}</div>
                            </div>
                            <div class="font-mono font-semibold text-slate-900">Rp {{ formatMoney(p.amount) }}</div>
                        </div>
                        <div v-if="sale.payments.length === 0" class="text-xs text-slate-500">Tidak ada pembayaran tunai/bank langsung.</div>
                    </div>

                    <div v-if="sale.receivable" class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs">
                        <div class="font-semibold text-amber-900">Piutang Pelanggan ({{ sale.receivable.status }})</div>
                        <div class="mt-1 flex justify-between text-amber-800">
                            <span>Sisa Piutang (Jatuh tempo {{ sale.receivable.due_date }}):</span>
                            <span class="font-mono font-bold">Rp {{ formatMoney(sale.receivable.outstanding) }}</span>
                        </div>
                    </div>
                </div>

                <!-- Balanced Double-Entry Journal -->
                <div v-if="sale.journal" class="rounded-xl border border-slate-200 bg-white p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-900">Jurnal Akuntansi ({{ sale.journal.transaction_number }})</h2>
                        <span class="rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">BALANCED</span>
                    </div>
                    <table class="mt-3 min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="text-left text-slate-500">
                            <tr>
                                <th class="py-2">Akun</th>
                                <th class="py-2 text-right">Debit</th>
                                <th class="py-2 text-right">Kredit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="l in sale.journal.lines" :key="l.id">
                                <td class="py-2">
                                    <span class="font-mono font-semibold text-slate-800">{{ l.account_code }}</span>
                                    <span class="ml-1 text-slate-700">{{ l.account_name }}</span>
                                </td>
                                <td class="py-2 text-right font-mono">{{ Number(l.debit) > 0 ? `Rp ${formatMoney(l.debit)}` : '-' }}</td>
                                <td class="py-2 text-right font-mono">{{ Number(l.credit) > 0 ? `Rp ${formatMoney(l.credit)}` : '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Linked Returns -->
            <div v-if="sale.returns.length > 0" class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-sm font-semibold text-slate-900">Dokumen Retur Terkait</h2>
                <div class="mt-3 space-y-2 text-sm">
                    <div
                        v-for="r in sale.returns"
                        :key="r.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2"
                    >
                        <div>
                            <Link :href="`/sales/returns/${r.id}`" class="font-mono font-semibold text-indigo-600 hover:underline">
                                {{ r.return_number }}
                            </Link>
                            <span class="ml-2 text-xs text-slate-600">{{ r.reason }}</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="font-mono text-xs font-semibold">Rp {{ formatMoney(r.refund_total) }}</span>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">{{ r.status }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
