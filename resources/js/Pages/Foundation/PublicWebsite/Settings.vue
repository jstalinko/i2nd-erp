<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    companySetting: {
        type: Object,
        required: true,
    },
    branches: {
        type: Array,
        required: true,
    },
    products: {
        type: Array,
        required: true,
    },
    warehouseTypeOptions: {
        type: Array,
        required: true,
    },
    canEdit: {
        type: Boolean,
        required: true,
    },
});

const activeTab = ref('company');
const selectedBranchId = ref(props.branches[0]?.id ?? null);
const selectedProductId = ref(props.products[0]?.id ?? null);

// Tab 1: Company Public Config
const companyForm = useForm({
    website_title: props.companySetting.website_title ?? '',
    tagline: props.companySetting.tagline ?? '',
    short_description: props.companySetting.short_description ?? '',
    central_phone: props.companySetting.central_phone ?? '',
    central_whatsapp: props.companySetting.central_whatsapp ?? '',
    central_email: props.companySetting.central_email ?? '',
    central_address: props.companySetting.central_address ?? '',
    social_links: {
        instagram: props.companySetting.social_links?.instagram ?? '',
        tiktok: props.companySetting.social_links?.tiktok ?? '',
        facebook: props.companySetting.social_links?.facebook ?? '',
    },
    show_public_price: Boolean(props.companySetting.show_public_price),
    show_sparepart_category: Boolean(props.companySetting.show_sparepart_category),
    sellable_warehouse_types: [...(props.companySetting.sellable_warehouse_types ?? ['STORE', 'MAIN'])],
    low_stock_threshold: props.companySetting.low_stock_threshold ?? 3,
    logo: null,
});

function submitCompanySetting() {
    companyForm.post('/settings/public-website/company', {
        forceFormData: true,
        preserveScroll: true,
    });
}

// Tab 2: Branch Public Profile
const days = [
    { key: 'monday', label: 'Senin' },
    { key: 'tuesday', label: 'Selasa' },
    { key: 'wednesday', label: 'Rabu' },
    { key: 'thursday', label: 'Kamis' },
    { key: 'friday', label: 'Jumat' },
    { key: 'saturday', label: 'Sabtu' },
    { key: 'sunday', label: 'Minggu' },
];

const branchForm = useForm({
    slug: '',
    whatsapp: '',
    public_phone: '',
    latitude: '',
    longitude: '',
    google_maps_url: '',
    opening_hours: {},
    is_public: true,
    sort_order: 0,
});

function loadBranchForm(branch) {
    if (!branch) {
        return;
    }
    selectedBranchId.value = branch.id;
    branchForm.slug = branch.profile.slug ?? '';
    branchForm.whatsapp = branch.profile.whatsapp ?? '';
    branchForm.public_phone = branch.profile.public_phone ?? '';
    branchForm.latitude = branch.profile.latitude ?? '';
    branchForm.longitude = branch.profile.longitude ?? '';
    branchForm.google_maps_url = branch.profile.google_maps_url ?? '';
    branchForm.opening_hours = { ...(branch.profile.opening_hours ?? {}) };
    branchForm.is_public = Boolean(branch.profile.is_public);
    branchForm.sort_order = branch.profile.sort_order ?? 0;
    branchForm.clearErrors();
}

if (props.branches.length > 0) {
    loadBranchForm(props.branches[0]);
}

function submitBranchProfile() {
    if (!selectedBranchId.value) {
        return;
    }
    branchForm.put(`/settings/public-website/branches/${selectedBranchId.value}`, {
        preserveScroll: true,
    });
}

// Tab 3: Product Public Profile & Images
const productForm = useForm({
    slug: '',
    public_description: '',
    specifications: {},
    is_public: true,
    is_featured: false,
    sort_order: 0,
});

const specRows = ref([]);
const imageForm = useForm({
    image: null,
    alt_text: '',
    is_primary: true,
});

