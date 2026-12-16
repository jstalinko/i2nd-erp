<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    suppliers: { type: Array, required: true },
    warehouses: { type: Array, required: true },
    variants: { type: Array, required: true },
});

const today = new Date().toISOString().slice(0, 10);

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? '',
    supplier_id: props.suppliers[0]?.id ?? '',
    order_date: today,
    expected_date: '',
    notes: '',
    items: [
        {
            product_variant_id: props.variants[0]?.id ?? '',
            quantity: '1',
            unit_price: '0.00',
            discount_amount: '0.00',
            tax_amount: '0.00',
        },
    ],
});

const selectedWarehouse = computed(() =>
    props.warehouses.find((w) => Number(w.id) === Number(form.warehouse_id)) ?? null
);

function addItem() {
    form.items.push({
        product_variant_id: props.variants[0]?.id ?? '',
        quantity: '1',
        unit_price: '0.00',
        discount_amount: '0.00',
        tax_amount: '0.00',
    });
}

function removeItem(idx) {
    if (form.items.length > 1) {
        form.items.splice(idx, 1);
    }
}

function submit() {
    if (!selectedWarehouse.value) {
        return;
    }

    form.transform((d) => ({
        branch_id: Number(selectedWarehouse.value.branch_id),
        warehouse_id: Number(d.warehouse_id),
        supplier_id: Number(d.supplier_id),
        order_date: d.order_date,
        expected_date: d.expected_date || null,
        notes: d.notes,
        items: d.items.map((it) => ({
            product_variant_id: Number(it.product_variant_id),
            quantity: String(it.quantity),
            unit_price: String(it.unit_price),
            discount_amount: String(it.discount_amount || '0'),
            tax_amount: String(it.tax_amount || '0'),
        })),
    })).post('/purchasing/orders');
}
</script>

<template>
    <Head title="Buat Purchase Order" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Buat Purchase Order Baru</h1>
                    <p class="mt-1 text-sm text-slate-600">Pilih supplier, gudang tujuan penerimaan, dan daftar item pembelian.</p>
                </div>
                <Link href="/purchasing/orders" class="text-sm font-medium text-slate-600 hover:text-slate-900">← Kembali</Link>
            </div>

            <form class="space-y-5 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="submit">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Supplier</label>
                        <select v-model="form.supplier_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.code }} — {{ s.name }} (TOP {{ s.payment_terms_days }}h)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Gudang Penerimaan</label>
                        <select v-model="form.warehouse_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.branch?.code }} / {{ w.code }} — {{ w.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Tanggal Order</label>
                        <input v-model="form.order_date" type="date" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Perkiraan Datang (Opsional)</label>
                        <input v-model="form.expected_date" type="date" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                </div>

                <div class="space-y-3 border-t border-slate-200 pt-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-slate-900">Item Pembelian</h2>
                        <button type="button" class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50" @click="addItem">
                            + Tambah Baris
                        </button>
                    </div>

                    <div v-for="(item, idx) in form.items" :key="idx" class="grid grid-cols-1 gap-2 rounded-lg border border-slate-200 bg-slate-50 p-3 sm:grid-cols-12">
                        <div class="sm:col-span-5">
                            <label class="block text-xs font-medium text-slate-700">Varian Produk</label>
                            <select v-model="item.product_variant_id" class="mt-1 block w-full rounded border border-slate-300 bg-white px-2 py-1.5 text-xs">
                                <option v-for="v in variants" :key="v.id" :value="v.id">{{ v.sku }} — {{ v.product?.name }} ({{ v.variant_name }})</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700">Qty</label>
                            <input v-model="item.quantity" type="text" required class="mt-1 block w-full rounded border border-slate-300 bg-white px-2 py-1.5 font-mono text-xs" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700">Harga Satuan</label>
                            <input v-model="item.unit_price" type="text" required class="mt-1 block w-full rounded border border-slate-300 bg-white px-2 py-1.5 font-mono text-xs" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700">Diskon</label>
                            <input v-model="item.discount_amount" type="text" class="mt-1 block w-full rounded border border-slate-300 bg-white px-2 py-1.5 font-mono text-xs" />
                        </div>
                        <div class="flex items-end justify-end sm:col-span-1">
                            <button type="button" class="text-xs font-medium text-rose-600 hover:underline" @click="removeItem(idx)">Hapus</button>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Catatan</label>
                    <input v-model="form.notes" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>

                <div class="flex justify-end border-t border-slate-200 pt-4">
                    <button type="submit" :disabled="form.processing" class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        {{ form.processing ? 'Menyimpan...' : 'Buat Draft PO' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
