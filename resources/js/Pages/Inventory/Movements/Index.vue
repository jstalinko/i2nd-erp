<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    movements: { type: Object, required: true },
    warehouses: { type: Array, required: true },
    movementTypes: { type: Array, required: true },
    filters: { type: Object, required: true },
    canCreate: { type: Boolean, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    warehouse_id: props.filters.warehouse_id ?? '',
    movement_type: props.filters.movement_type ?? '',
});

function applyFilters() {
    router.get('/inventory/movements', filterForm, { preserveState: true, replace: true });
}
</script>

<template>
    <Head title="Kartu Stok & Mutasi" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Kartu Stok & Riwayat Mutasi</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Seluruh mutasi stok yang diposting bersifat immutable. Koreksi dilakukan melalui reversal.
                    </p>
                </div>
                <Link
                    v-if="canCreate"
                    href="/inventory/movements/create"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Catat Mutasi
                </Link>
            </div>

            <form
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-12"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterForm.search"
                    type="text"
                    placeholder="Cari nomor dokumen mutasi..."
                    class="rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm sm:col-span-4"
                />
                <select
                    v-model="filterForm.warehouse_id"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-4"
                    @change="applyFilters"
                >
                    <option value="">Semua Gudang</option>
                    <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.code }} — {{ w.name }}</option>
                </select>
                <select
                    v-model="filterForm.movement_type"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-3"
                    @change="applyFilters"
                >
                    <option value="">Semua Tipe Mutasi</option>
                    <option v-for="t in movementTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                </select>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 sm:col-span-1"
                >
                    Filter
                </button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Nomor</th>
                                <th class="px-4 py-3">Tipe</th>
                                <th class="px-4 py-3">Cabang</th>
                                <th class="px-4 py-3">Ringkasan Item</th>
                                <th class="px-4 py-3">Posted (UTC)</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="m in movements.data" :key="m.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-900">
                                    {{ m.movement_number }}
                                    <span
                                        v-if="m.is_reversed"
                                        class="ml-1 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] text-rose-700"
                                    >
                                        REVERSED
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-xs font-medium text-slate-700">{{ m.movement_type_label }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ m.branch_code }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    <div v-for="(it, idx) in m.items_summary" :key="idx">
                                        {{ it.variant_sku }} ({{ it.quantity }}) : {{ it.from_warehouse || 'EXT' }} → {{ it.to_warehouse || 'EXT' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-500">{{ m.posted_at }}</td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/inventory/movements/${m.id}`" class="font-medium text-slate-700 hover:underline">
                                        Detail
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="movements.data.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">Belum ada mutasi stok.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
