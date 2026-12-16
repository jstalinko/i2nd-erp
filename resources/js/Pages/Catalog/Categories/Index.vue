<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    categories: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
});

const editingId = ref(null);

const form = useForm({
    parent_id: '',
    code: '',
    name: '',
    is_active: true,
});

function startEdit(cat) {
    editingId.value = cat.id;
    form.parent_id = cat.parent_id ?? '';
    form.code = cat.code;
    form.name = cat.name;
    form.is_active = cat.is_active;
    form.clearErrors();
}

function resetForm() {
    editingId.value = null;
    form.reset();
    form.parent_id = '';
    form.is_active = true;
    form.clearErrors();
}

function submit() {
    const payload = {
        ...form.data(),
        parent_id: form.parent_id === '' ? null : Number(form.parent_id),
    };

    if (editingId.value) {
        form.transform(() => payload).put(`/catalog/categories/${editingId.value}`, {
            onSuccess: () => resetForm(),
        });
    } else {
        form.transform(() => payload).post('/catalog/categories', {
            onSuccess: () => resetForm(),
        });
    }
}

function removeCategory(cat) {
    if (!confirm(`Hapus kategori "${cat.name}"?`)) {
        return;
    }
    router.delete(`/catalog/categories/${cat.id}`);
}
</script>

<template>
    <Head title="Kategori Produk" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Kategori Produk</h1>
                <p class="mt-1 text-sm text-slate-600">Kelola kategori bertingkat untuk katalog barang.</p>
            </div>

            <form
                v-if="canManage"
                class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-12"
                @submit.prevent="submit"
            >
                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">Kode</label>
                    <input
                        v-model="form.code"
                        type="text"
                        required
                        placeholder="SMARTPHONE"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase"
                    />
                    <p v-if="form.errors.code" class="mt-1 text-xs text-rose-600">{{ form.errors.code }}</p>
                </div>

                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-slate-700">Nama Kategori</label>
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">Kategori Induk (Opsional)</label>
                    <select
                        v-model="form.parent_id"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                        <option value="">(Root / Tanpa Induk)</option>
                        <option
                            v-for="cat in categories.filter((c) => c.id !== editingId)"
                            :key="cat.id"
                            :value="cat.id"
                        >
                            {{ cat.code }} — {{ cat.name }}
                        </option>
                    </select>
                    <p v-if="form.errors.parent_id" class="mt-1 text-xs text-rose-600">{{ form.errors.parent_id }}</p>
                </div>

                <div class="flex items-end gap-2 sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex-1 rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ editingId ? 'Simpan' : 'Tambah' }}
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
                                <th class="px-5 py-3">Nama Kategori</th>
                                <th class="px-5 py-3">Induk</th>
                                <th class="px-5 py-3">Produk</th>
                                <th class="px-5 py-3">Status</th>
                                <th v-if="canManage" class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="cat in categories" :key="cat.id" class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono font-medium text-slate-900">{{ cat.code }}</td>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ cat.name }}</td>
                                <td class="px-5 py-3 text-slate-600">
                                    {{ cat.parent_name ? `${cat.parent_code} — ${cat.parent_name}` : '-' }}
                                </td>
                                <td class="px-5 py-3 text-slate-600">{{ cat.products_count }}</td>
                                <td class="px-5 py-3">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            cat.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700',
                                        ]"
                                    >
                                        {{ cat.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td v-if="canManage" class="px-5 py-3 text-right">
                                    <div class="inline-flex gap-3">
                                        <button
                                            type="button"
                                            class="font-medium text-slate-700 hover:underline"
                                            @click="startEdit(cat)"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            type="button"
                                            class="font-medium text-rose-600 hover:underline"
                                            @click="removeCategory(cat)"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="categories.length === 0">
                                <td :colspan="canManage ? 6 : 5" class="px-5 py-8 text-center text-slate-500">
                                    Belum ada kategori.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