function loadProductForm(product) {
    if (!product) {
        return;
    }
    selectedProductId.value = product.id;
    productForm.slug = product.profile.slug ?? '';
    productForm.public_description = product.profile.public_description ?? '';
    productForm.is_public = Boolean(product.profile.is_public);
    productForm.is_featured = Boolean(product.profile.is_featured);
    productForm.sort_order = product.profile.sort_order ?? 0;
    const specs = product.profile.specifications ?? {};
    specRows.value = Object.entries(specs).map(([key, value]) => ({ key, value: String(value) }));
    productForm.clearErrors();
    imageForm.reset();
}

if (props.products.length > 0) {
    loadProductForm(props.products[0]);
}

function addSpecRow() {
    specRows.value.push({ key: '', value: '' });
}

function removeSpecRow(index) {
    specRows.value.splice(index, 1);
}

function submitProductProfile() {
    if (!selectedProductId.value) {
        return;
    }
    const specs = {};
    for (const row of specRows.value) {
        if (row.key.trim() !== '' && row.value.trim() !== '') {
            specs[row.key.trim()] = row.value.trim();
        }
    }
    productForm.specifications = specs;
    productForm.put(`/settings/public-website/products/${selectedProductId.value}`, {
        preserveScroll: true,
    });
}

function submitProductImage() {
    if (!selectedProductId.value || !imageForm.image) {
        return;
    }
    imageForm.post(`/settings/public-website/products/${selectedProductId.value}/images`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => imageForm.reset(),
    });
}

function deleteProductImage(productId, imageId) {
    router.delete(`/settings/public-website/products/${productId}/images/${imageId}`, {
        preserveScroll: true,
    });
}

function selectedProduct() {
    return props.products.find((p) => p.id === selectedProductId.value) ?? null;
}

function selectedBranch() {
    return props.branches.find((b) => b.id === selectedBranchId.value) ?? null;
}
</script>

