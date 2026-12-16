<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    adjustments: { type: Object, required: true },
    warehouses: { type: Array, required: true },
    variants: { type: Array, required: true },
    canCreate: { type: Boolean, required: true },
});

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? '',
    reason: '',
    product_variant_id: props.variants[0]?.id ?? '',
    direction: 'IN',
    quantity: '1',
    unit_cost: '',
});

function submit() {
    form.transform((d) => ({
        warehouse_id: Number(d.warehouse_id),
        reason: d.reason,
        items: [
            {
                product_variant_id: Number(d.product_variant_id),
                direction: d.direction,
                quantity: String(d.quantity),
                unit_cost: d.unit_cost === '' ? null : String(d.unit_cost),
            },
        ],
    })).post('/inventory/adjustments');
}
</script>

<template>
    <Head title="Stock Adjustment" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Stock Adjustment</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Alur Draft → Pending Approval → Approved → Posted (approval dan posting adalah langkah terpisah).
                </p>
            </div>

            <form
                v-if="canCreate"
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-12"
                @submit.prevent="submit"
            >
                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">Gudang</label>
                    <select v-model="form.warehouse_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-sm">
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.code }} — {{ w.name }}</option>
                    </select>
                </div>
                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-slate-700">Varian</label>
                    <select v-model="form.product_variant_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-sm">
                        <option v-for="v in variants" :key="v.id" :value="v.id">{{ v.sku }} — {{ v.variant_name }}</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-700">Arah</label>
                    <select v-model="form.direction" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-sm">
                        <option value="IN">IN (Tambah)</option>
                        <option value="OUT">OUT (Kurangi)</option>
                    </select>
                </div>
                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">Quantity</label>
                    <input v-model="form.quantity" type="text" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                </div>
                <div class="sm:col-span-9">
                    <label class="block text-xs font-medium text-slate-700">Alasan Penyesuaian</label>
                    <input v-model="form.reason" type="text" required placeholder="Contoh: Selisih barang rusak/hilang" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="flex items-end sm:col-span-3">
                    <button type="submit" :disabled="form.processing" class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        + Buat Draft Adjustment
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
                                <th class="px-4 py-3">Alasan</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Mutasi</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="adj in adjustments.data" :key="adj.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900">{{ adj.adjustment_number }}</td>
                                <td class="px-4 py-3 text-xs">{{ adj.branch_code }} / {{ adj.warehouse_code }}</td>
                                <td class="px-4 py-3 text-xs text-slate-700">{{ adj.reason }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">{{ adj.status_label }}</span>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">
                                    <Link v-if="adj.movement_id" :href="`/inventory/movements/${adj.movement_id}`" class="text-indigo-700 hover:underline">
                                        {{ adj.movement_number }}
                                    </Link>
                                    <span v-else class="text-slate-400">-</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/inventory/adjustments/${adj.id}`" class="font-medium text-slate-700 hover:underline">Detail</Link>
                                </td>
                            </tr>
                            <tr v-if="adjustments.data.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">Belum ada stock adjustment.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
