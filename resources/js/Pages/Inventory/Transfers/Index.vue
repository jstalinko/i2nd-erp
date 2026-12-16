<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    transfers: { type: Object, required: true },
    filters: { type: Object, required: true },
    canCreate: { type: Boolean, default: false },
});

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');

function applyFilters() {
    router.get(
        '/inventory/transfers',
        {
            search: search.value || undefined,
            status: status.value || undefined,
        },
        { preserveState: true, replace: true }
    );
}

function badgeClass(st) {
    switch (st) {
        case 'RECEIVED':
            return 'bg-emerald-100 text-emerald-800';
        case 'IN_TRANSIT':
        case 'PARTIALLY_RECEIVED':
            return 'bg-indigo-100 text-indigo-800';
        case 'APPROVED':
            return 'bg-sky-100 text-sky-800';
        case 'PENDING_APPROVAL':
            return 'bg-amber-100 text-amber-800';
        case 'REJECTED':
        case 'CANCELLED':
            return 'bg-rose-100 text-rose-800';
        default:
            return 'bg-slate-200 text-slate-700';
    }
}
</script>

<template>
    <Head title="Transfer Stok" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Transfer Stok</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Pemindahan barang antar gudang & lintas cabang dengan status transit, penerimaan parsial, dan pelacakan IMEI.
                    </p>
                </div>
                <Link
                    v-if="canCreate"
                    href="/inventory/transfers/create"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Buat Transfer Stok
                </Link>
            </div>

            <form
                class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="search"
                    type="text"
                    placeholder="Cari nomor transfer (TRF-...)..."
                    class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <select v-model="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Semua Status</option>
                    <option value="DRAFT">DRAFT</option>
                    <option value="PENDING_APPROVAL">PENDING_APPROVAL</option>
                    <option value="APPROVED">APPROVED</option>
                    <option value="IN_TRANSIT">IN_TRANSIT</option>
                    <option value="PARTIALLY_RECEIVED">PARTIALLY_RECEIVED</option>
                    <option value="RECEIVED">RECEIVED</option>
                    <option value="REJECTED">REJECTED</option>
                    <option value="CANCELLED">CANCELLED</option>
                </select>
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white">Filter</button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">No. Transfer</th>
                                <th class="px-4 py-3">Asal -> Tujuan</th>
                                <th class="px-4 py-3">Pemohon</th>
                                <th class="px-4 py-3 text-right">Item</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="t in transfers.data" :key="t.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <Link :href="`/inventory/transfers/${t.id}`" class="font-mono font-semibold text-slate-900 hover:underline">
                                        {{ t.transfer_number }}
                                    </Link>
                                    <div v-if="t.is_inter_branch" class="mt-0.5 text-[10px] font-semibold uppercase text-indigo-600">
                                        Lintas Cabang
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-700">
                                    <div><strong>Dari:</strong> {{ t.source }}</div>
                                    <div class="mt-0.5"><strong>Ke:</strong> {{ t.destination }}</div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ t.requester || '-' }}</td>
                                <td class="px-4 py-3 text-right font-mono text-xs text-slate-700">
                                    {{ t.items_count }}
                                    <span v-if="t.discrepancies_count > 0" class="ml-1 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] text-rose-800">
                                        {{ t.discrepancies_count }} selisih
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-medium', badgeClass(t.status)]">
                                        {{ t.status_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/inventory/transfers/${t.id}`" class="text-xs font-medium text-indigo-600 hover:underline">
                                        Detail
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="transfers.data.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">Belum ada dokumen transfer stok.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
