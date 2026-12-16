<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    logs: { type: Object, required: true },
    users: { type: Array, required: true },
    branches: { type: Array, required: true },
    filters: { type: Object, required: true },
});

const module = ref(props.filters.module ?? '');
const action = ref(props.filters.action ?? '');
const userId = ref(props.filters.user_id ?? '');
const branchId = ref(props.filters.branch_id ?? '');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');

function applyFilter() {
    router.get(
        '/governance/audit-logs',
        {
            module: module.value || undefined,
            action: action.value || undefined,
            user_id: userId.value || undefined,
            branch_id: branchId.value || undefined,
            date_from: dateFrom.value || undefined,
            date_to: dateTo.value || undefined,
        },
        { preserveState: true, replace: true }
    );
}
</script>

<template>
    <Head title="Audit Trail" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Audit Trail (Append-Only)</h1>
                <p class="mt-1 text-sm text-slate-600">Catatan aktivitas sensitif sistem yang tidak dapat diubah maupun dihapus.</p>
            </div>

            <form class="grid grid-cols-1 gap-2 rounded-xl border border-slate-200 bg-white p-4 text-xs sm:grid-cols-6" @submit.prevent="applyFilter">
                <select v-model="module" class="rounded border border-slate-300 px-2.5 py-2">
                    <option value="">Semua Modul</option>
                    <option value="auth">Auth</option>
                    <option value="sales">Sales</option>
                    <option value="finance">Finance</option>
                    <option value="approval">Approval</option>
                    <option value="reports">Reports</option>
                </select>
                <input v-model="action" type="text" placeholder="Cari aksi..." class="rounded border border-slate-300 px-2.5 py-2" />
                <select v-model="userId" class="rounded border border-slate-300 px-2.5 py-2">
                    <option value="">Semua User</option>
                    <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                </select>
                <select v-model="branchId" class="rounded border border-slate-300 px-2.5 py-2">
                    <option value="">Semua Cabang</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                </select>
                <input v-model="dateFrom" type="date" class="rounded border border-slate-300 px-2.5 py-2" />
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 font-semibold text-white">Filter</button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-left uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Waktu (UTC)</th>
                                <th class="px-4 py-3">Modul / Aksi</th>
                                <th class="px-4 py-3">User / Cabang</th>
                                <th class="px-4 py-3">Subjek</th>
                                <th class="px-4 py-3">Payload</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="l in logs.data" :key="l.id">
                                <td class="px-4 py-2.5 font-mono text-[11px] text-slate-600">{{ l.created_at }}</td>
                                <td class="px-4 py-2.5">
                                    <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] uppercase">{{ l.module }}</span>
                                    <span class="ml-1.5 font-mono font-semibold text-slate-900">{{ l.action }}</span>
                                </td>
                                <td class="px-4 py-2.5">{{ l.user_name }} <span class="font-mono text-slate-500">({{ l.branch_code }})</span></td>
                                <td class="px-4 py-2.5 font-mono">{{ l.subject_type }} #{{ l.subject_id }}</td>
                                <td class="px-4 py-2.5 font-mono text-[10px] text-slate-600 max-w-md truncate">
                                    {{ l.new_values ? JSON.stringify(l.new_values) : '-' }}
                                </td>
                            </tr>
                            <tr v-if="logs.data.length === 0">
                                <td colspan="5" class="px-5 py-8 text-center text-slate-400">Belum ada catatan audit.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
