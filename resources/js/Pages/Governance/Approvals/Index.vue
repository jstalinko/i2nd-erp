<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    policies: { type: Array, required: true },
    requests: { type: Object, required: true },
    roles: { type: Array, required: true },
    users: { type: Array, required: true },
    branches: { type: Array, required: true },
    canManagePolicies: { type: Boolean, default: false },
});

const policyForm = useForm({
    code: '',
    name: '',
    document_type: 'PURCHASE_ORDER',
    branch_id: '',
    threshold_amount: '5000000.00',
    enforce_maker_checker: true,
    steps: [{ approver_role_id: props.roles[0]?.id ?? '', approver_user_id: '' }],
});

function addStep() {
    policyForm.steps.push({ approver_role_id: props.roles[0]?.id ?? '', approver_user_id: '' });
}

function submitPolicy() {
    policyForm.post('/governance/approvals/policies', {
        onSuccess: () => {
            policyForm.code = '';
            policyForm.name = '';
        },
    });
}

function approve(reqId) {
    router.post(`/governance/approvals/requests/${reqId}/approve`, { notes: 'Approved via workflow' });
}

function reject(reqId) {
    const reason = prompt('Alasan penolakan:');
    if (!reason) return;
    router.post(`/governance/approvals/requests/${reqId}/reject`, { reason });
}

function fmt(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}
</script>

<template>
    <Head title="Approval Workflow" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Approval Workflow & Policies</h1>
                <p class="mt-1 text-sm text-slate-600">Konfigurasi multi-level approval, batas nominal, dan pemisahan maker-checker.</p>
            </div>

            <!-- Policy Builder -->
            <form v-if="canManagePolicies" class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 text-xs" @submit.prevent="submitPolicy">
                <h2 class="text-sm font-semibold text-slate-900">Buat Policy Approval Baru</h2>
                <div v-if="Object.keys(policyForm.errors).length > 0" class="rounded bg-rose-50 p-2 text-rose-700">
                    <div v-for="(msg, k) in policyForm.errors" :key="k">{{ msg }}</div>
                </div>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-5">
                    <input v-model="policyForm.code" type="text" required placeholder="Kode (PO-HIGH)" class="rounded border border-slate-300 px-2.5 py-2 font-mono uppercase" />
                    <input v-model="policyForm.name" type="text" required placeholder="Nama Policy" class="rounded border border-slate-300 px-2.5 py-2" />
                    <select v-model="policyForm.document_type" class="rounded border border-slate-300 px-2.5 py-2">
                        <option value="PURCHASE_ORDER">PURCHASE_ORDER</option>
                        <option value="SALE_RETURN">SALE_RETURN</option>
                        <option value="STOCK_ADJUSTMENT">STOCK_ADJUSTMENT</option>
                        <option value="STOCK_TRANSFER">STOCK_TRANSFER</option>
                        <option value="USED_PHONE_PURCHASE">USED_PHONE_PURCHASE</option>
                        <option value="EXPENSE">EXPENSE</option>
                    </select>
                    <select v-model="policyForm.branch_id" class="rounded border border-slate-300 px-2.5 py-2">
                        <option value="">Semua Cabang</option>
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                    </select>
                    <input v-model="policyForm.threshold_amount" type="number" min="0" step="0.01" placeholder="Threshold (Rp)" class="rounded border border-slate-300 px-2.5 py-2 font-mono" />
                </div>

                <div class="space-y-1.5">
                    <div class="font-medium text-slate-700">Urutan Level Approver:</div>
                    <div v-for="(step, idx) in policyForm.steps" :key="idx" class="flex items-center gap-2">
                        <span class="font-mono font-semibold text-slate-500">Step #{{ idx + 1 }}</span>
                        <select v-model="step.approver_role_id" class="flex-1 rounded border border-slate-300 px-2.5 py-1.5">
                            <option value="">-- Pilih Role --</option>
                            <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }} ({{ r.code }})</option>
                        </select>
                        <select v-model="step.approver_user_id" class="flex-1 rounded border border-slate-300 px-2.5 py-1.5">
                            <option value="">-- Atau User Spesifik (Opsional) --</option>
                            <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-1">
                    <div class="flex items-center gap-4">
                        <button type="button" class="font-semibold text-indigo-600 hover:underline" @click="addStep">+ Tambah Level Step</button>
                        <label class="flex items-center gap-1.5"><input v-model="policyForm.enforce_maker_checker" type="checkbox" /> Maker-Checker Wajib</label>
                    </div>
                    <button type="submit" :disabled="policyForm.processing" class="rounded-lg bg-slate-900 px-4 py-2 font-semibold text-white">Simpan Policy</button>
                </div>
            </form>

            <!-- Active Policies -->
            <div class="rounded-xl border border-slate-200 bg-white p-5 text-xs">
                <h2 class="text-sm font-semibold text-slate-900 mb-3">Policy Aktif ({{ policies.length }})</h2>
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="text-left text-slate-500">
                        <tr><th class="py-2">Kode</th><th class="py-2">Nama</th><th class="py-2">Dokumen</th><th class="py-2">Cabang</th><th class="py-2 text-right">Threshold</th><th class="py-2 text-center">Steps</th><th class="py-2">Maker-Checker</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="p in policies" :key="p.id">
                            <td class="py-2 font-mono font-semibold">{{ p.code }}</td>
                            <td class="py-2">{{ p.name }}</td>
                            <td class="py-2 font-mono">{{ p.document_type }}</td>
                            <td class="py-2">{{ p.branch_code }}</td>
                            <td class="py-2 text-right font-mono">{{ p.threshold_amount ? `Rp ${fmt(p.threshold_amount)}` : 'Semua' }}</td>
                            <td class="py-2 text-center font-mono">{{ p.steps_count }}</td>
                            <td class="py-2">{{ p.enforce_maker_checker ? 'Aktif' : 'Nonaktif' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Approval Requests -->
            <div class="space-y-3">
                <h2 class="text-sm font-semibold text-slate-900">Antrian Permintaan Approval</h2>
                <div v-for="r in requests.data" :key="r.id" class="rounded-xl border border-slate-200 bg-white p-4 text-xs space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="font-mono font-bold text-slate-900">{{ r.document_type }} #{{ r.document_number || r.document_id }}</span>
                            <span class="ml-2 text-slate-500">Cabang {{ r.branch_code }} · Pemohon: {{ r.requester }}</span>
                            <span v-if="r.amount" class="ml-2 font-mono font-semibold">Rp {{ fmt(r.amount) }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-semibold">{{ r.status }}</span>
                            <template v-if="r.status === 'PENDING'">
                                <button type="button" class="rounded bg-emerald-600 px-2.5 py-1 font-semibold text-white" @click="approve(r.id)">Approve</button>
                                <button type="button" class="rounded bg-rose-600 px-2.5 py-1 font-semibold text-white" @click="reject(r.id)">Reject</button>
                            </template>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <span v-for="s in r.steps" :key="s.id" class="rounded border border-slate-200 bg-slate-50 px-2 py-1 font-mono text-[11px]">
                            Step {{ s.sequence }} ({{ s.approver_role || s.approver_user }}): <strong>{{ s.status }}</strong>
                        </span>
                    </div>
                </div>
                <div v-if="requests.data.length === 0" class="rounded-xl border border-slate-200 bg-white p-6 text-center text-xs text-slate-400">
                    Belum ada permintaan approval.
                </div>
            </div>
        </div>
    </AppLayout>
</template>
