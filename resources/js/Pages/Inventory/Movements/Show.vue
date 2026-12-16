<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    movement: { type: Object, required: true },
    canReverse: { type: Boolean, required: true },
});

const reverseForm = useForm({ reason: '' });

function submitReverse() {
    reverseForm.post(`/inventory/movements/${props.movement.id}/reverse`);
}
</script>

<template>
    <Head :title="`Mutasi ${movement.movement_number}`" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-slate-900 px-2.5 py-0.5 font-mono text-xs font-semibold text-white">
                            {{ movement.movement_number }}
                        </span>
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                            {{ movement.status }}
                        </span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ movement.movement_type_label }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Cabang: {{ movement.branch?.code }} — {{ movement.branch?.name }} · Posted: {{ movement.posted_at }} oleh {{ movement.posted_by }}
                    </p>
                </div>
                <Link href="/inventory/movements" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    ← Kartu Stok
                </Link>
            </div>

            <div v-if="movement.reversal" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Mutasi ini telah di-reverse oleh dokumen
                <Link :href="`/inventory/movements/${movement.reversal.id}`" class="font-mono font-semibold underline">
                    {{ movement.reversal.movement_number }}
                </Link>.
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Varian</th>
                            <th class="px-4 py-3">Asal → Tujuan</th>
                            <th class="px-4 py-3 text-right">Qty</th>
                            <th class="px-4 py-3 text-right">Unit Cost</th>
                            <th class="px-4 py-3">IMEI / Serial</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in movement.items" :key="item.id">
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }} — {{ item.variant_name }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ item.from_warehouse || 'Eksternal' }} → {{ item.to_warehouse || 'Eksternal' }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono">{{ item.quantity }} {{ item.unit_abbreviation }}</td>
                            <td class="px-4 py-3 text-right font-mono">{{ item.unit_cost ?? '-' }}</td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <div v-for="s in item.serials" :key="s.id">
                                    <Link :href="`/inventory/serials/${s.id}`" class="text-indigo-700 hover:underline">{{ s.imei1 }}</Link>
                                </div>
                                <span v-if="item.serials.length === 0" class="text-slate-400">-</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form
                v-if="canReverse"
                class="space-y-3 rounded-xl border border-rose-200 bg-white p-5"
                @submit.prevent="submitReverse"
            >
                <div class="text-sm font-semibold text-rose-800">Buat Dokumen Reversal</div>
                <p class="text-xs text-slate-600">
                    Dokumen POSTED tidak pernah diubah/dihapus. Reversal membuat dokumen lawan baru untuk membalik saldo & status serial.
                </p>
                <div class="flex flex-wrap gap-2">
                    <input
                        v-model="reverseForm.reason"
                        type="text"
                        required
                        placeholder="Alasan reversal..."
                        class="min-w-[240px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <button
                        type="submit"
                        :disabled="reverseForm.processing"
                        class="rounded-lg bg-rose-700 px-4 py-2 text-sm font-medium text-white hover:bg-rose-800"
                    >
                        Posting Reversal
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
