<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    products: { type: Object, required: true },
    categories: { type: Array, required: true },
    brands: { type: Array, required: true },
    productTypes: { type: Array, required: true },
    filters: { type: Object, required: true },
    canManage: { type: Boolean, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    category_id: props.filters.category_id ?? '',
    brand_id: props.filters.brand_id ?? '',
    product_type: props.filters.product_type ?? '',
    status: props.filters.status ?? 'all',
});

function applyFilters() {
    router.get('/catalog/products', filterForm, {
        preserveState: true,
        replace: true,
    });
}
</script>

<template>
    <Head title="Katalog Produk" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Katalog Produk</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kelola produk HP serialized, aksesoris/sparepart quantity, varian, dan barcode.
                    </p>
                </div>

                <div v-if="canManage" class="flex flex-wrap items-center gap-2">
                    <Link
                        href="/catalog/products/import"
                        class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Import CSV
                    </Link>
                    <Link
                        href="/catalog/products/create"
                        class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        + Tambah Produk
                    </Link>
                </div>
            </div>

            <!-- Filter Bar -->
            <form
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-12"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterForm.search"
                    type="text"
                    placeholder="Cari SKU, nama produk/varian, atau barcode..."
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:col-span-4"
                />
                <select
                    v-model="filterForm.category_id"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-2"
                    @change="applyFilters"
                >
                    <option value="">Semua Kategori</option>
                    <option v-for="cat in categories" :key="cat.id" :value="String(cat.id)">
                        {{ cat.name }}
                    </option>
                </select>
                <select
                    v-model="filterForm.brand_id"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-2"
                    @change="applyFilters"
                >
                    <option value="">Semua Brand</option>
                    <option v-for="b in brands" :key="b.id" :value="String(b.id)">
                        {{ b.name }}
                    </option>
                </select>
                <select
                    v-model="filterForm.product_type"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-2"
                    @change="applyFilters"
                >
                    <option value="">Semua Tipe</option>
                    <option v-for="t in productTypes" :key="t.value" :value="t.value">
                        {{ t.value }}
                    </option>
                </select>
                <select
                    v-model="filterForm.status"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:col-span-1"
                    @change="applyFilters"
                >
                    <option value="all">Semua</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
                <button
                    type="submit"
                    class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 sm:col-span-1"
                >
                    Cari
                </button>
            </form>

            <!-- Product Table -->
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">SKU</th>
                                <th class="px-5 py-3">Produk</th>
                                <th class="px-5 py-3">Tipe</th>
                                <th class="px-5 py-3">Kategori / Brand</th>
                                <th class="px-5 py-3">Varian</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="product in products.data" :key="product.id" class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono font-medium text-slate-900">{{ product.sku }}</td>
                                <td class="px-5 py-3">
                                    <Link
                                        :href="`/catalog/products/${product.id}`"
                                        class="font-medium text-slate-900 hover:underline"
                                    >
                                        {{ product.name }}
                                    </Link>
                                    <div
                                        v-if="product.is_active && !product.is_transaction_ready"
                                        class="mt-0.5 text-xs text-amber-700"
                                    >
                                        Belum punya varian aktif
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <span
                                        :class="[
                                            'inline-flex rounded px-2 py-0.5 font-mono text-xs font-medium',
                                            product.product_type === 'SERIALIZED'
                                                ? 'bg-indigo-100 text-indigo-800'
                                                : 'bg-sky-100 text-sky-800',
                                        ]"
                                    >
                                        {{ product.product_type }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-slate-600">
                                    <div>{{ product.category_name || '-' }}</div>
                                    <div class="text-xs text-slate-400">{{ product.brand_name || 'Tanpa brand' }}</div>
                                </td>
                                <td class="px-5 py-3 text-slate-600">
                                    {{ product.active_variants_count }} / {{ product.variants_count }} aktif
                                </td>
                                <td class="px-5 py-3">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            product.is_active
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-slate-200 text-slate-700',
                                        ]"
                                    >
                                        {{ product.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <Link
                                        :href="`/catalog/products/${product.id}`"
                                        class="font-medium text-slate-700 hover:text-slate-900 hover:underline"
                                    >
                                        Detail & Varian
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="products.data.length === 0">
                                <td colspan="7" class="px-5 py-8 text-center text-slate-500">
                                    Belum ada produk yang cocok dengan filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
