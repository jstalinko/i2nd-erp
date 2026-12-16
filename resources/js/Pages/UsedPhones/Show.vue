<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    purchase: { type: Object, required: true },
    paymentMethods: { type: Array, required: true },
    maxPriceWithoutApproval: { type: String, required: true },
    canApprove: { type: Boolean, default: false },
    canPost: { type: Boolean, default: false },
});

const showReject = ref(false);
const rejectForm = useForm({ reason: '' });
const postForm = useForm({
    payment_method_id: props.paymentMethods[0]?.id ?? '',
});

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function approveDeal() {
    router.post(`/used-phones/${props.purchase.id}/approve`);
}

function submitReject() {
    rejectForm.post(`/used-phones/${props.purchase.id}/reject`, {
        onSuccess: () => {
            showReject.value = false;
        },
    });
}

function submitPostAndPay() {
    postForm.post(`/used-phones/${props.purchase.id}/post`);
}

function releaseQc(itemId) {
    router.post(`/used-phones/${props.purchase.id}/items/${itemId}/release-qc`);
}
</script>

<template>
    <Head :title="`HP Bekas ${purchase.purchase_number}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <Link href="/used-phones" class="text-xs font-medium text-slate-500 hover:underline">← Daftar Pembelian HP Bekas</Link>
                    <h1 class="mt-1 font-mono text-2xl font-bold text-slate-900">{{ purchase.purchase_number }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Penjual: {{ purchase.customer.name }} · Cabang {{ purchase.branch.code }} · {{ purchase.purchase_date }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-800">
                        {{ purchase.status_label }}
                    </span>

                    <button
                        v-if="['INSPECTED', 'PENDING_APPROVAL'].includes(purchase.status) && canApprove"
                        type="button"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
                        @click="approveDeal"
                    >
                        Setujui Harga
                    </button>

                    <button
                        v-if="!['POSTED', 'REJECTED', 'CANCELLED'].includes(purchase.status) && canPost"
                        type="button"
                        class="rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100"
                        @click="showReject = !showReject"
                    >
                        Tolak Deal
                    </button>
                </div>
            </div>

            <!-- Pay & Post Box -->
            <form
                v-if="['INSPECTED', 'APPROVED'].includes(purchase.status) && canPost"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4"
                @submit.prevent="submitPostAndPay"
            >
                <div class="flex-1 text-xs text-emerald-900">
                    <div class="font-semibold">Bayar Penjual & Terima ke Stok (Status QC/RECEIVED)</div>
                    <div>Total dibayarkan: <strong class="font-mono">Rp {{ formatMoney(purchase.total) }}</strong></div>
                    <div v-if="Object.keys(postForm.errors).length > 0" class="mt-1 text-rose-700">
                        <div v-for="(msg, k) in postForm.errors" :key="k">{{ msg }}</div>
                    </div>
                </div>
                <select v-model="postForm.payment_method_id" class="rounded-lg border border-emerald-300 bg-white px-3 py-2 text-sm">
                    <option v-for="m in paymentMethods" :key="m.id" :value="m.id">{{ m.name }}</option>
                </select>
                <button type="submit" :disabled="postForm.processing" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    Bayar & Posting Stok
                </button>
            </form>

            <!-- Reject Form -->
            <form v-if="showReject" class="flex flex-wrap items-end gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4" @submit.prevent="submitReject">
                <div class="flex-1">
                    <label class="block text-xs font-medium text-rose-900">Alasan Penolakan</label>
                    <input v-model="rejectForm.reason" type="text" required class="mt-1 block w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-sm" />
                </div>
                <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white">Konfirmasi Tolak</button>
            </form>

            <!-- Items & Inspection Detail -->
            <div class="space-y-4">
                <div v-for="item in purchase.items" :key="item.id" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3 text-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-slate-900">{{ item.product_name }} ({{ item.variant_sku }})</div>
                            <div class="mt-0.5 text-xs text-slate-600">
                                {{ item.inspection?.brand }} {{ item.inspection?.model }}
                                {{ item.inspection?.storage ? `· ${item.inspection.storage}` : '' }}
                                {{ item.inspection?.color ? `· ${item.inspection.color}` : '' }}
                                · Tujuan: {{ item.target_warehouse }}
                            </div>
                        </div>
                        <div class="text-right font-mono">
                            <div class="text-xs text-slate-500">Tawaran: Rp {{ formatMoney(item.offered_price) }}</div>
                            <div class="text-base font-bold text-slate-900">Deal: Rp {{ formatMoney(item.agreed_price) }}</div>
                        </div>
                    </div>

                    <div v-if="item.inspection" class="grid grid-cols-1 gap-2 rounded-lg bg-slate-50 p-3 text-xs sm:grid-cols-4">
                        <div><span class="text-slate-500">IMEI1:</span> <span class="font-mono font-semibold">{{ item.inspection.imei1 }}</span></div>
                        <div><span class="text-slate-500">Grade:</span> <span class="font-semibold">{{ item.inspection.condition_grade }}</span></div>
                        <div><span class="text-slate-500">Hasil:</span> <span class="font-semibold">{{ item.inspection.inspection_result }}</span></div>
                        <div><span class="text-slate-500">Inspektor:</span> {{ item.inspection.inspector }}</div>
                        <div v-if="item.inspection.cosmetic_notes" class="sm:col-span-4 text-slate-700">
                            Catatan fisik: {{ item.inspection.cosmetic_notes }}
                        </div>
                    </div>

                    <!-- Serial & QC Release -->
                    <div v-if="item.serial" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-xs">
                        <div>
                            <span class="font-semibold text-indigo-900">Unit Inventori:</span>
                            <span class="ml-1 font-mono">{{ item.serial.imei1 }}</span>
                            · Kondisi: <strong>{{ item.serial.condition }}</strong>
                            · Cost: <strong class="font-mono">Rp {{ formatMoney(item.serial.unit_cost) }}</strong>
                            · Status: <strong class="font-mono">{{ item.serial.status }}</strong>
                        </div>
                        <button
                            v-if="item.serial.status === 'RECEIVED' && canApprove"
                            type="button"
                            class="rounded-md bg-emerald-600 px-3 py-1 text-xs font-semibold text-white hover:bg-emerald-700"
                            @click="releaseQc(item.id)"
                        >
                            Lulus QC → Rilis ke AVAILABLE
                        </button>
                    </div>
                </div>
            </div>

            <!-- Finance Payment + Journal + Attachments -->
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                <div v-if="purchase.journal" class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-sm font-semibold text-slate-900">Jurnal Pembelian ({{ purchase.journal.transaction_number }})</h2>
                    <table class="mt-3 min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="text-left text-slate-500">
                            <tr><th class="py-2">Akun</th><th class="py-2 text-right">Debit</th><th class="py-2 text-right">Kredit</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="l in purchase.journal.lines" :key="l.id">
                                <td class="py-2"><span class="font-mono font-semibold">{{ l.account_code }}</span> {{ l.account_name }}</td>
                                <td class="py-2 text-right font-mono">{{ Number(l.debit) > 0 ? `Rp ${formatMoney(l.debit)}` : '-' }}</td>
                                <td class="py-2 text-right font-mono">{{ Number(l.credit) > 0 ? `Rp ${formatMoney(l.credit)}` : '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="purchase.attachments.length > 0" class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-sm font-semibold text-slate-900">Foto Perangkat & Lampiran</h2>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <a v-for="a in purchase.attachments" :key="a.id" :href="a.url" target="_blank" class="rounded-lg border border-slate-200 p-2 text-xs hover:border-indigo-400">
                            <img :src="a.url" :alt="a.original_name" class="h-24 w-full rounded object-cover" />
                            <div class="mt-1 truncate font-medium">{{ a.original_name }}</div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
