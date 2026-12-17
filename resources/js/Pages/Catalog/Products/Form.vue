<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    product: { type: Object, default: null },
    hasTransactions: { type: Boolean, default: false },
    categories: { type: Array, required: true },
    brands: { type: Array, required: true },
    units: { type: Array, required: true },
    productTypes: { type: Array, required: true },
    conditions: { type: Array, required: true },
    barcodeTypes: { type: Array, required: true },
});

const isEdit = computed(() => props.product !== null);
const includeInitialVariant = ref(!isEdit.value);

const form = useForm({
    category_id: props.product?.category_id ?? (props.categories[0]?.id ?? ''),
    brand_id: props.product?.brand_id ?? '',
    sku: props.product?.sku ?? '',
    name: props.product?.name ?? '',
    product_type: props.product?.product_type ?? 'SERIALIZED',
    description: props.product?.description ?? '',
    images_text: Array.isArray(props.product?.images) ? props.product.images.join('\n') : '',
    is_active: props.product?.is_active ?? true,
    is_public: props.product?.is_public ?? true,
    initial_variant: {
        sku: '',
        variant_name: '',
        color: '',
        capacity: '',
        condition: 'NEW',
        unit_id: props.units[0]?.id ?? '',
        default_selling_price: '',
        barcode: '',
        barcode_type: 'CODE128',
    },
});

const availableUnits = computed(() => {
    if (form.product_type === 'SERIALIZED') {
        return props.units.filter((u) => Number(u.precision) === 0);
    }
    return props.units;
});

function submit() {
    const raw = form.data();
    const imagesList = (raw.images_text ?? '')
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter(Boolean);

    const payload = {
        category_id: Number(raw.category_id),
        brand_id: raw.brand_id === '' ? null : Number(raw.brand_id),
        sku: raw.sku,
        name: raw.name,
        product_type: raw.product_type,
        description: raw.description,
        images: imagesList,
        is_active: raw.is_active,
        is_public: raw.is_public,
    };

    if (!isEdit.value && includeInitialVariant.value) {
        payload.initial_variant = {
            ...raw.initial_variant,
            unit_id: Number(raw.initial_variant.unit_id),
            default_selling_price: raw.initial_variant.default_selling_price === '' ? null : raw.initial_variant.default_selling_price,
            barcode: raw.initial_variant.barcode === '' ? null : raw.initial_variant.barcode,
        };
    }

    if (isEdit.value) {
        form.transform(() => payload).put(`/catalog/products/${props.product.id}`);
    } else {
        form.transform(() => payload).post('/catalog/products');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Edit Produk ${product.sku}` : 'Tambah Produk'" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">
                        {{ isEdit ? `Edit Produk — ${product.name}` : 'Tambah Produk Baru' }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Pilih tipe SERIALIZED (pelacakan IMEI per unit) atau QUANTITY (aksesoris/sparepart).
                    </p>
                </div>
                <Link
                    :href="isEdit ? `/catalog/products/${product.id}` : '/catalog/products'"
                    class="text-sm font-medium text-slate-600 hover:text-slate-900"
                >
                    ← Kembali
                </Link>
            </div>

            <form
                class="space-y-6 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">SKU Produk</label>
                        <input
                            v-model="form.sku"
                            type="text"
                            required
                            placeholder="Contoh: IP15P"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase"
                        />
                        <p v-if="form.errors.sku" class="mt-1 text-xs text-rose-600">{{ form.errors.sku }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Tipe Produk</label>
                        <select
                            v-model="form.product_type"
                            :disabled="isEdit && hasTransactions"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                        >
                            <option v-for="t in productTypes" :key="t.value" :value="t.value">
                                {{ t.label }}
                            </option>
                        </select>
                        <p v-if="form.errors.product_type" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.product_type }}
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Nama Produk</label>
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Kategori</label>
                        <select
                            v-model="form.category_id"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                                {{ cat.code }} — {{ cat.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.category_id" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.category_id }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">Brand (Opsional)</label>
                        <select
                            v-model="form.brand_id"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option value="">Tanpa Brand</option>
                            <option v-for="brand in brands" :key="brand.id" :value="brand.id">
                                {{ brand.code }} — {{ brand.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.brand_id" class="mt-1 text-xs text-rose-600">{{ form.errors.brand_id }}</p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Deskripsi</label>
                    <textarea
                        v-model="form.description"
                        rows="3"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">URL Gambar Produk (Opsional)</label>
                    <textarea
                        v-model="form.images_text"
                        rows="2"
                        placeholder="https://example.com/produk-1.jpg&#10;Satu URL per baris (boleh dikosongkan)"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs"
                    />
                    <p class="mt-1 text-xs text-slate-500">
                        Opsional. Jika dikosongkan, website publik otomatis menampilkan gambar placeholder.
                    </p>
                </div>

                <!-- Optional initial variant on create -->
                <div v-if="!isEdit" class="space-y-4 border-t border-slate-200 pt-5">
                    <label class="flex items-center gap-2 text-sm font-semibold text-slate-900">
                        <input v-model="includeInitialVariant" type="checkbox" class="rounded border-slate-300" />
                        Buat varian pertama sekaligus (disarankan agar produk langsung siap dipakai transaksi)
                    </label>

                    <div v-if="includeInitialVariant" class="grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700">SKU Varian</label>
                            <input
                                v-model="form.initial_variant.sku"
                                type="text"
                                required
                                placeholder="IP15P-256-BLK"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase"
                            />
                            <p v-if="form.errors['initial_variant.sku']" class="mt-1 text-xs text-rose-600">
                                {{ form.errors['initial_variant.sku'] }}
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Nama Varian</label>
                            <input
                                v-model="form.initial_variant.variant_name"
                                type="text"
                                required
                                placeholder="256GB Black Titanium"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Warna (Opsional)</label>
                            <input
                                v-model="form.initial_variant.color"
                                type="text"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Kapasitas (Opsional)</label>
                            <input
                                v-model="form.initial_variant.capacity"
                                type="text"
                                placeholder="128GB / 256GB"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Kondisi</label>
                            <select
                                v-model="form.initial_variant.condition"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            >
                                <option v-for="c in conditions" :key="c.value" :value="c.value">
                                    {{ c.label }} ({{ c.value }})
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Unit</label>
                            <select
                                v-model="form.initial_variant.unit_id"
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                            >
                                <option v-for="u in availableUnits" :key="u.id" :value="u.id">
                                    {{ u.abbreviation }} — {{ u.name }} (presisi {{ u.precision }})
                                </option>
                            </select>
                            <p v-if="form.errors['initial_variant.unit_id']" class="mt-1 text-xs text-rose-600">
                                {{ form.errors['initial_variant.unit_id'] }}
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Harga Jual Default (IDR, Opsional)</label>
                            <input
                                v-model="form.initial_variant.default_selling_price"
                                type="text"
                                placeholder="1500000.00"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Barcode Utama (Opsional)</label>
                            <input
                                v-model="form.initial_variant.barcode"
                                type="text"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm"
                            />
                            <p v-if="form.errors['initial_variant.barcode']" class="mt-1 text-xs text-rose-600">
                                {{ form.errors['initial_variant.barcode'] }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-4">
                    <div class="space-y-2">
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" />
                            Produk aktif
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input v-model="form.is_public" type="checkbox" class="rounded border-slate-300" />
                            Tampil di website
                        </label>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Menyimpan...' : isEdit ? 'Simpan Perubahan' : 'Buat Produk' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
