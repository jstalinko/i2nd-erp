<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    reservations: { type: Object, required: true },
    warehouses: { type: Array, required: true },
    variants: { type: Array, required: true },
    canReserve: { type: Boolean, required: true },
});

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? '',
    product_variant_id: props.variants[0]?.id ?? '',
    quantity: '1',
    reference_type: 'MANUAL_HOLD',
    reference_id: '1',
});

function submit() {
    form.transform((d) => ({
        ...d,
        warehouse_id: Number(d.warehouse_id),
        product_variant_id: Number(d.product_variant_id),
        reference_id: Number(d.reference_id),
    })).post('/inventory/reservations', {
        onSuccess: () => form.reset('quantity'),
    });
}

function releaseReservation(id) {
    router.post(`/inventory/reservations/${id}/release`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Reservasi Stok" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Reservasi Stok</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Reservasi mengurangi stok tersedia (available) tanpa mengubah stok fisik sampai dipenuhi atau dilepas.
                </p>
            </div>

            <form
                v-if="canReserve"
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
                    <label class="block text-xs font-medium text-slate-700">Quantity</label>
                    <input v-model="form.quantity" type="text" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                    <p v-if="form.errors.quantity" class="mt-1 text-xs text-rose-600">{{ form.errors.quantity }}</p>
                </div>
                <div class="flex items-end sm:col-span-3">
                    <button type="submit" :disabled="form.processing" class="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        + Buat Reservasi
                    </button>
                </div>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Gudang</th>
                                <th class="px-4 py-3">Varian / IMEI</th>
                                <th class="px-4 py-3">Referensi</th>
                                <th class="px-4 py-3 text-right">Qty</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="r in reservations.data" :key="r.id">
                                <td class="px-4 py-3 text-xs">{{ r.branch_code }} / {{ r.warehouse_code }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ r.product_name }}</div>
                                    <div class="font-mono text-xs text-slate-500">
                                        {{ r.variant_sku }} <span v-if="r.serial_imei1">· IMEI: {{ r.serial_imei1 }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ r.reference_type }} #{{ r.reference_id }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ r.quantity }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">{{ r.status_label }}</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <button
                                        v-if="r.status === 'ACTIVE' && canReserve"
                                        type="button"
                                        class="text-xs font-medium text-rose-600 hover:underline"
                                        @click="releaseReservation(r.id)"
                                    >
                                        Lepas
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="reservations.data.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">Belum ada reservasi stok.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
