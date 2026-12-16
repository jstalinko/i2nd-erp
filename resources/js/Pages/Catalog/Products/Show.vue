<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    product: { type: Object, required: true },
    units: { type: Array, required: true },
    conditions: { type: Array, required: true },
    barcodeTypes: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
});

const allowedUnits = computed(() =>
    props.product.product_type === 'SERIALIZED'
        ? props.units.filter((u) => Number(u.precision) === 0)
        : props.units
);

const variantForm = useForm({
    sku: '',
    variant_name: '',
    color: '',
    capacity: '',
    condition: 'NEW',
    unit_id: allowedUnits.value[0]?.id ?? '',
    default_selling_price: '',
    is_active: true,
});

const barcodeInputs = reactive({});

function getBarcodeInput(variantId) {
    if (!barcodeInputs[variantId]) {
        barcodeInputs[variantId] = { barcode: '', barcode_type: 'CODE128', is_primary: false };
    }
    return barcodeInputs[variantId];
}

function addVariant() {
    variantForm
        .transform((data) => ({
            ...data,
            unit_id: Number(data.unit_id),
            default_selling_price: data.default_selling_price === '' ? null : data.default_selling_price,
        }))
        .post(`/catalog/products/${props.product.id}/variants`, {
            onSuccess: () => variantForm.reset('sku', 'variant_name', 'color', 'capacity', 'default_selling_price'),
        });
}

function deleteVariant(variant) {
    if (!confirm(`Hapus varian "${variant.variant_name}"?`)) {
        return;
    }
    router.delete(`/catalog/products/${props.product.id}/variants/${variant.id}`);
}

function addBarcode(variantId) {
    const input = getBarcodeInput(variantId);
    if (!input.barcode.trim()) {
        return;
    }
    router.post(
        `/catalog/products/${props.product.id}/variants/${variantId}/barcodes`,
        {
            barcode: input.barcode.trim(),
            barcode_type: input.barcode_type,
            is_primary: input.is_primary,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                input.barcode = '';
                input.is_primary = false;
            },
        }
    );
}

function setPrimaryBarcode(variantId, barcodeId) {
    router.patch(
        `/catalog/products/${props.product.id}/variants/${variantId}/barcodes/${barcodeId}/primary`,
        {},
        { preserveScroll: true }
    );
}

function deleteBarcode(variantId, barcode) {
    if (!confirm(`Hapus barcode "${barcode.barcode}"?`)) {
        return;
    }
    router.delete(
        `/catalog/products/${props.product.id}/variants/${variantId}/barcodes/${barcode.id}`,
        { preserveScroll: true }
    );
}

function toggleProductStatus() {
    router.patch(`/catalog/products/${props.product.id}/status`, {
        is_active: !props.product.is_active,
    });
}
</script>

