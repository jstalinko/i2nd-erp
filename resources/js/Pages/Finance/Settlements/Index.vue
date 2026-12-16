<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    openPayables: { type: Array, required: true },
    openReceivables: { type: Array, required: true },
    reconciliation: { type: Object, required: true },
    branches: { type: Array, required: true },
    paymentMethods: { type: Array, required: true },
    financialAccounts: { type: Array, required: true },
    canPost: { type: Boolean, default: false },
});

const form = useForm({
    branch_id: props.branches[0]?.id ?? '',
    target_type: 'AP',
    payment_method_id: props.paymentMethods[0]?.id ?? '',
    financial_account_id: '',
    amount: '',
    idempotency_key: `settle-${Date.now()}`,
    allocations: [{ document_id: '', amount: '' }],
});

function fmt(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function selectDoc(type, doc) {
    form.target_type = type;
    form.amount = doc.outstanding;
    form.allocations = [{ document_id: doc.id, amount: doc.outstanding }];
    form.idempotency_key = `settle-${type}-${doc.id}-${Date.now()}`;
}

function submit() {
    form.post('/finance/settlements', {
        onSuccess: () => {
            form.amount = '';
            form.allocations = [{ document_id: '', amount: '' }];
            form.idempotency_key = `settle-${Date.now()}`;
        },
    });
}
</script>

<template>
    <Head title="Pembayaran AP & AR" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Pembayaran Hutang (AP) & Piutang (AR)</h1>
                    <p class="mt-1 text-sm text-slate-600">Alokasi pembayaran parsial/split dengan idempotency dan rekonsiliasi saldo otomatis.</p>
                </div>
                <span :class="['rounded-full px-3 py-1 text-xs font-semibold', reconciliation.matched ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800']">
                    Rekonsiliasi AP/AR: {{ reconciliation.matched ? 'MATCHED' : 'MISMATCH' }}
                </span>
            </div>

            <form v-if="canPost" class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 text-xs" @submit.prevent="submit">
                <h2 class="text-sm font-semibold text-slate-900">Catat Pelunasan / Alokasi Pembayaran</h2>
                <div v-if="Object.keys(form.errors).length > 0" class="rounded bg-rose-50 p-2 text-rose-700">
                    <div v-for="(msg, k) in form.errors" :key="k">{{ msg }}</div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-5">
                    <select v-model="form.target_type" class="rounded border border-slate-300 px-2.5 py-2">
                        <option value="AP">Bayar Hutang Supplier (AP)</option>
                        <option value="AR">Terima Piutang Pelanggan (AR)</option>
                    </select>
                    <select v-model="form.branch_id" class="rounded border border-slate-300 px-2.5 py-2">
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                    </select>
                    <select v-model="form.payment_method_id" class="rounded border border-slate-300 px-2.5 py-2">
                        <option v-for="m in paymentMethods" :key="m.id" :value="m.id">{{ m.name }}</option>
                    </select>
                    <input v-model="form.amount" type="number" min="0.01" step="0.01" required placeholder="Total Bayar" class="rounded border border-slate-300 px-2.5 py-2 font-mono" />
                    <button type="submit" :disabled="form.processing" class="rounded-lg bg-indigo-600 px-4 py-2 font-semibold text-white">Posting Pembayaran</button>
                </div>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <input v-model="form.allocations[0].document_id" type="number" required placeholder="ID Dokumen (Klik tombol Pilih di bawah)" class="rounded border border-slate-300 px-2.5 py-1.5 font-mono" />
                    <input v-model="form.allocations[0].amount" type="number" min="0.01" step="0.01" required placeholder="Nominal Alokasi" class="rounded border border-slate-300 px-2.5 py-1.5 font-mono" />
                </div>
            </form>

            <div class="grid grid-cols-1 gap-5 lg:grid-cols-2 text-xs">
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-sm font-semibold text-slate-900 mb-3">Hutang Supplier Terbuka (AP)</h2>
                    <div class="space-y-2">
                        <div v-for="ap in openPayables" :key="ap.id" class="flex items-center justify-between rounded-lg border border-slate-200 p-3">
                            <div>
                                <div class="font-mono font-semibold">{{ ap.invoice_number }}</div>
                                <div class="text-slate-600">{{ ap.supplier_name }} · Sisa: <strong class="font-mono">Rp {{ fmt(ap.outstanding) }}</strong></div>
                            </div>
                            <button v-if="canPost" type="button" class="rounded bg-slate-900 px-2.5 py-1 font-medium text-white" @click="selectDoc('AP', ap)">Pilih</button>
                        </div>
                        <div v-if="openPayables.length === 0" class="text-slate-400">Tidak ada hutang terbuka.</div>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-sm font-semibold text-slate-900 mb-3">Piutang Pelanggan Terbuka (AR)</h2>
                    <div class="space-y-2">
                        <div v-for="ar in openReceivables" :key="ar.id" class="flex items-center justify-between rounded-lg border border-slate-200 p-3">
                            <div>
                                <div class="font-mono font-semibold">{{ ar.invoice_number }}</div>
                                <div class="text-slate-600">{{ ar.customer_name }} · Sisa: <strong class="font-mono">Rp {{ fmt(ar.outstanding) }}</strong></div>
                            </div>
                            <button v-if="canPost" type="button" class="rounded bg-slate-900 px-2.5 py-1 font-medium text-white" @click="selectDoc('AR', ar)">Pilih</button>
                        </div>
                        <div v-if="openReceivables.length === 0" class="text-slate-400">Tidak ada piutang terbuka.</div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
