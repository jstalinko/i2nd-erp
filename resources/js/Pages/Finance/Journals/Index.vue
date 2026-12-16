<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    journals: { type: Object, required: true },
    accounts: { type: Array, required: true },
    branches: { type: Array, required: true },
    periods: { type: Array, required: true },
    canPost: { type: Boolean, default: false },
});

const journalForm = useForm({
    branch_id: props.branches[0]?.id ?? '',
    transaction_date: new Date().toISOString().slice(0, 10),
    description: '',
    lines: [
        { account_id: props.accounts[0]?.id ?? '', debit: '', credit: '', description: '' },
        { account_id: props.accounts[1]?.id ?? '', debit: '', credit: '', description: '' },
    ],
});

const periodForm = useForm({
    name: '',
    start_date: new Date().toISOString().slice(0, 8) + '01',
    end_date: new Date().toISOString().slice(0, 10),
});

function addLine() {
    journalForm.lines.push({ account_id: props.accounts[0]?.id ?? '', debit: '', credit: '', description: '' });
}

function submitJournal() {
    journalForm.post('/finance/journals', {
        onSuccess: () => {
            journalForm.description = '';
            journalForm.lines = [
                { account_id: props.accounts[0]?.id ?? '', debit: '', credit: '', description: '' },
                { account_id: props.accounts[1]?.id ?? '', debit: '', credit: '', description: '' },
            ];
        },
    });
}

function reverseJournal(id) {
    const reason = prompt('Alasan reversal jurnal:');
    if (!reason) return;
    router.post(`/finance/journals/${id}/reverse`, { reason });
}

function submitPeriod() {
    periodForm.post('/finance/periods', { onSuccess: () => (periodForm.name = '') });
}

function togglePeriod(p) {
    const action = p.status === 'CLOSED' ? 'reopen' : 'close';
    router.post(`/finance/periods/${p.id}/${action}`);
}

function fmt(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}
</script>

<template>
    <Head title="Jurnal & Periode Akuntansi" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Jurnal Umum & Penutupan Periode</h1>
                <p class="mt-1 text-sm text-slate-600">Jurnal double-entry immutable, reversal lawan, serta penguncian periode tutup buku.</p>
            </div>

            <div v-if="canPost" class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                <!-- Manual Balanced Journal -->
                <form class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 lg:col-span-8" @submit.prevent="submitJournal">
                    <h2 class="text-sm font-semibold text-slate-900">Posting Jurnal Manual (Wajib Seimbang)</h2>
                    <div v-if="Object.keys(journalForm.errors).length > 0" class="rounded bg-rose-50 p-2.5 text-xs text-rose-700">
                        <div v-for="(msg, k) in journalForm.errors" :key="k">{{ msg }}</div>
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3 text-xs">
                        <select v-model="journalForm.branch_id" class="rounded-lg border border-slate-300 px-2.5 py-2">
                            <option value="">HQ (Perusahaan)</option>
                            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                        </select>
                        <input v-model="journalForm.transaction_date" type="date" required class="rounded-lg border border-slate-300 px-2.5 py-2" />
                        <input v-model="journalForm.description" type="text" required placeholder="Keterangan jurnal..." class="rounded-lg border border-slate-300 px-2.5 py-2" />
                    </div>

                    <div class="space-y-2 text-xs">
                        <div v-for="(line, idx) in journalForm.lines" :key="idx" class="grid grid-cols-12 gap-2">
                            <select v-model="line.account_id" class="col-span-6 rounded border border-slate-300 px-2 py-1.5">
                                <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.code }} — {{ a.name }}</option>
                            </select>
                            <input v-model="line.debit" type="number" min="0" step="0.01" placeholder="Debit" class="col-span-3 rounded border border-slate-300 px-2 py-1.5 font-mono" />
                            <input v-model="line.credit" type="number" min="0" step="0.01" placeholder="Kredit" class="col-span-3 rounded border border-slate-300 px-2 py-1.5 font-mono" />
                        </div>
                    </div>
                    <div class="flex justify-between">
                        <button type="button" class="text-xs font-medium text-indigo-600 hover:underline" @click="addLine">+ Tambah Baris</button>
                        <button type="submit" :disabled="journalForm.processing" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white">
                            Posting Jurnal
                        </button>
                    </div>
                </form>

                <!-- Accounting Periods -->
                <div class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 lg:col-span-4 text-xs">
                    <h2 class="text-sm font-semibold text-slate-900">Periode Akuntansi (Closing)</h2>
                    <form class="space-y-2" @submit.prevent="submitPeriod">
                        <input v-model="periodForm.name" type="text" required placeholder="Nama periode (mis. 2026-12)" class="w-full rounded border border-slate-300 px-2.5 py-1.5" />
                        <div class="grid grid-cols-2 gap-2">
                            <input v-model="periodForm.start_date" type="date" required class="rounded border border-slate-300 px-2 py-1.5" />
                            <input v-model="periodForm.end_date" type="date" required class="rounded border border-slate-300 px-2 py-1.5" />
                        </div>
                        <button type="submit" class="w-full rounded bg-slate-900 py-1.5 font-semibold text-white">+ Periode</button>
                    </form>
                    <div class="space-y-1.5 pt-2 border-t border-slate-100">
                        <div v-for="p in periods" :key="p.id" class="flex items-center justify-between rounded bg-slate-50 px-2.5 py-2">
                            <div>
                                <div class="font-semibold">{{ p.name }}</div>
                                <div class="text-[10px] text-slate-500">{{ p.start_date }} s/d {{ p.end_date }}</div>
                            </div>
                            <button
                                type="button"
                                :class="['rounded px-2 py-1 text-[10px] font-semibold', p.status === 'CLOSED' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800']"
                                @click="togglePeriod(p)"
                            >
                                {{ p.status === 'CLOSED' ? 'CLOSED (Buka)' : 'OPEN (Tutup)' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Journal Feed -->
            <div class="space-y-3">
                <div v-for="j in journals.data" :key="j.id" class="rounded-xl border border-slate-200 bg-white p-4 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                        <div>
                            <span class="font-mono font-bold text-slate-900">{{ j.transaction_number }}</span>
                            <span class="ml-2 text-slate-500">{{ j.transaction_date }} · {{ j.branch_code }}</span>
                            <div class="mt-0.5 text-slate-800">{{ j.description }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded bg-emerald-100 px-2 py-0.5 font-mono text-[10px] font-semibold text-emerald-800">{{ j.status }}</span>
                            <button
                                v-if="canPost && !j.reversed_transaction_id"
                                type="button"
                                class="rounded border border-rose-300 px-2 py-1 text-[11px] font-medium text-rose-700 hover:bg-rose-50"
                                @click="reverseJournal(j.id)"
                            >
                                Reverse
                            </button>
                        </div>
                    </div>
                    <table class="mt-2 min-w-full divide-y divide-slate-100">
                        <tr v-for="l in j.lines" :key="l.id">
                            <td class="py-1"><span class="font-mono font-semibold">{{ l.account_code }}</span> {{ l.account_name }}</td>
                            <td class="py-1 text-right font-mono">{{ Number(l.debit) > 0 ? `Rp ${fmt(l.debit)}` : '-' }}</td>
                            <td class="py-1 text-right font-mono">{{ Number(l.credit) > 0 ? `Rp ${fmt(l.credit)}` : '-' }}</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
