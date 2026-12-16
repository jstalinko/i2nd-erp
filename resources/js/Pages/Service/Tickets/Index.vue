<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    tickets: { type: Object, required: true },
    branches: { type: Array, required: true },
    filters: { type: Object, required: true },
    canCreate: { type: Boolean, default: false },
});

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');
const branchId = ref(props.filters.branch_id ?? '');

function applyFilters() {
    router.get(
        '/service/tickets',
        {
            search: search.value || undefined,
            status: status.value || undefined,
            branch_id: branchId.value || undefined,
        },
        { preserveState: true, replace: true }
    );
}

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function statusBadge(st) {
    switch (st) {
        case 'DELIVERED':
            return 'bg-emerald-100 text-emerald-800';
        case 'COMPLETED':
            return 'bg-teal-100 text-teal-800';
        case 'QUALITY_CONTROL':
        case 'IN_PROGRESS':
            return 'bg-indigo-100 text-indigo-800';
        case 'WAITING_APPROVAL':
        case 'WAITING_PART':
            return 'bg-amber-100 text-amber-800';
        case 'CANCELLED':
            return 'bg-rose-100 text-rose-800';
        default:
            return 'bg-slate-200 text-slate-700';
    }
}
</script>

<template>
    <Head title="Tiket Service" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Tiket Service & Perbaikan</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kelola penerimaan HP pelanggan, diagnosis, pemakaian sparepart, QC, pembayaran, dan garansi.
                    </p>
                </div>
                <Link
                    v-if="canCreate"
                    href="/service/tickets/create"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Terima HP Service
                </Link>
            </div>

            <form
                class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="search"
                    type="text"
                    placeholder="Cari tiket, pelanggan, model HP, atau IMEI..."
                    class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <select v-model="branchId" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Semua Cabang</option>
                    <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                </select>
                <select v-model="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Semua Status</option>
                    <option value="RECEIVED">RECEIVED</option>
                    <option value="CHECKING">CHECKING</option>
                    <option value="WAITING_APPROVAL">WAITING_APPROVAL</option>
                    <option value="WAITING_PART">WAITING_PART</option>
                    <option value="IN_PROGRESS">IN_PROGRESS</option>
                    <option value="QUALITY_CONTROL">QUALITY_CONTROL</option>
                    <option value="COMPLETED">COMPLETED</option>
                    <option value="DELIVERED">DELIVERED</option>
                    <option value="CANCELLED">CANCELLED</option>
                </select>
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white">Filter</button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">No. Tiket</th>
                                <th class="px-4 py-3">Pelanggan</th>
                                <th class="px-4 py-3">Perangkat</th>
                                <th class="px-4 py-3">Teknisi</th>
                                <th class="px-4 py-3 text-right">Biaya / Sisa</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="t in tickets.data" :key="t.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <Link :href="`/service/tickets/${t.id}`" class="font-mono font-semibold text-slate-900 hover:underline">
                                        {{ t.ticket_number }}
                                    </Link>
                                    <div class="font-mono text-[11px] text-slate-500">{{ t.branch_code }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ t.customer_name }}</div>
                                    <div class="text-xs text-slate-500">{{ t.customer_phone || '-' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-800">{{ t.device }}</div>
                                    <div v-if="t.imei" class="font-mono text-[11px] text-slate-500">IMEI: {{ t.imei }}</div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ t.technician_name || 'Belum ditugaskan' }}</td>
                                <td class="px-4 py-3 text-right font-mono text-xs">
                                    <div class="font-semibold text-slate-900">Rp {{ formatMoney(t.total_fee) }}</div>
                                    <div v-if="Number(t.remaining_balance) > 0" class="text-rose-600">
                                        Sisa: Rp {{ formatMoney(t.remaining_balance) }}
                                    </div>
                                    <div v-else class="text-emerald-700">Lunas</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-medium', statusBadge(t.status)]">
                                        {{ t.status_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/service/tickets/${t.id}`" class="text-xs font-medium text-indigo-600 hover:underline">
                                        Kelola
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="tickets.data.length === 0">
                                <td colspan="7" class="px-5 py-8 text-center text-slate-500">Belum ada tiket service.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