<template>
    <Head title="Website & Profil Publik" />

    <AppLayout>
        <div class="mx-auto max-w-6xl space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Website &amp; Profil Publik</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Kelola konfigurasi katalog publik (<code class="font-mono text-xs">/api/v1/public-config</code>), profil publik toko/cabang (WhatsApp, slug, peta, jam buka), dan profil publik produk.
                </p>
            </div>

            <!-- Tabs -->
            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2">
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-medium transition"
                    :class="activeTab === 'company' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 hover:bg-slate-100'"
                    @click="activeTab = 'company'"
                >
                    Konfigurasi Website
                </button>
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-medium transition"
                    :class="activeTab === 'branches' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 hover:bg-slate-100'"
                    @click="activeTab = 'branches'"
                >
                    Profil Publik Cabang ({{ branches.length }})
                </button>
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-medium transition"
                    :class="activeTab === 'products' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700 hover:bg-slate-100'"
                    @click="activeTab = 'products'"
                >
                    Profil &amp; Foto Produk ({{ products.length }})
                </button>
            </div>

            <!-- Tab 1: Company Public Config -->
            <form
                v-if="activeTab === 'company'"
                class="space-y-6 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="submitCompanySetting"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Judul Website</label>
                        <input
                            v-model="companyForm.website_title"
                            type="text"
                            :disabled="!canEdit"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="companyForm.errors.website_title" class="mt-1 text-xs text-rose-600">{{ companyForm.errors.website_title }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Tagline</label>
                        <input
                            v-model="companyForm.tagline"
                            type="text"
                            :disabled="!canEdit"
                            placeholder="Pusat Pencarian Handphone & Aksesoris Multi-Cabang"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Deskripsi Singkat</label>
                    <textarea
                        v-model="companyForm.short_description"
                        rows="3"
                        :disabled="!canEdit"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">WhatsApp Pusat (628...)</label>
                        <input
                            v-model="companyForm.central_whatsapp"
                            type="text"
                            :disabled="!canEdit"
                            placeholder="6281234567890"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Telepon Pusat</label>
                        <input
                            v-model="companyForm.central_phone"
                            type="text"
                            :disabled="!canEdit"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Email Publik</label>
                        <input
                            v-model="companyForm.central_email"
                            type="email"
                            :disabled="!canEdit"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Alamat Pusat</label>
                    <textarea
                        v-model="companyForm.central_address"
                        rows="2"
                        :disabled="!canEdit"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Instagram URL</label>
                        <input
                            v-model="companyForm.social_links.instagram"
                            type="text"
                            :disabled="!canEdit"
                            placeholder="https://instagram.com/..."
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">TikTok URL</label>
                        <input
                            v-model="companyForm.social_links.tiktok"
                            type="text"
                            :disabled="!canEdit"
                            placeholder="https://tiktok.com/@..."
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Facebook URL</label>
                        <input
                            v-model="companyForm.social_links.facebook"
                            type="text"
                            :disabled="!canEdit"
                            placeholder="https://facebook.com/..."
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2">
                    <div class="space-y-3">
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input v-model="companyForm.show_public_price" type="checkbox" :disabled="!canEdit" class="rounded border-slate-300" />
                            Tampilkan harga jual publik pada website
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input v-model="companyForm.show_sparepart_category" type="checkbox" :disabled="!canEdit" class="rounded border-slate-300" />
                            Tampilkan kategori Sparepart di website publik
                        </label>
                        <p class="text-xs text-slate-500">
                            Angka jumlah unit stok disembunyikan secara permanen dari Public API (hanya menampilkan status Tersedia / Stok Terbatas / Tidak Tersedia).
                        </p>
                    </div>
                    <div class="space-y-3">
                        <div>
                            <span class="block text-sm font-medium text-slate-700">Tipe Gudang Sellable</span>
                            <div class="mt-2 flex flex-wrap gap-3">
                                <label
                                    v-for="opt in warehouseTypeOptions"
                                    :key="opt.value"
                                    class="flex items-center gap-1.5 text-xs text-slate-700"
                                >
                                    <input
                                        v-model="companyForm.sellable_warehouse_types"
                                        type="checkbox"
                                        :value="opt.value"
                                        :disabled="!canEdit"
                                        class="rounded border-slate-300"
                                    />
                                    {{ opt.label }}
                                </label>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Batas Status "Stok Terbatas"</label>
                            <input
                                v-model.number="companyForm.low_stock_threshold"
                                type="number"
                                min="1"
                                max="1000"
                                :disabled="!canEdit"
                                class="mt-1 w-32 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm"
                            />
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Logo Publik (PNG/JPG/WEBP maks 2MB)</label>
                    <div class="mt-2 flex items-center gap-4">
                        <img
                            v-if="companySetting.logo_url"
                            :src="companySetting.logo_url"
                            alt="Logo"
                            class="h-12 w-12 rounded-lg border border-slate-200 object-contain"
                        />
                        <input
                            type="file"
                            accept="image/*"
                            :disabled="!canEdit"
                            class="text-sm text-slate-600"
                            @change="(e) => (companyForm.logo = e.target.files?.[0] ?? null)"
                        />
                    </div>
                </div>

                <div v-if="canEdit" class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="companyForm.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ companyForm.processing ? 'Menyimpan...' : 'Simpan Konfigurasi Website' }}
                    </button>
                </div>
            </form>

            <!-- Tab 2: Branch Public Profiles -->
            <div v-if="activeTab === 'branches'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="space-y-2 rounded-xl border border-slate-200 bg-white p-4">
                    <h2 class="text-sm font-semibold text-slate-800">Daftar Cabang</h2>
                    <button
                        v-for="branch in branches"
                        :key="branch.id"
                        type="button"
                        class="flex w-full items-center justify-between rounded-lg border px-3 py-2.5 text-left text-sm transition"
                        :class="selectedBranchId === branch.id ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 hover:bg-slate-50'"
                        @click="loadBranchForm(branch)"
                    >
                        <div>
                            <div class="font-medium">{{ branch.name }}</div>
                            <div class="text-xs opacity-75">{{ branch.city }} • /cabang/{{ branch.profile.slug }}</div>
                        </div>
                        <span
                            class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                            :class="branch.profile.is_public && branch.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                        >
                            {{ branch.profile.is_public && branch.is_active ? 'Publik' : 'Tersembunyi' }}
                        </span>
                    </button>
                </div>

                <form
                    v-if="selectedBranch()"
                    class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 lg:col-span-2"
                    @submit.prevent="submitBranchProfile"
                >
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h2 class="text-lg font-semibold text-slate-900">{{ selectedBranch().name }}</h2>
                            <p class="text-xs text-slate-500">{{ selectedBranch().address }}, {{ selectedBranch().city }}</p>
                        </div>
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input v-model="branchForm.is_public" type="checkbox" :disabled="!canEdit" class="rounded border-slate-300" />
                            Tampilkan di Website
                        </label>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Slug URL Cabang</label>
                            <input
                                v-model="branchForm.slug"
                                type="text"
                                required
                                :disabled="!canEdit"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm"
                            />
                            <p v-if="branchForm.errors.slug" class="mt-1 text-xs text-rose-600">{{ branchForm.errors.slug }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">WhatsApp Admin Cabang (628...)</label>
                            <input
                                v-model="branchForm.whatsapp"
                                type="text"
                                :disabled="!canEdit"
                                placeholder="62812xxxxxxxx"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm"
                            />
                            <p v-if="branchForm.errors.whatsapp" class="mt-1 text-xs text-rose-600">{{ branchForm.errors.whatsapp }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Telepon Publik</label>
                            <input
                                v-model="branchForm.public_phone"
                                type="text"
                                :disabled="!canEdit"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Latitude</label>
                            <input
                                v-model="branchForm.latitude"
                                type="number"
                                step="any"
                                :disabled="!canEdit"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Longitude</label>
                            <input
                                v-model="branchForm.longitude"
                                type="number"
                                step="any"
                                :disabled="!canEdit"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">URL Google Maps (Opsional)</label>
                            <input
                                v-model="branchForm.google_maps_url"
                                type="url"
                                :disabled="!canEdit"
                                placeholder="https://maps.google.com/..."
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Urutan Tampil</label>
                            <input
                                v-model.number="branchForm.sort_order"
                                type="number"
                                min="0"
                                :disabled="!canEdit"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                    </div>

                    <div>
                        <h3 class="text-sm font-medium text-slate-700">Jam Operasional</h3>
                        <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div v-for="day in days" :key="day.key" class="flex items-center gap-2">
                                <span class="w-20 text-xs font-medium text-slate-600">{{ day.label }}</span>
                                <input
                                    v-model="branchForm.opening_hours[day.key]"
                                    type="text"
                                    :disabled="!canEdit"
                                    placeholder="09:00-21:00"
                                    class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                                />
                            </div>
                        </div>
                    </div>

                    <div v-if="canEdit" class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="branchForm.processing"
                            class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                        >
                            {{ branchForm.processing ? 'Menyimpan...' : 'Simpan Profil Cabang' }}
                        </button>
                    </div>
                </form>
            </div>

            <!-- Tab 3: Product Public Profiles & Images -->
            <div v-if="activeTab === 'products'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="max-h-[680px] space-y-2 overflow-y-auto rounded-xl border border-slate-200 bg-white p-4">
                    <h2 class="text-sm font-semibold text-slate-800">Daftar Produk</h2>
                    <button
                        v-for="product in products"
                        :key="product.id"
                        type="button"
                        class="flex w-full items-center justify-between rounded-lg border px-3 py-2.5 text-left text-sm transition"
                        :class="selectedProductId === product.id ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 hover:bg-slate-50'"
                        @click="loadProductForm(product)"
                    >
                        <div class="min-w-0 pr-2">
                            <div class="truncate font-medium">{{ product.name }}</div>
                            <div class="truncate text-xs opacity-75">{{ product.brand_name || '-' }} • {{ product.category_name || '-' }}</div>
                        </div>
                        <span
                            v-if="product.profile.is_featured"
                            class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800"
                        >
                            Unggulan
                        </span>
                    </button>
                </div>

                <div v-if="selectedProduct()" class="space-y-6 lg:col-span-2">
                    <form
                        class="space-y-4 rounded-xl border border-slate-200 bg-white p-6"
                        @submit.prevent="submitProductProfile"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                            <div>
                                <h2 class="text-lg font-semibold text-slate-900">{{ selectedProduct().name }}</h2>
                                <p class="font-mono text-xs text-slate-500">SKU: {{ selectedProduct().sku }} • {{ selectedProduct().product_type }}</p>
                            </div>
                            <div class="flex items-center gap-4">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input v-model="productForm.is_public" type="checkbox" :disabled="!canEdit" class="rounded border-slate-300" />
                                    Publik
                                </label>
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input v-model="productForm.is_featured" type="checkbox" :disabled="!canEdit" class="rounded border-slate-300" />
                                    Produk Unggulan
                                </label>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-medium text-slate-700">Slug URL Produk</label>
                                <input
                                    v-model="productForm.slug"
                                    type="text"
                                    required
                                    :disabled="!canEdit"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm"
                                />
                                <p v-if="productForm.errors.slug" class="mt-1 text-xs text-rose-600">{{ productForm.errors.slug }}</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-slate-700">Urutan</label>
                                <input
                                    v-model.number="productForm.sort_order"
                                    type="number"
                                    min="0"
                                    :disabled="!canEdit"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-700">Deskripsi Publik (opsional, menimpa deskripsi ERP)</label>
                            <textarea
                                v-model="productForm.public_description"
                                rows="3"
                                :disabled="!canEdit"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>

                        <div>
                            <div class="flex items-center justify-between">
                                <label class="block text-sm font-medium text-slate-700">Spesifikasi Publik</label>
                                <button
                                    v-if="canEdit"
                                    type="button"
                                    class="text-xs font-medium text-slate-700 underline hover:text-slate-900"
                                    @click="addSpecRow"
                                >
                                    + Tambah Spesifikasi
                                </button>
                            </div>
                            <div class="mt-2 space-y-2">
                                <div v-for="(row, idx) in specRows" :key="idx" class="flex gap-2">
                                    <input
                                        v-model="row.key"
                                        type="text"
                                        :disabled="!canEdit"
                                        placeholder="Layar / Chipset / Garansi"
                                        class="w-1/3 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                                    />
                                    <input
                                        v-model="row.value"
                                        type="text"
                                        :disabled="!canEdit"
                                        placeholder="6.1 inch OLED Super Retina XDR"
                                        class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                                    />
                                    <button
                                        v-if="canEdit"
                                        type="button"
                                        class="rounded-lg border border-rose-200 px-2.5 py-1 text-xs text-rose-600 hover:bg-rose-50"
                                        @click="removeSpecRow(idx)"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div v-if="canEdit" class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="productForm.processing"
                                class="rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                            >
                                {{ productForm.processing ? 'Menyimpan...' : 'Simpan Profil Produk' }}
                            </button>
                        </div>
                    </form>

                    <!-- Product Images -->
                    <div class="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
                        <h3 class="text-sm font-semibold text-slate-900">Foto Produk Publik</h3>
                        <div v-if="selectedProduct().images.length > 0" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div
                                v-for="img in selectedProduct().images"
                                :key="img.id"
                                class="relative overflow-hidden rounded-lg border border-slate-200"
                            >
                                <img :src="img.url" :alt="img.alt_text" class="h-28 w-full object-cover" />
                                <button
                                    v-if="canEdit"
                                    type="button"
                                    class="absolute right-1.5 top-1.5 rounded bg-rose-600 px-1.5 py-0.5 text-[10px] font-semibold text-white"
                                    @click="deleteProductImage(selectedProduct().id, img.id)"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>
                        <p v-else class="text-xs text-slate-500">Belum ada foto publik untuk produk ini.</p>

                        <form v-if="canEdit" class="flex flex-wrap items-center gap-3 pt-2" @submit.prevent="submitProductImage">
                            <input
                                type="file"
                                accept="image/*"
                                required
                                class="text-xs text-slate-600"
                                @change="(e) => (imageForm.image = e.target.files?.[0] ?? null)"
                            />
                            <button
                                type="submit"
                                :disabled="imageForm.processing || !imageForm.image"
                                class="rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-1.5 text-xs font-semibold text-slate-800 hover:bg-slate-100 disabled:opacity-50"
                            >
                                {{ imageForm.processing ? 'Mengunggah...' : 'Unggah Foto' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
