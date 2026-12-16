<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    units: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
});

const editingId = ref(null);
const form = useForm({ name: '', abbreviation: '', precision: 0, is_active: true });

function startEdit(unit) {
    editingId.value = unit.id;
    form.name = unit.name;
    form.abbreviation = unit.abbreviation;
    form.precision = unit.precision;
    form.is_active = unit.is_active;
    form.clearErrors();
}

function resetForm() {
    editingId.value = null;
    form.reset();
    form.precision = 0;
    form.is_active = true;
    form.clearErrors();
}

function submit() {
    if (editingId.value) {
        form.put(`/catalog/units/${editingId.value}`, { onSuccess: () => resetForm() });
    } else {
        form.post('/catalog/units', { onSuccess: () => resetForm() });
    }
}

function removeUnit(unit) {
    if (!confirm(`Hapus unit "${unit.name}"?`)) {
        return;
    }
    router.delete(`/catalog/units/${unit.id}`);
}
</script>

<template>
    <Head title="Unit Satuan" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Unit Satuan</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Satuan barang dan presisi desimal (produk SERIALIZED wajib menggunakan presisi 0).
                </p>
            </div>

            <form
                v-if="canManage"
                class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-12"
                @submit.prevent="submit"
            >
                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-slate-700">Nama Unit</label>
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        placeholder="Unit / Pieces"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">Singkatan</label>
                    <input
                        v-model="form.abbreviation"
                        type="text"
                        required
                        placeholder="PCS"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase"
                    />
                    <p v-if="form.errors.abbreviation" class="mt-1 text-xs text-rose-600">{{ form.errors.abbreviation }}</p>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-700">Presisi (0-4)</label>
                    <input
                        v-model.number="form.precision"
                        type="number"
                        min="0"
                        max="4"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.precision" class="mt-1 text-xs text-rose-600">{{ form.errors.precision }}</p>
                </div>

                <div class="flex items-end gap-2 sm:col-span-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex-1 rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ editingId ? 'Simpan' : 'Tambah Unit' }}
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
                                <th class="px-5 py-3">Singkatan</th>
                                <th class="px-5 py-3">Nama Unit</th>
                                <th class="px-5 py-3">Presisi Desimal</th>
                                <th class="px-5 py-3">Varian</th>
                                <th v-if="canManage" class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="unit in units" :key="unit.id" class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono font-medium text-slate-900">{{ unit.abbreviation }}</td>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ unit.name }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ unit.precision }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ unit.variants_count }}</td>
                                <td v-if="canManage" class="px-5 py-3 text-right">
                                    <div class="inline-flex gap-3">
                                        <button type="button" class="font-medium text-slate-700 hover:underline" @click="startEdit(unit)">
                                            Edit
                                        </button>
                                        <button type="button" class="font-medium text-rose-600 hover:underline" @click="removeUnit(unit)">
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="units.length === 0">
                                <td :colspan="canManage ? 5 : 4" class="px-5 py-8 text-center text-slate-500">
                                    Belum ada unit.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
