<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    opname: { type: Object, required: true },
    canEdit: { type: Boolean, required: true },
    canApprove: { type: Boolean, required: true },
});

const countForm = useForm({
    counts: props.opname.items.map((item) => ({
        item_id: item.id,
        physical_qty: item.physical_qty,
        notes: item.notes,
    })),
});

function saveCounts() {
    countForm.put(`/inventory/opnames/${props.opname.id}/counts`);
}

function submitOpname() {
    router.post(`/inventory/opnames/${props.opname.id}/submit`);
}

function approveOpname() {
    router.post(`/inventory/opnames/${props.opname.id}/approve`);
}
</script>

<template>
    <Head :title="`Opname ${opname.opname_number}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-slate-900 px-2.5 py-0.5 font-mono text-xs font-semibold text-white">{{ opname.opname_number }}</span>
                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-800">{{ opname.status_label }}</span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">
                        Stock Opname — {{ opname.warehouse.branch_code }} / {{ opname.warehouse.code }}
                    </h1>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link href="/inventory/opnames" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        ← Daftar Opname
                    </Link>
                    <button
                        v-if="opname.status === 'IN_PROGRESS' && canEdit"
                        type="button"
                        class="rounded-lg bg-indigo-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-indigo-800"
                        @click="submitOpname"
                    >
                        Submit untuk Approval
                    </button>
                    <button
                        v-if="opname.status === 'SUBMITTED' && canApprove"
                        type="button"
                        class="rounded-lg bg-emerald-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-emerald-800"
                        @click="approveOpname"
                    >
                        Approve & Buat Adjustment
                    </button>
                </div>
            </div>

            <div v-if="opname.adjustment" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                Adjustment terbentuk:
                <Link :href="`/inventory/adjustments/${opname.adjustment.id}`" class="font-mono font-semibold underline">
                    {{ opname.adjustment.adjustment_number }} ({{ opname.adjustment.status }})
                </Link>
            </div>

            <form class="overflow-hidden rounded-xl border border-slate-200 bg-white" @submit.prevent="saveCounts">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Varian</th>
                                <th class="px-4 py-3 text-right">Qty Sistem</th>
                                <th class="px-4 py-3">Qty Fisik</th>
                                <th class="px-4 py-3 text-right">Selisih</th>
                                <th class="px-4 py-3">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(item, idx) in opname.items" :key="item.id">
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                    <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }} — {{ item.variant_name }}</div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ item.system_qty }}</td>
                                <td class="px-4 py-3">
                                    <input
                                        v-model="countForm.counts[idx].physical_qty"
                                        type="text"
                                        :disabled="opname.status !== 'IN_PROGRESS' || !canEdit"
                                        class="w-28 rounded border border-slate-300 px-2 py-1 font-mono text-sm disabled:bg-slate-100"
                                    />
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-semibold" :class="Number(item.difference_qty || 0) !== 0 ? 'text-rose-700' : 'text-emerald-700'">
                                    {{ item.difference_qty ?? '-' }}
                                </td>
                                <td class="px-4 py-3">
                                    <input
                                        v-model="countForm.counts[idx].notes"
                                        type="text"
                                        :disabled="opname.status !== 'IN_PROGRESS' || !canEdit"
                                        class="w-full rounded border border-slate-300 px-2 py-1 text-xs disabled:bg-slate-100"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="opname.status === 'IN_PROGRESS' && canEdit" class="flex justify-end border-t border-slate-200 p-4">
                    <button type="submit" :disabled="countForm.processing" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        Simpan Perhitungan Fisik
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
