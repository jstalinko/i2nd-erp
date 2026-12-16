<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    reports: { type: Object, required: true },
    branches: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const branchId = ref(props.filters.branch_id ?? '');
const activeTab = ref('profit_loss');

const tabs = [
    { key: 'profit_loss', label: 'Laba Rugi (P&L)' },
    { key: 'balance_sheet', label: 'Neraca' },
    { key: 'trial_balance', label: 'Trial Balance' },
    { key: 'general_ledger', label: 'General Ledger' },
    { key: 'cash_flow', label: 'Arus Kas' },
    { key: 'cash_bank_by_branch', label: 'Kas/Bank Cabang' },
    { key: 'ap_aging', label: 'AP Aging' },
    { key: 'ar_aging', label: 'AR Aging' },
    { key: 'gross_profit', label: 'Gross Profit' },
];

function applyFilter() {
    router.get(
        '/finance/reports',
        {
            date_from: dateFrom.value,
            date_to: dateTo.value,
            branch_id: branchId.value || undefined,
        },
        { preserveState: true, replace: true }
    );
}

function fmt(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}
</script>

<template>
    <Head title="Laporan Keuangan" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Laporan Keuangan & Akuntansi</h1>
                <p class="mt-1 text-sm text-slate-600">
                    9 laporan double-entry real-time dengan filter periode dan cabang.
                </p>
            </div>

            <!-- Filter Bar -->
            <form class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4" @submit.prevent="applyFilter">
                <div>
                    <label class="block text-xs font-medium text-slate-600">Dari Tanggal</label>
                    <input v-model="dateFrom" type="date" required class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Sampai Tanggal</label>
                    <input v-model="dateTo" type="date" required class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Cabang</label>
                    <select v-model="branchId" class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua Cabang (Sesuai Akses)</option>
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                    </select>
                </div>
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                    Terapkan Filter
                </button>
            </form>

            <!-- Tabs -->
            <div class="flex flex-wrap gap-1.5 border-b border-slate-200 pb-2">
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    type="button"
                    :class="[
                        'rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors',
                        activeTab === tab.key ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50',
                    ]"
                    @click="activeTab = tab.key"
                >
                    {{ tab.label }}
                </button>
            </div>

            <!-- 1. Profit & Loss -->
            <div v-if="activeTab === 'profit_loss'" class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="rounded-lg bg-emerald-50 p-3">
                        <div class="text-xs text-emerald-700">Total Pendapatan</div>
                        <div class="mt-1 font-mono text-lg font-bold text-emerald-900">Rp {{ fmt(reports.profit_loss.total_revenue) }}</div>
                    </div>
                    <div class="rounded-lg bg-rose-50 p-3">
                        <div class="text-xs text-rose-700">Total Beban & HPP</div>
                        <div class="mt-1 font-mono text-lg font-bold text-rose-900">Rp {{ fmt(reports.profit_loss.total_expense) }}</div>
                    </div>
                    <div class="rounded-lg bg-indigo-50 p-3">
                        <div class="text-xs text-indigo-700">Laba Bersih (Net Profit)</div>
                        <div class="mt-1 font-mono text-lg font-bold text-indigo-900">Rp {{ fmt(reports.profit_loss.net_profit) }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2 text-xs">
                    <div>
                        <h3 class="font-semibold text-slate-900 mb-2">Pendapatan (Revenue)</h3>
                        <table class="min-w-full divide-y divide-slate-200">
                            <tr v-for="r in reports.profit_loss.revenues" :key="r.account_code">
                                <td class="py-2"><span class="font-mono font-semibold">{{ r.account_code }}</span> {{ r.account_name }}</td>
                                <td class="py-2 text-right font-mono">Rp {{ fmt(r.amount) }}</td>
                            </tr>
                        </table>
                    </div>
                    <div>
                        <h3 class="font-semibold text-slate-900 mb-2">Beban & HPP (Expense)</h3>
                        <table class="min-w-full divide-y divide-slate-200">
                            <tr v-for="e in reports.profit_loss.expenses" :key="e.account_code">
                                <td class="py-2"><span class="font-mono font-semibold">{{ e.account_code }}</span> {{ e.account_name }}</td>
                                <td class="py-2 text-right font-mono">Rp {{ fmt(e.amount) }}</td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 2. Balance Sheet -->
            <div v-else-if="activeTab === 'balance_sheet'" class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">Neraca per {{ reports.balance_sheet.as_of }}</h2>
                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-semibold', reports.balance_sheet.is_balanced ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800']">
                        {{ reports.balance_sheet.is_balanced ? 'BALANCED' : 'UNBALANCED' }}
                    </span>
                </div>
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2 text-xs">
                    <div>
                        <h3 class="font-semibold text-slate-900 mb-2">Aset (Total: Rp {{ fmt(reports.balance_sheet.total_assets) }})</h3>
                        <table class="min-w-full divide-y divide-slate-200">
                            <tr v-for="a in reports.balance_sheet.assets" :key="a.account_code">
                                <td class="py-2"><span class="font-mono font-semibold">{{ a.account_code }}</span> {{ a.account_name }}</td>
                                <td class="py-2 text-right font-mono">Rp {{ fmt(a.balance) }}</td>
                            </tr>
                        </table>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <h3 class="font-semibold text-slate-900 mb-2">Kewajiban (Total: Rp {{ fmt(reports.balance_sheet.total_liabilities) }})</h3>
                            <table class="min-w-full divide-y divide-slate-200">
                                <tr v-for="l in reports.balance_sheet.liabilities" :key="l.account_code">
                                    <td class="py-2"><span class="font-mono font-semibold">{{ l.account_code }}</span> {{ l.account_name }}</td>
                                    <td class="py-2 text-right font-mono">Rp {{ fmt(l.balance) }}</td>
                                </tr>
                            </table>
                        </div>
                        <div>
                            <h3 class="font-semibold text-slate-900 mb-2">Ekuitas (Total: Rp {{ fmt(reports.balance_sheet.total_equity) }})</h3>
                            <table class="min-w-full divide-y divide-slate-200">
                                <tr v-for="eq in reports.balance_sheet.equities" :key="eq.account_code">
                                    <td class="py-2"><span class="font-mono font-semibold">{{ eq.account_code }}</span> {{ eq.account_name }}</td>
                                    <td class="py-2 text-right font-mono">Rp {{ fmt(eq.balance) }}</td>
                                </tr>
                                <tr>
                                    <td class="py-2 font-medium text-indigo-800">Laba Tahun Berjalan</td>
                                    <td class="py-2 text-right font-mono font-semibold">Rp {{ fmt(reports.balance_sheet.current_earnings) }}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Trial Balance -->
            <div v-else-if="activeTab === 'trial_balance'" class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-slate-900">Neraca Saldo (Trial Balance)</h2>
                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-semibold', reports.trial_balance.is_balanced ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800']">
                        Debit Rp {{ fmt(reports.trial_balance.total_debit) }} = Kredit Rp {{ fmt(reports.trial_balance.total_credit) }}
                    </span>
                </div>
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-left uppercase text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Akun</th>
                            <th class="px-3 py-2 text-right">Debit</th>
                            <th class="px-3 py-2 text-right">Kredit</th>
                            <th class="px-3 py-2 text-right">Saldo Akhir Debit</th>
                            <th class="px-3 py-2 text-right">Saldo Akhir Kredit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="r in reports.trial_balance.rows" :key="r.account_code">
                            <td class="px-3 py-2"><span class="font-mono font-semibold">{{ r.account_code }}</span> {{ r.account_name }}</td>
                            <td class="px-3 py-2 text-right font-mono">Rp {{ fmt(r.debit) }}</td>
                            <td class="px-3 py-2 text-right font-mono">Rp {{ fmt(r.credit) }}</td>
                            <td class="px-3 py-2 text-right font-mono">Rp {{ fmt(r.ending_debit) }}</td>
                            <td class="px-3 py-2 text-right font-mono">Rp {{ fmt(r.ending_credit) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- 4. General Ledger -->
            <div v-else-if="activeTab === 'general_ledger'" class="space-y-4">
                <div v-for="acc in reports.general_ledger.accounts" :key="acc.account_id" class="rounded-xl border border-slate-200 bg-white p-4 text-xs">
                    <div class="mb-2 flex justify-between font-semibold text-slate-900">
                        <span>{{ acc.account_code }} — {{ acc.account_name }} ({{ acc.account_type }})</span>
                        <span class="font-mono">Saldo Akhir: Rp {{ fmt(acc.ending_balance) }}</span>
                    </div>
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="text-left text-slate-500">
                            <tr><th class="py-1.5">Tanggal</th><th class="py-1.5">No. Jurnal</th><th class="py-1.5">Keterangan</th><th class="py-1.5 text-right">Debit</th><th class="py-1.5 text-right">Kredit</th><th class="py-1.5 text-right">Saldo</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(e, idx) in acc.entries" :key="idx">
                                <td class="py-1.5">{{ e.transaction_date }}</td>
                                <td class="py-1.5 font-mono">{{ e.transaction_number }}</td>
                                <td class="py-1.5">{{ e.description }}</td>
                                <td class="py-1.5 text-right font-mono">{{ Number(e.debit) > 0 ? fmt(e.debit) : '-' }}</td>
                                <td class="py-1.5 text-right font-mono">{{ Number(e.credit) > 0 ? fmt(e.credit) : '-' }}</td>
                                <td class="py-1.5 text-right font-mono font-semibold">{{ fmt(e.running_balance) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 5. Cash Flow -->
            <div v-else-if="activeTab === 'cash_flow'" class="rounded-xl border border-slate-200 bg-white p-5 text-xs space-y-3">
                <div class="flex flex-wrap gap-4 font-mono">
                    <span class="text-emerald-700 font-semibold">Masuk: Rp {{ fmt(reports.cash_flow.total_inflow) }}</span>
                    <span class="text-rose-700 font-semibold">Keluar: Rp {{ fmt(reports.cash_flow.total_outflow) }}</span>
                    <span class="text-slate-900 font-bold">Net: Rp {{ fmt(reports.cash_flow.net_cash_flow) }}</span>
                </div>
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50 text-left text-slate-500">
                        <tr><th class="px-3 py-2">Sumber</th><th class="px-3 py-2 text-right">Arus Masuk</th><th class="px-3 py-2 text-right">Arus Keluar</th><th class="px-3 py-2 text-right">Net</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="r in reports.cash_flow.rows" :key="r.source">
                            <td class="px-3 py-2 font-medium">{{ r.source }}</td>
                            <td class="px-3 py-2 text-right font-mono text-emerald-700">Rp {{ fmt(r.inflow) }}</td>
                            <td class="px-3 py-2 text-right font-mono text-rose-700">Rp {{ fmt(r.outflow) }}</td>
                            <td class="px-3 py-2 text-right font-mono font-semibold">Rp {{ fmt(r.net) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- 6. Cash/Bank by Branch -->
            <div v-else-if="activeTab === 'cash_bank_by_branch'" class="rounded-xl border border-slate-200 bg-white p-5 text-xs">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50 text-left text-slate-500">
                        <tr><th class="px-3 py-2">Cabang</th><th class="px-3 py-2">Akun Kas/Bank</th><th class="px-3 py-2 text-right">Masuk</th><th class="px-3 py-2 text-right">Keluar</th><th class="px-3 py-2 text-right">Net</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="(r, i) in reports.cash_bank_by_branch.rows" :key="i">
                            <td class="px-3 py-2 font-mono">{{ r.branch_code }} — {{ r.branch_name }}</td>
                            <td class="px-3 py-2">{{ r.account_name }} ({{ r.account_kind }})</td>
                            <td class="px-3 py-2 text-right font-mono">Rp {{ fmt(r.inflow) }}</td>
                            <td class="px-3 py-2 text-right font-mono">Rp {{ fmt(r.outflow) }}</td>
                            <td class="px-3 py-2 text-right font-mono font-semibold">Rp {{ fmt(r.net) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- 7 & 8. AP / AR Aging -->
            <div v-else-if="activeTab === 'ap_aging' || activeTab === 'ar_aging'" class="rounded-xl border border-slate-200 bg-white p-5 text-xs space-y-3">
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-6 font-mono">
                    <div class="rounded bg-slate-50 p-2"><div class="text-[10px] text-slate-500">Current</div><div class="font-bold">Rp {{ fmt(reports[activeTab].summary.current) }}</div></div>
                    <div class="rounded bg-slate-50 p-2"><div class="text-[10px] text-slate-500">1-30 hr</div><div class="font-bold">Rp {{ fmt(reports[activeTab].summary.days_1_30) }}</div></div>
                    <div class="rounded bg-slate-50 p-2"><div class="text-[10px] text-slate-500">31-60 hr</div><div class="font-bold">Rp {{ fmt(reports[activeTab].summary.days_31_60) }}</div></div>
                    <div class="rounded bg-slate-50 p-2"><div class="text-[10px] text-slate-500">61-90 hr</div><div class="font-bold">Rp {{ fmt(reports[activeTab].summary.days_61_90) }}</div></div>
                    <div class="rounded bg-rose-50 p-2"><div class="text-[10px] text-rose-600">>90 hr</div><div class="font-bold text-rose-800">Rp {{ fmt(reports[activeTab].summary.days_90_plus) }}</div></div>
                    <div class="rounded bg-indigo-50 p-2"><div class="text-[10px] text-indigo-600">Total</div><div class="font-bold text-indigo-900">Rp {{ fmt(reports[activeTab].summary.total_outstanding) }}</div></div>
                </div>
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50 text-left text-slate-500">
                        <tr><th class="px-3 py-2">Dokumen</th><th class="px-3 py-2">Pihak</th><th class="px-3 py-2">Jatuh Tempo</th><th class="px-3 py-2 text-right">Sisa</th><th class="px-3 py-2">Bucket</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="r in reports[activeTab].rows" :key="r.id">
                            <td class="px-3 py-2 font-mono font-semibold">{{ r.number }}</td>
                            <td class="px-3 py-2">{{ r.party }}</td>
                            <td class="px-3 py-2">{{ r.due_date || '-' }} ({{ r.days_past_due }} hr)</td>
                            <td class="px-3 py-2 text-right font-mono font-semibold">Rp {{ fmt(r.outstanding) }}</td>
                            <td class="px-3 py-2 font-mono">{{ r.bucket }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- 9. Gross Profit -->
            <div v-else-if="activeTab === 'gross_profit'" class="grid grid-cols-1 gap-5 lg:grid-cols-2 text-xs">
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <h3 class="font-semibold text-slate-900 mb-3">Gross Profit per Cabang</h3>
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="text-left text-slate-500">
                            <tr><th class="py-2">Cabang</th><th class="py-2 text-right">Omzet</th><th class="py-2 text-right">HPP</th><th class="py-2 text-right">Laba Kotor</th><th class="py-2 text-right">Margin</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="b in reports.gross_profit.by_branch" :key="b.branch_code">
                                <td class="py-2 font-medium">{{ b.branch_code }} — {{ b.branch_name }}</td>
                                <td class="py-2 text-right font-mono">Rp {{ fmt(b.revenue) }}</td>
                                <td class="py-2 text-right font-mono">Rp {{ fmt(b.cogs) }}</td>
                                <td class="py-2 text-right font-mono font-semibold text-emerald-700">Rp {{ fmt(b.gross_profit) }}</td>
                                <td class="py-2 text-right font-mono">{{ b.margin_percent }}%</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5">
                    <h3 class="font-semibold text-slate-900 mb-3">Gross Profit per Produk</h3>
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="text-left text-slate-500">
                            <tr><th class="py-2">Produk</th><th class="py-2 text-right">Omzet</th><th class="py-2 text-right">HPP</th><th class="py-2 text-right">Laba Kotor</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="p in reports.gross_profit.by_product" :key="p.sku">
                                <td class="py-2"><div class="font-medium">{{ p.product_name }}</div><div class="font-mono text-[10px] text-slate-500">{{ p.sku }}</div></td>
                                <td class="py-2 text-right font-mono">Rp {{ fmt(p.revenue) }}</td>
                                <td class="py-2 text-right font-mono">Rp {{ fmt(p.cogs) }}</td>
                                <td class="py-2 text-right font-mono font-semibold text-emerald-700">Rp {{ fmt(p.gross_profit) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
