<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    opnames: { type: Object, required: true },
    warehouses: { type: Array, required: true },
    canCreate: { type: Boolean, required: true },
});

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? '',
    notes: '',
});

function startOpname() {
    form.transform((d) => ({ ...d, warehouse_id: Number(d.warehouse_id) })).post('/inventory/opnames');
}
</script>

<template>
    <Head title="Stock Opname" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Stock Opname</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Snapshot saldo sistem gudang, input hasil hitung fisik, dan buat adjustment selisih setelah approval.
                </p>
            </div>

            <form
                v-if="canCreate"
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-12"
                @submit.prevent="startOpname"
            >
                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-slate-700">Gudang</label>
                    <select v-model="form.warehouse_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.branch?.code }} / {{ w.code }} — {{ w.name }}</option>
                    </select>
                </div>
                <div class="sm:col-span-5">
                    <label class="block text-xs font-medium text-slate-700">Catatan (Opsional)</label>
                    <input v-model="form.notes" type="text" placeholder="Opname bulanan..." class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="flex items-end sm:col-span-3">
                    <button type="submit" :disabled="form.processing" class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        + Mulai Stock Opname
                    </button>
                </div>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Nomor</th>
                                <th class="px-4 py-3">Gudang</th>
                                <th class="px-4 py-3">Item</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Adjustment</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="op in opnames.data" :key="op.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900">{{ op.opname_number }}</td>
                                <td class="px-4 py-3 text-xs">{{ op.branch_code }} / {{ op.warehouse_code }} — {{ op.warehouse_name }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ op.items_count }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">{{ op.status_label }}</span>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">
                                    <Link v-if="op.adjustment_id" :href="`/inventory/adjustments/${op.adjustment_id}`" class="text-indigo-700 hover:underline">
                                        {{ op.adjustment_number }}
                                    </Link>
                                    <span v-else class="text-slate-400">-</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/inventory/opnames/${op.id}`" class="font-medium text-slate-700 hover:underline">Detail</Link>
                                </td>
                            </tr>
                            <tr v-if="opnames.data.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">Belum ada stock opname.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
