<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    warehouse: {
        type: Object,
        default: null,
    },
    branches: {
        type: Array,
        required: true,
    },
    warehouseTypes: {
        type: Array,
        required: true,
    },
    defaultBranchId: {
        type: Number,
        default: null,
    },
    hasTransactions: {
        type: Boolean,
        default: false,
    },
});

const isEdit = computed(() => props.warehouse !== null);

const form = useForm({
    branch_id: props.warehouse?.branch_id ?? props.defaultBranchId ?? (props.branches[0]?.id ?? ''),
    code: props.warehouse?.code ?? '',
    name: props.warehouse?.name ?? '',
    type: props.warehouse?.type ?? 'STORE',
    address: props.warehouse?.address ?? '',
    is_active: props.warehouse?.is_active ?? true,
});

function submit() {
    if (isEdit.value) {
        form.put(`/warehouses/${props.warehouse.id}`);
    } else {
        form.post('/warehouses');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Edit Gudang ${warehouse.code}` : 'Tambah Gudang'" />

    <AppLayout>
        <div class="mx-auto max-w-3xl space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">
                        {{ isEdit ? `Edit Gudang — ${warehouse.name}` : 'Tambah Gudang Baru' }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Setiap gudang harus terhubung ke satu cabang dan memiliki kode unik dalam cabang tersebut.
                    </p>
                </div>
                <Link
                    :href="isEdit ? `/warehouses/${warehouse.id}` : '/warehouses'"
                    class="text-sm font-medium text-slate-600 hover:text-slate-900"
                >
                    ← Kembali
                </Link>
            </div>

            <form
                class="space-y-5 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">Cabang</label>
                        <select
                            id="branch_id"
                            v-model="form.branch_id"
                            required
                            :disabled="isEdit && hasTransactions"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                        >
                            <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                                {{ branch.code }} — {{ branch.name }} {{ branch.is_active ? '' : '(Nonaktif)' }}
                            </option>
                        </select>
                        <p v-if="isEdit && hasTransactions" class="mt-1 text-xs text-amber-700">
                            Cabang tidak dapat diubah karena gudang sudah memiliki transaksi.
                        </p>
                        <p v-if="form.errors.branch_id" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.branch_id }}
                        </p>
                    </div>

                    <div>
                        <label for="type" class="block text-sm font-medium text-slate-700">Tipe Gudang</label>
                        <select
                            id="type"
                            v-model="form.type"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option v-for="t in warehouseTypes" :key="t.value" :value="t.value">
                                {{ t.label }} ({{ t.value }})
                            </option>
                        </select>
                        <p v-if="form.errors.type" class="mt-1 text-xs text-rose-600">{{ form.errors.type }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="code" class="block text-sm font-medium text-slate-700">Kode Gudang</label>
                        <input
                            id="code"
                            v-model="form.code"
                            type="text"
                            required
                            :readonly="isEdit && hasTransactions"
                            placeholder="Contoh: STORE-01"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase read-only:bg-slate-100"
                        />
                        <p v-if="form.errors.code" class="mt-1 text-xs text-rose-600">{{ form.errors.code }}</p>
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Nama Gudang</label>
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                    </div>
                </div>

                <div>
                    <label for="address" class="block text-sm font-medium text-slate-700">
                        Alamat / Lokasi Spesifik (Opsional)
                    </label>
                    <textarea
                        id="address"
                        v-model="form.address"
                        rows="3"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.address" class="mt-1 text-xs text-rose-600">{{ form.errors.address }}</p>
                </div>

                <div class="flex items-center justify-between border-t border-slate-200 pt-4">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" />
                        Gudang aktif
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Menyimpan...' : isEdit ? 'Simpan Perubahan' : 'Buat Gudang' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
