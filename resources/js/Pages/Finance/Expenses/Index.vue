<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    expenses: { type: Object, required: true },
    branches: { type: Array, required: true },
    categories: { type: Array, required: true },
    financialAccounts: { type: Array, required: true },
    expenseAccounts: { type: Array, required: true },
    canCreate: { type: Boolean, default: false },
    canPost: { type: Boolean, default: false },
});

const form = useForm({
    branch_id: props.branches[0]?.id ?? '',
    category_id: props.categories[0]?.id ?? '',
    financial_account_id: props.financialAccounts[0]?.id ?? '',
    amount: '',
    expense_date: new Date().toISOString().slice(0, 10),
    description: '',
});

const catForm = useForm({
    code: '',
    name: '',
    account_id: props.expenseAccounts[0]?.id ?? '',
});

function submitExpense() {
    form.post('/finance/expenses', {
        onSuccess: () => {
            form.amount = '';
            form.description = '';
        },
    });
}

function submitCategory() {
    catForm.post('/finance/expenses/categories', {
        onSuccess: () => {
            catForm.code = '';
            catForm.name = '';
        },
    });
}

function approve(id) {
    router.post(`/finance/expenses/${id}/approve`);
}

function postExpense(id) {
    router.post(`/finance/expenses/${id}/post`);
}

function fmt(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}
</script>

<template>
    <Head title="Biaya Operasional" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Biaya Operasional (Expenses)</h1>
                <p class="mt-1 text-sm text-slate-600">Pengajuan biaya operasional cabang, persetujuan finance, dan posting otomatis ke jurnal & kas/bank.</p>
            </div>

            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                <form v-if="canCreate" class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 lg:col-span-8 text-xs" @submit.prevent="submitExpense">
                    <h2 class="text-sm font-semibold text-slate-900">Ajukan Biaya Operasional</h2>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <select v-model="form.branch_id" required class="rounded border border-slate-300 px-2.5 py-2">
                            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                        </select>
                        <select v-model="form.category_id" required class="rounded border border-slate-300 px-2.5 py-2">
                            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.code }} — {{ c.name }}</option>
                        </select>
                        <select v-model="form.financial_account_id" required class="rounded border border-slate-300 px-2.5 py-2">
                            <option v-for="fa in financialAccounts" :key="fa.id" :value="fa.id">{{ fa.name }}</option>
                        </select>
                        <input v-model="form.expense_date" type="date" required class="rounded border border-slate-300 px-2.5 py-2" />
                        <input v-model="form.amount" type="number" min="0.01" step="0.01" required placeholder="Nominal (Rp)" class="rounded border border-slate-300 px-2.5 py-2 font-mono" />
                        <input v-model="form.description" type="text" required placeholder="Keterangan biaya..." class="rounded border border-slate-300 px-2.5 py-2" />
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" :disabled="form.processing" class="rounded-lg bg-slate-900 px-4 py-2 font-semibold text-white">+ Ajukan Biaya</button>
                    </div>
                </form>

                <form v-if="canPost" class="space-y-2 rounded-xl border border-slate-200 bg-white p-5 lg:col-span-4 text-xs" @submit.prevent="submitCategory">
                    <h2 class="text-sm font-semibold text-slate-900">Tambah Kategori Biaya</h2>
                    <input v-model="catForm.code" type="text" required placeholder="Kode (mis. OPEX-LISTRIK)" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono uppercase" />
                    <input v-model="catForm.name" type="text" required placeholder="Nama Kategori" class="w-full rounded border border-slate-300 px-2.5 py-1.5" />
                    <select v-model="catForm.account_id" required class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                        <option v-for="a in expenseAccounts" :key="a.id" :value="a.id">{{ a.code }} — {{ a.name }}</option>
                    </select>
                    <button type="submit" class="w-full rounded bg-slate-900 py-1.5 font-semibold text-white">+ Kategori</button>
                </form>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-left uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">No. Biaya</th>
                            <th class="px-4 py-3">Tanggal / Cabang</th>
                            <th class="px-4 py-3">Kategori / Keterangan</th>
                            <th class="px-4 py-3 text-right">Nominal</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="e in expenses.data" :key="e.id">
                            <td class="px-4 py-3 font-mono font-semibold">{{ e.expense_number }}</td>
                            <td class="px-4 py-3">{{ e.expense_date }} · {{ e.branch_code }}</td>
                            <td class="px-4 py-3"><div class="font-medium">{{ e.category_name }}</div><div class="text-slate-500">{{ e.description }}</div></td>
                            <td class="px-4 py-3 text-right font-mono font-semibold">Rp {{ fmt(e.amount) }}</td>
                            <td class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-0.5 font-medium">{{ e.status }}</span></td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <button v-if="canPost && e.status === 'PENDING_APPROVAL'" type="button" class="font-semibold text-indigo-600 hover:underline" @click="approve(e.id)">Approve</button>
                                <button v-if="canPost && e.status === 'APPROVED'" type="button" class="font-semibold text-emerald-700 hover:underline" @click="postExpense(e.id)">Posting</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
