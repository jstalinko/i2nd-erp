<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    saleReturn: { type: Object, required: true },
    canApprove: { type: Boolean, default: false },
    canPost: { type: Boolean, default: false },
});

const showRejectBox = ref(false);
const rejectForm = useForm({ reason: '' });

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function approveReturn() {
    router.post(`/sales/returns/${props.saleReturn.id}/approve`);
}

function submitReject() {
    rejectForm.post(`/sales/returns/${props.saleReturn.id}/reject`, {
        onSuccess: () => {
            showRejectBox.value = false;
        },
    });
}

function postReturn() {
    router.post(`/sales/returns/${props.saleReturn.id}/post`);
}
</script>

<template>
    <Head :title="`Retur ${saleReturn.return_number}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <Link href="/sales/returns" class="text-xs font-medium text-slate-500 hover:underline">← Daftar Retur Penjualan</Link>
                    <h1 class="mt-1 font-mono text-2xl font-bold text-slate-900">{{ saleReturn.return_number }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Invoice Asal:
                        <Link :href="`/sales/${saleReturn.sale.id}`" class="font-mono font-semibold text-indigo-600 hover:underline">
                            {{ saleReturn.sale.invoice_number }}
                        </Link>
                        · Cabang {{ saleReturn.branch.code }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-800">
                        {{ saleReturn.status }}
                    </span>

                    <template v-if="saleReturn.status === 'PENDING_APPROVAL' && canApprove">
                        <button
                            type="button"
                            class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
                            @click="approveReturn"
                        >
                            Setujui Retur
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100"
                            @click="showRejectBox = !showRejectBox"
                        >
                            Tolak
                        </button>
                    </template>

                    <button
                        v-if="saleReturn.status === 'APPROVED' && canPost"
                        type="button"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                        @click="postReturn"
                    >
                        Posting Retur (Stok Inspeksi & Jurnal)
                    </button>
                </div>
            </div>

            <form
                v-if="showRejectBox"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4"
                @submit.prevent="submitReject"
            >
                <div class="flex-1">
                    <label class="block text-xs font-medium text-rose-900">Alasan Penolakan</label>
                    <input
                        v-model="rejectForm.reason"
                        type="text"
                        required
                        class="mt-1 block w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-sm"
                    />
                </div>
                <button type="submit" :disabled="rejectForm.processing" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white">
                    Konfirmasi Tolak
                </button>
            </form>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Alasan Retur</div>
                    <div class="mt-1 text-sm font-medium text-slate-900">{{ saleReturn.reason }}</div>
                    <div v-if="saleReturn.rejected_reason" class="mt-1 text-xs text-rose-600">
                        Ditolak: {{ saleReturn.rejected_reason }}
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Nilai Refund</div>
                    <div class="mt-1 font-mono text-lg font-bold text-slate-900">Rp {{ formatMoney(saleReturn.refund_total) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 text-xs space-y-1">
                    <div>Diajukan oleh: <strong>{{ saleReturn.created_by || '-' }}</strong></div>
                    <div>Disetujui oleh: <strong>{{ saleReturn.approved_by || '-' }}</strong></div>
                    <div v-if="saleReturn.movement">
                        Stok Movement:
                        <Link :href="`/inventory/movements/${saleReturn.movement.id}`" class="font-mono font-semibold text-indigo-600 hover:underline">
                            {{ saleReturn.movement.movement_number }}
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Items -->
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Item Retur</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Produk</th>
                                <th class="px-4 py-3">Gudang Inspeksi</th>
                                <th class="px-4 py-3">Kondisi</th>
                                <th class="px-4 py-3 text-right">Qty</th>
                                <th class="px-4 py-3 text-right">Refund</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in saleReturn.items" :key="item.id">
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                    <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }}</div>
                                    <div v-if="item.serials.length > 0" class="mt-1 flex flex-wrap gap-1">
                                        <span
                                            v-for="s in item.serials"
                                            :key="s.id"
                                            class="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] text-amber-900"
                                        >
                                            IMEI: {{ s.imei1 }} — Status: {{ s.status }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-700">{{ item.restock_warehouse || '-' }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ item.condition }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ Number(item.quantity) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold">Rp {{ formatMoney(item.refund_amount) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Reversal Journal -->
            <div v-if="saleReturn.journal" class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-sm font-semibold text-slate-900">Jurnal Pembalikan ({{ saleReturn.journal.transaction_number }})</h2>
                <table class="mt-3 min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="text-left text-slate-500">
                        <tr>
                            <th class="py-2">Akun</th>
                            <th class="py-2 text-right">Debit</th>
                            <th class="py-2 text-right">Kredit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="l in saleReturn.journal.lines" :key="l.id">
                            <td class="py-2">
                                <span class="font-mono font-semibold">{{ l.account_code }}</span>
                                <span class="ml-1">{{ l.account_name }}</span>
                            </td>
                            <td class="py-2 text-right font-mono">{{ Number(l.debit) > 0 ? `Rp ${formatMoney(l.debit)}` : '-' }}</td>
                            <td class="py-2 text-right font-mono">{{ Number(l.credit) > 0 ? `Rp ${formatMoney(l.credit)}` : '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