<template>
    <Head :title="`Produk ${product.sku}`" />

    <AppLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded bg-slate-900 px-2 py-0.5 font-mono text-xs font-semibold text-white">
                            {{ product.sku }}
                        </span>
                        <span class="rounded bg-indigo-100 px-2 py-0.5 font-mono text-xs font-medium text-indigo-800">
                            {{ product.product_type }}
                        </span>
                        <span
                            :class="[
                                'rounded-full px-2.5 py-0.5 text-xs font-medium',
                                product.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700',
                            ]"
                        >
                            {{ product.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ product.name }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kategori: {{ product.category?.name || '-' }} · Brand: {{ product.brand?.name || 'Tanpa Brand' }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        href="/catalog/products"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        ← Katalog
                    </Link>
                    <Link
                        v-if="canManage"
                        :href="`/catalog/products/${product.id}/edit`"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Edit Produk
                    </Link>
                    <button
                        v-if="canManage"
                        type="button"
                        class="rounded-lg bg-slate-900 px-3.5 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        @click="toggleProductStatus"
                    >
                        {{ product.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                    </button>
                </div>
            </div>

            <div
                v-if="!product.is_transaction_ready"
                class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                Produk ini belum siap dipakai transaksi (pastikan produk aktif dan memiliki minimal satu varian aktif).
            </div>

            <!-- Add Variant Form -->
            <form
                v-if="canManage"
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-5"
                @submit.prevent="addVariant"
            >
                <h2 class="text-base font-semibold text-slate-900">Tambah Varian Baru</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-slate-700">SKU Varian</label>
                        <input
                            v-model="variantForm.sku"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase"
                        />
                        <p v-if="variantForm.errors.sku" class="mt-1 text-xs text-rose-600">{{ variantForm.errors.sku }}</p>
                    </div>
                    <div class="sm:col-span-4">
                        <label class="block text-xs font-medium text-slate-700">Nama Varian</label>
                        <input
                            v-model="variantForm.variant_name"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-700">Warna</label>
                        <input
                            v-model="variantForm.color"
                            type="text"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-slate-700">Kapasitas</label>
                        <input
                            v-model="variantForm.capacity"
                            type="text"
                            placeholder="128GB / 256GB"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-slate-700">Kondisi</label>
                        <select
                            v-model="variantForm.condition"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option v-for="c in conditions" :key="c.value" :value="c.value">
                                {{ c.label }}
                            </option>
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-slate-700">Unit</label>
                        <select
                            v-model="variantForm.unit_id"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option v-for="u in allowedUnits" :key="u.id" :value="u.id">
                                {{ u.abbreviation }} — {{ u.name }}
                            </option>
                        </select>
                        <p v-if="variantForm.errors.unit_id" class="mt-1 text-xs text-rose-600">
                            {{ variantForm.errors.unit_id }}
                        </p>
                    </div>
                    <div class="sm:col-span-4">
                        <label class="block text-xs font-medium text-slate-700">Harga Jual Default (Opsional)</label>
                        <input
                            v-model="variantForm.default_selling_price"
                            type="text"
                            placeholder="1500000.00"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm"
                        />
                    </div>
                    <div class="flex items-end sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="variantForm.processing"
                            class="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            + Varian
                        </button>
                    </div>
                </div>
            </form>

            <!-- Variants & Barcodes List -->
            <div class="space-y-4">
                <h2 class="text-base font-semibold text-slate-900">
                    Daftar Varian & Barcode ({{ product.variants.length }})
                </h2>

                <div
                    v-for="variant in product.variants"
                    :key="variant.id"
                    class="rounded-xl border border-slate-200 bg-white p-5"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-semibold text-slate-900">{{ variant.sku }}</span>
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700">
                                    {{ variant.condition_label }}
                                </span>
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700">
                                    Unit: {{ variant.unit_abbreviation }}
                                </span>
                                <span
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-xs font-medium',
                                        variant.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700',
                                    ]"
                                >
                                    {{ variant.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>
                            <div class="mt-1 font-medium text-slate-900">{{ variant.variant_name }}</div>
                            <div class="mt-0.5 text-xs text-slate-500">
                                Warna: {{ variant.color || '-' }} · Kapasitas: {{ variant.capacity || '-' }} ·
                                Harga Default: {{ variant.default_selling_price ?? '-' }}
                            </div>
                        </div>

                        <button
                            v-if="canManage"
                            type="button"
                            class="text-xs font-medium text-rose-600 hover:underline"
                            @click="deleteVariant(variant)"
                        >
                            Hapus Varian
                        </button>
                    </div>

                    <!-- Barcodes -->
                    <div class="mt-4 border-t border-slate-100 pt-4">
                        <div class="text-xs font-semibold uppercase text-slate-500">Barcode Varian</div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <div
                                v-for="bc in variant.barcodes"
                                :key="bc.id"
                                class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs"
                            >
                                <span class="font-mono font-semibold text-slate-900">{{ bc.barcode }}</span>
                                <span class="text-slate-500">({{ bc.barcode_type }})</span>
                                <span
                                    v-if="bc.is_primary"
                                    class="rounded bg-emerald-100 px-1.5 py-0.5 text-[11px] font-medium text-emerald-800"
                                >
                                    Utama
                                </span>
                                <button
                                    v-else-if="canManage"
                                    type="button"
                                    class="text-indigo-700 hover:underline"
                                    @click="setPrimaryBarcode(variant.id, bc.id)"
                                >
                                    Set Utama
                                </button>
                                <button
                                    v-if="canManage"
                                    type="button"
                                    class="text-rose-600 hover:underline"
                                    @click="deleteBarcode(variant.id, bc)"
                                >
                                    ✕
                                </button>
                            </div>
                            <span v-if="variant.barcodes.length === 0" class="text-xs text-slate-400">
                                Belum ada barcode.
                            </span>
                        </div>

                        <form
                            v-if="canManage"
                            class="mt-3 flex flex-wrap items-center gap-2"
                            @submit.prevent="addBarcode(variant.id)"
                        >
                            <input
                                v-model="getBarcodeInput(variant.id).barcode"
                                type="text"
                                placeholder="Scan atau ketik barcode..."
                                class="min-w-[200px] rounded-lg border border-slate-300 px-3 py-1.5 font-mono text-xs"
                            />
                            <select
                                v-model="getBarcodeInput(variant.id).barcode_type"
                                class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                            >
                                <option v-for="bt in barcodeTypes" :key="bt.value" :value="bt.value">
                                    {{ bt.label }}
                                </option>
                            </select>
                            <label class="flex items-center gap-1 text-xs text-slate-600">
                                <input v-model="getBarcodeInput(variant.id).is_primary" type="checkbox" class="rounded" />
                                Utama
                            </label>
                            <button
                                type="submit"
                                class="rounded-lg border border-slate-300 bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800"
                            >
                                + Barcode
                            </button>
                        </form>
                    </div>
                </div>

                <div
                    v-if="product.variants.length === 0"
                    class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500"
                >
                    Belum ada varian. Tambahkan minimal satu varian aktif agar produk dapat digunakan pada transaksi.
                </div>
            </div>
        </div>
    </AppLayout>
</template>
