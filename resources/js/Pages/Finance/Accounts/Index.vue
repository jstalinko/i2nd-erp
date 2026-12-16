<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    accounts: { type: Array, required: true },
    financialAccounts: { type: Array, required: true },
    paymentMethods: { type: Array, required: true },
    branches: { type: Array, required: true },
    canPost: { type: Boolean, default: false },
});

const accForm = useForm({
    code: '',
    name: '',
    account_type: 'EXPENSE',
    normal_balance: 'DEBIT',
});

const faForm = useForm({
    name: '',
    account_kind: 'BANK',
    account_id: props.accounts[0]?.id ?? '',
    branch_id: '',
});

function submitAccount() {
    accForm.post('/finance/accounts', {
        onSuccess: () => {
            accForm.code = '';
            accForm.name = '';
        },
    });
}

function submitFinancialAccount() {
    faForm.post('/finance/financial-accounts', {
        onSuccess: () => {
            faForm.name = '';
        },
    });
}
</script>

<template>
    <Head title="Akun & Kas/Bank" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Chart of Accounts & Akun Kas/Bank</h1>
                <p class="mt-1 text-sm text-slate-600">Daftar akun akuntansi (CoA), rekening kas/bank, dan metode pembayaran aktif.</p>
            </div>

            <div v-if="canPost" class="grid grid-cols-1 gap-5 lg:grid-cols-2 text-xs">
                <form class="space-y-2.5 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="submitAccount">
                    <h2 class="text-sm font-semibold text-slate-900">Tambah Akun CoA</h2>
                    <div class="grid grid-cols-2 gap-2">
                        <input v-model="accForm.code" type="text" required placeholder="Kode (mis. 5202)" class="rounded border border-slate-300 px-2.5 py-1.5 font-mono" />
                        <input v-model="accForm.name" type="text" required placeholder="Nama Akun" class="rounded border border-slate-300 px-2.5 py-1.5" />
                        <select v-model="accForm.account_type" class="rounded border border-slate-300 px-2.5 py-1.5">
                            <option value="ASSET">ASSET</option>
                            <option value="LIABILITY">LIABILITY</option>
                            <option value="EQUITY">EQUITY</option>
                            <option value="REVENUE">REVENUE</option>
                            <option value="EXPENSE">EXPENSE</option>
                        </select>
                        <select v-model="accForm.normal_balance" class="rounded border border-slate-300 px-2.5 py-1.5">
                            <option value="DEBIT">DEBIT</option>
                            <option value="CREDIT">CREDIT</option>
                        </select>
                    </div>
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-1.5 font-semibold text-white">+ Akun CoA</button>
                </form>

                <form class="space-y-2.5 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="submitFinancialAccount">
                    <h2 class="text-sm font-semibold text-slate-900">Tambah Akun Kas / Bank / QRIS</h2>
                    <div class="grid grid-cols-2 gap-2">
                        <input v-model="faForm.name" type="text" required placeholder="Nama (mis. BCA Cabang 1)" class="rounded border border-slate-300 px-2.5 py-1.5" />
                        <select v-model="faForm.account_kind" class="rounded border border-slate-300 px-2.5 py-1.5">
                            <option value="CASH">CASH</option>
                            <option value="PETTY_CASH">PETTY_CASH</option>
                            <option value="BANK">BANK</option>
                            <option value="QRIS_CLEARING">QRIS_CLEARING</option>
                        </select>
                        <select v-model="faForm.account_id" class="rounded border border-slate-300 px-2.5 py-1.5">
                            <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.code }} — {{ a.name }}</option>
                        </select>
                        <select v-model="faForm.branch_id" class="rounded border border-slate-300 px-2.5 py-1.5">
                            <option value="">Semua Cabang (HQ)</option>
                            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                        </select>
                    </div>
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-1.5 font-semibold text-white">+ Akun Kas/Bank</button>
                </form>
            </div>

            <div class="grid grid-cols-1 gap-5 lg:grid-cols-2 text-xs">
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-sm font-semibold text-slate-900 mb-3">Chart of Accounts ({{ accounts.length }})</h2>
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="text-left text-slate-500"><tr><th class="py-2">Kode</th><th class="py-2">Nama</th><th class="py-2">Tipe</th><th class="py-2">Normal</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="a in accounts" :key="a.id">
                                <td class="py-1.5 font-mono font-semibold">{{ a.code }}</td>
                                <td class="py-1.5">{{ a.name }}</td>
                                <td class="py-1.5 font-mono">{{ a.account_type }}</td>
                                <td class="py-1.5 font-mono">{{ a.normal_balance }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-sm font-semibold text-slate-900 mb-3">Akun Kas / Bank / Clearing</h2>
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="text-left text-slate-500"><tr><th class="py-2">Nama</th><th class="py-2">Jenis</th><th class="py-2">CoA</th><th class="py-2">Cabang</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="fa in financialAccounts" :key="fa.id">
                                <td class="py-1.5 font-medium">{{ fa.name }}</td>
                                <td class="py-1.5 font-mono">{{ fa.account_kind }}</td>
                                <td class="py-1.5 font-mono">{{ fa.account_code }} — {{ fa.account_name }}</td>
                                <td class="py-1.5 font-mono">{{ fa.branch_code || 'HQ' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
