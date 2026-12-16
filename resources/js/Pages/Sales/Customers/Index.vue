<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    customers: { type: Array, required: true },
    filters: { type: Object, required: true },
    canManage: { type: Boolean, required: true },
});

const search = ref(props.filters.search ?? '');
const editingId = ref(null);

const form = useForm({
    customer_code: '',
    name: '',
    phone: '',
    email: '',
    address: '',
    is_active: true,
});

function applySearch() {
    router.get('/sales/customers', { search: search.value }, { preserveState: true, replace: true });
}

function startEdit(c) {
    editingId.value = c.id;
    form.customer_code = c.customer_code ?? '';
    form.name = c.name;
    form.phone = c.phone ?? '';
    form.email = c.email ?? '';
    form.address = c.address ?? '';
    form.is_active = c.is_active;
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
        form.put(`/sales/customers/${editingId.value}`, { onSuccess: () => resetForm() });
    } else {
        form.post('/sales/customers', { onSuccess: () => resetForm() });
    }
}
</script>

<template>
    <Head title="Pelanggan" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Pelanggan</h1>
                    <p class="mt-1 text-sm text-slate-600">Kelola master data pelanggan untuk penjualan POS, garansi, dan piutang.</p>
                </div>
                <form class="flex gap-2" @submit.prevent="applySearch">
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari nama / HP / kode..."
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white">Cari</button>
                </form>
            </div>

            <form
                v-if="canManage"
                class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-12"
                @submit.prevent="submit"
            >
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-700">Kode (Opsional)</label>
                    <input v-model="form.customer_code" type="text" placeholder="CUST-001" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase" />
                    <p v-if="form.errors.customer_code" class="mt-1 text-xs text-rose-600">{{ form.errors.customer_code }}</p>
                </div>
                <div class="sm:col-span-4">
                    <label class="block text-xs font-medium text-slate-700">Nama Pelanggan</label>
                    <input v-model="form.name" type="text" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                </div>
                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">No. HP</label>
                    <input v-model="form.phone" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="sm:col-span-3">
                    <label class="block text-xs font-medium text-slate-700">Email</label>
                    <input v-model="form.email" type="email" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="sm:col-span-8">
                    <label class="block text-xs font-medium text-slate-700">Alamat</label>
                    <input v-model="form.address" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="flex items-end gap-2 sm:col-span-4">
                    <label v-if="editingId" class="flex items-center gap-1.5 pb-2 text-xs text-slate-700">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" />
                        <span>Aktif</span>
                    </label>
                    <button type="submit" :disabled="form.processing" class="flex-1 rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        {{ editingId ? 'Simpan' : '+ Pelanggan' }}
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
                                <th class="px-4 py-3">Nama</th>
                                <th class="px-4 py-3">Kontak</th>
                                <th class="px-4 py-3">Alamat</th>
                                <th class="px-4 py-3">Transaksi</th>
                                <th class="px-4 py-3">Status</th>
                                <th v-if="canManage" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="c in customers" :key="c.id" class="hover:bg-slate-50">
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ c.customer_code || '-' }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ c.name }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ c.phone || '-' }} · {{ c.email || '-' }}</td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ c.address || '-' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ c.sales_count }}</td>
                                <td class="px-4 py-3">
                                    <span :class="['rounded-full px-2.5 py-0.5 text-xs font-medium', c.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700']">
                                        {{ c.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td v-if="canManage" class="px-4 py-3 text-right">
                                    <button type="button" class="font-medium text-slate-700 hover:underline" @click="startEdit(c)">Edit</button>
                                </td>
                            </tr>
                            <tr v-if="customers.length === 0">
                                <td :colspan="canManage ? 7 : 6" class="px-5 py-8 text-center text-slate-500">Belum ada data pelanggan.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
