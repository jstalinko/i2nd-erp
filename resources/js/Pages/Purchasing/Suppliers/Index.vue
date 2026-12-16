<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    suppliers: { type: Array, required: true },
    canManage: { type: Boolean, required: true },
});

const editingId = ref(null);
const form = useForm({
    code: '',
    name: '',
    phone: '',
    email: '',
    address: '',
    tax_number: '',
    payment_terms_days: 14,
    is_active: true,
});

function startEdit(s) {
    editingId.value = s.id;
    form.code = s.code;
    form.name = s.name;
    form.phone = s.phone ?? '';
    form.email = s.email ?? '';
    form.address = s.address ?? '';
    form.tax_number = s.tax_number ?? '';
    form.payment_terms_days = s.payment_terms_days;
    form.is_active = s.is_active;
    form.clearErrors();
}

function resetForm() {
    editingId.value = null;
    form.reset();
    form.payment_terms_days = 14;
    form.is_active = true;
    form.clearErrors();
}

function submit() {
    if (editingId.value) {
        form.put(`/purchasing/suppliers/${editingId.value}`, { onSuccess: () => resetForm() });
    } else {
        form.post('/purchasing/suppliers', { onSuccess: () => resetForm() });
    }
}

function removeSupplier(s) {
    if (!confirm(`Hapus supplier "${s.name}"?`)) {
        return;
    }
    router.delete(`/purchasing/suppliers/${s.id}`);
}
</script>

<template>
    <Head title="Daftar Supplier" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Supplier</h1>
                <p class="mt-1 text-sm text-slate-600">Kelola data pemasok, NPWP, dan termin pembayaran (TOP).</p>
            </div>

            <form
                v-if="canManage"
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-12"
                @submit.prevent="submit"
            >
                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">Kode</label>
                    <input v-model="form.code" type="text" required placeholder="SUP-001" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase" />
                    <p v-if="form.errors.code" class="mt-1 text-xs text-rose-600">{{ form.errors.code }}</p>
                </div>
                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-slate-700">Nama Supplier</label>
                    <input v-model="form.name" type="text" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">Telepon</label>
                    <input v-model="form.phone" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-700">TOP (Hari)</label>
                    <input v-model.number="form.payment_terms_days" type="number" min="0" max="365" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-slate-700">Email</label>
                    <input v-model="form.email" type="email" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="sm:col-span-5">
                    <label class="block text-xs font-medium text-slate-700">Alamat</label>
                    <input v-model="form.address" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="flex items-end gap-2 sm:col-span-3">
                    <button type="submit" :disabled="form.processing" class="flex-1 rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        {{ editingId ? 'Simpan' : '+ Supplier' }}
                    </button>
                    <button v-if="editingId" type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600" @click="resetForm">
                        Batal
                    </button>
                </div>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Kode</th>
                                <th class="px-4 py-3">Nama Supplier</th>
                                <th class="px-4 py-3">Kontak</th>
                                <th class="px-4 py-3">Termin</th>
                                <th class="px-4 py-3">PO</th>
                                <th class="px-4 py-3">Status</th>
                                <th v-if="canManage" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="s in suppliers" :key="s.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono font-medium text-slate-900">{{ s.code }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ s.name }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ s.phone || '-' }} · {{ s.email || '-' }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ s.payment_terms_days }} hari</td>
                                <td class="px-4 py-3 text-slate-600">{{ s.purchase_orders_count }}</td>
                                <td class="px-4 py-3">
                                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-medium', s.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700']">
                                        {{ s.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td v-if="canManage" class="px-4 py-3 text-right">
                                    <div class="inline-flex gap-3">
                                        <button type="button" class="font-medium text-slate-700 hover:underline" @click="startEdit(s)">Edit</button>
                                        <button type="button" class="font-medium text-rose-600 hover:underline" @click="removeSupplier(s)">Hapus</button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="suppliers.length === 0">
                                <td :colspan="canManage ? 7 : 6" class="px-5 py-8 text-center text-slate-500">Belum ada supplier.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
