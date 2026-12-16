<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    adjustment: { type: Object, required: true },
    canSubmit: { type: Boolean, required: true },
    canApprove: { type: Boolean, required: true },
    canPost: { type: Boolean, required: true },
});

const rejectForm = useForm({ rejected_reason: '' });

function submitForApproval() {
    router.post(`/inventory/adjustments/${props.adjustment.id}/submit`);
}

function approve() {
    router.post(`/inventory/adjustments/${props.adjustment.id}/approve`);
}

function reject() {
    rejectForm.post(`/inventory/adjustments/${props.adjustment.id}/reject`);
}

function postAdjustment() {
    router.post(`/inventory/adjustments/${props.adjustment.id}/post`);
}
</script>

<template>
    <Head :title="`Adjustment ${adjustment.adjustment_number}`" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-slate-900 px-2.5 py-0.5 font-mono text-xs font-semibold text-white">{{ adjustment.adjustment_number }}</span>
                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-800">{{ adjustment.status_label }}</span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">Stock Adjustment</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ adjustment.warehouse.branch_code }} / {{ adjustment.warehouse.code }} — {{ adjustment.reason }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <Link href="/inventory/adjustments" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        ← Daftar Adjustment
                    </Link>
                    <button
                        v-if="adjustment.status === 'DRAFT' && canSubmit"
                        type="button"
                        class="rounded-lg bg-indigo-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-indigo-800"
                        @click="submitForApproval"
                    >
                        Submit Approval
                    </button>
                    <button
                        v-if="adjustment.status === 'PENDING_APPROVAL' && canApprove"
                        type="button"
                        class="rounded-lg bg-emerald-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-emerald-800"
                        @click="approve"
                    >
                        Approve
                    </button>
                    <button
                        v-if="adjustment.status === 'APPROVED' && canPost"
                        type="button"
                        class="rounded-lg bg-slate-900 px-3.5 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        @click="postAdjustment"
                    >
                        Posting ke Ledger
                    </button>
                </div>
            </div>

            <div v-if="adjustment.movement" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                Posted pada {{ adjustment.posted_at }} melalui mutasi
                <Link :href="`/inventory/movements/${adjustment.movement.id}`" class="font-mono font-semibold underline">
                    {{ adjustment.movement.movement_number }}
                </Link>.
            </div>

            <div v-if="adjustment.rejected_reason" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                Ditolak: {{ adjustment.rejected_reason }}
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Varian</th>
                            <th class="px-4 py-3">Arah</th>
                            <th class="px-4 py-3 text-right">Quantity</th>
                            <th class="px-4 py-3 text-right">Unit Cost</th>
                            <th class="px-4 py-3">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in adjustment.items" :key="item.id">
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }} — {{ item.variant_name }}</div>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-semibold" :class="item.direction === 'IN' ? 'text-emerald-700' : 'text-rose-700'">
                                {{ item.direction }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono">{{ item.quantity }} {{ item.unit_abbreviation }}</td>
                            <td class="px-4 py-3 text-right font-mono">{{ item.unit_cost ?? '-' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ item.notes || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form
                v-if="adjustment.status === 'PENDING_APPROVAL' && canApprove"
                class="flex flex-wrap gap-2 rounded-xl border border-rose-200 bg-white p-4"
                @submit.prevent="reject"
            >
                <input
                    v-model="rejectForm.rejected_reason"
                    type="text"
                    required
                    placeholder="Alasan penolakan (wajib jika menolak)..."
                    class="min-w-[240px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <button type="submit" :disabled="rejectForm.processing" class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-medium text-white hover:bg-rose-800">
                    Tolak Adjustment
                </button>
            </form>
        </div>
    </AppLayout>
</template>
