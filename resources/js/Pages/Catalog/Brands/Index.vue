<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    brands: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
});

const editingId = ref(null);
const form = useForm({ code: '', name: '', is_active: true });

function startEdit(brand) {
    editingId.value = brand.id;
    form.code = brand.code;
    form.name = brand.name;
    form.is_active = brand.is_active;
    form.clearErrors();
}

function resetForm() {
    editingId.value = null;
    form.reset();
    form.is_active = true;
    form.clearErrors();
}

function submit() {
    if (editingId.value) {
        form.put(`/catalog/brands/${editingId.value}`, { onSuccess: () => resetForm() });
    } else {
        form.post('/catalog/brands', { onSuccess: () => resetForm() });
    }
}

function removeBrand(brand) {
    if (!confirm(`Hapus brand "${brand.name}"?`)) {
        return;
    }
    router.delete(`/catalog/brands/${brand.id}`);
}
</script>

<template>
    <Head title="Brand" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Brand</h1>
                <p class="mt-1 text-sm text-slate-600">Daftar merek produk (HP, aksesoris, sparepart).</p>
            </div>

            <form
                v-if="canManage"
                class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-12"
                @submit.prevent="submit"
            >
                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-slate-700">Kode Brand</label>
                    <input
                        v-model="form.code"
                        type="text"
                        required
                        placeholder="APPLE"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase"
                    />
                    <p v-if="form.errors.code" class="mt-1 text-xs text-rose-600">{{ form.errors.code }}</p>
                </div>

                <div class="sm:col-span-5">
                    <label class="block text-xs font-medium text-slate-700">Nama Brand</label>
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                </div>

                <div class="flex items-end gap-2 sm:col-span-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex-1 rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ editingId ? 'Simpan' : 'Tambah Brand' }}
                    </button>
                    <button
                        v-if="editingId"
                        type="button"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600 hover:bg-slate-50"
                        @click="resetForm"
                    >
                        Batal
                    </button>
                </div>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Kode</th>
                                <th class="px-5 py-3">Nama Brand</th>
                                <th class="px-5 py-3">Produk</th>
                                <th class="px-5 py-3">Status</th>
                                <th v-if="canManage" class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="brand in brands" :key="brand.id" class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono font-medium text-slate-900">{{ brand.code }}</td>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ brand.name }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ brand.products_count }}</td>
                                <td class="px-5 py-3">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            brand.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700',
                                        ]"
                                    >
                                        {{ brand.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td v-if="canManage" class="px-5 py-3 text-right">
                                    <div class="inline-flex gap-3">
                                        <button type="button" class="font-medium text-slate-700 hover:underline" @click="startEdit(brand)">
                                            Edit
                                        </button>
                                        <button type="button" class="font-medium text-rose-600 hover:underline" @click="removeBrand(brand)">
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="brands.length === 0">
                                <td :colspan="canManage ? 5 : 4" class="px-5 py-8 text-center text-slate-500">
                                    Belum ada brand.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
