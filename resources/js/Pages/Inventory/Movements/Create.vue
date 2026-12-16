<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    warehouses: { type: Array, required: true },
    variants: { type: Array, required: true },
    movementTypes: { type: Array, required: true },
});

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? '',
    movement_type: 'RECEIPT',
    product_variant_id: props.variants[0]?.id ?? '',
    quantity: '1',
    unit_cost: '',
    imeis_text: '',
    notes: '',
});

const selectedWarehouse = computed(() =>
    props.warehouses.find((w) => Number(w.id) === Number(form.warehouse_id)) ?? null
);

const selectedVariant = computed(() =>
    props.variants.find((v) => Number(v.id) === Number(form.product_variant_id)) ?? null
);

const isSerialized = computed(() => selectedVariant.value?.product?.product_type === 'SERIALIZED');

function submit() {
    if (!selectedWarehouse.value) {
        return;
    }

    const isIncoming = form.movement_type === 'RECEIPT';
    const item = {
        product_variant_id: Number(form.product_variant_id),
        from_warehouse_id: isIncoming ? null : Number(form.warehouse_id),
        to_warehouse_id: isIncoming ? Number(form.warehouse_id) : null,
        quantity: String(form.quantity),
        unit_cost: form.unit_cost === '' ? null : String(form.unit_cost),
    };

    if (isSerialized.value && isIncoming) {
        const lines = form.imeis_text
            .split(/\r?\n/)
            .map((l) => l.trim())
            .filter((l) => l.length > 0);
        item.new_serials = lines.map((line) => {
            const parts = line.split(',').map((p) => p.trim());
            return {
                imei1: parts[0] ?? '',
                imei2: parts[1] || null,
                serial_number: parts[2] || null,
                unit_cost: form.unit_cost === '' ? '0.00' : String(form.unit_cost),
            };
        });
    }

    form.transform(() => ({
        branch_id: Number(selectedWarehouse.value.branch_id),
        movement_type: form.movement_type,
        notes: form.notes,
        items: [item],
    })).post('/inventory/movements');
}
</script>

<template>
    <Head title="Catat Mutasi Stok" />

    <AppLayout>
        <div class="mx-auto max-w-3xl space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Catat Mutasi Stok</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Penerimaan atau pengeluaran stok atomik ke ledger dan saldo gudang.
                    </p>
                </div>
                <Link href="/inventory/movements" class="text-sm font-medium text-slate-600 hover:text-slate-900">
                    ← Kembali
                </Link>
            </div>

            <form class="space-y-4 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="submit">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Tipe Mutasi</label>
                        <select v-model="form.movement_type" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option v-for="t in movementTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Gudang</label>
                        <select v-model="form.warehouse_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option v-for="w in warehouses" :key="w.id" :value="w.id">
                                {{ w.branch?.code }} / {{ w.code }} — {{ w.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Varian Produk</label>
                    <select v-model="form.product_variant_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        <option v-for="v in variants" :key="v.id" :value="v.id">
                            {{ v.sku }} — {{ v.product?.name }} ({{ v.variant_name }}) [{{ v.product?.product_type }}]
                        </option>
                    </select>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Quantity</label>
                        <input v-model="form.quantity" type="text" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                        <p v-if="form.errors['items.0.quantity']" class="mt-1 text-xs text-rose-600">{{ form.errors['items.0.quantity'] }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Unit Cost (IDR)</label>
                        <input v-model="form.unit_cost" type="text" placeholder="12500000.00" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                    </div>
                </div>

                <div v-if="isSerialized && form.movement_type === 'RECEIPT'">
                    <label class="block text-sm font-medium text-slate-700">
                        Daftar IMEI (1 baris per unit, format: <code>IMEI1</code> atau <code>IMEI1,IMEI2,SN</code>)
                    </label>
                    <textarea
                        v-model="form.imeis_text"
                        rows="4"
                        required
                        placeholder="351234567890123&#10;351234567890124,351234567890125,SN001"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm"
                    />
                    <p v-if="form.errors['items.0.new_serials']" class="mt-1 text-xs text-rose-600">{{ form.errors['items.0.new_serials'] }}</p>
                    <p v-if="form.errors.imei" class="mt-1 text-xs text-rose-600">{{ form.errors.imei }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Catatan</label>
                    <input v-model="form.notes" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>

                <div class="flex justify-end border-t border-slate-200 pt-4">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Memproses...' : 'Posting Mutasi' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
