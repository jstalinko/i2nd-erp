<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    branch: {
        type: Object,
        default: null,
    },
    hasDocuments: {
        type: Boolean,
        default: false,
    },
});

const isEdit = computed(() => props.branch !== null);

const form = useForm({
    code: props.branch?.code ?? '',
    name: props.branch?.name ?? '',
    address: props.branch?.address ?? '',
    city: props.branch?.city ?? '',
    province: props.branch?.province ?? '',
    postal_code: props.branch?.postal_code ?? '',
    phone: props.branch?.phone ?? '',
    is_active: props.branch?.is_active ?? true,
});

function submit() {
    if (isEdit.value) {
        form.put(`/branches/${props.branch.id}`);
    } else {
        form.post('/branches');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Edit Cabang ${branch.code}` : 'Tambah Cabang'" />

    <AppLayout>
        <div class="mx-auto max-w-3xl space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">
                        {{ isEdit ? `Edit Cabang — ${branch.name}` : 'Tambah Cabang Baru' }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kode cabang harus unik dalam perusahaan (huruf besar, angka, tanda hubung/garis bawah).
                    </p>
                </div>
                <Link
                    :href="isEdit ? `/branches/${branch.id}` : '/branches'"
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
                        <label for="code" class="block text-sm font-medium text-slate-700">Kode Cabang</label>
                        <input
                            id="code"
                            v-model="form.code"
                            type="text"
                            required
                            :readonly="isEdit && hasDocuments"
                            placeholder="Contoh: JKT-01"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase read-only:bg-slate-100"
                        />
                        <p v-if="isEdit && hasDocuments" class="mt-1 text-xs text-amber-700">
                            Kode dikunci karena cabang sudah memiliki dokumen.
                        </p>
                        <p v-if="form.errors.code" class="mt-1 text-xs text-rose-600">{{ form.errors.code }}</p>
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Nama Cabang</label>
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
                    <label for="address" class="block text-sm font-medium text-slate-700">Alamat</label>
                    <textarea
                        id="address"
                        v-model="form.address"
                        rows="3"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.address" class="mt-1 text-xs text-rose-600">{{ form.errors.address }}</p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="city" class="block text-sm font-medium text-slate-700">Kota</label>
                        <input
                            id="city"
                            v-model="form.city"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.city" class="mt-1 text-xs text-rose-600">{{ form.errors.city }}</p>
                    </div>

                    <div>
                        <label for="province" class="block text-sm font-medium text-slate-700">Provinsi</label>
                        <input
                            id="province"
                            v-model="form.province"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.province" class="mt-1 text-xs text-rose-600">{{ form.errors.province }}</p>
                    </div>

                    <div>
                        <label for="postal_code" class="block text-sm font-medium text-slate-700">Kode Pos</label>
                        <input
                            id="postal_code"
                            v-model="form.postal_code"
                            type="text"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.postal_code" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.postal_code }}
                        </p>
                    </div>
                </div>

                <div>
                    <label for="phone" class="block text-sm font-medium text-slate-700">Telepon (Opsional)</label>
                    <input
                        id="phone"
                        v-model="form.phone"
                        type="text"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:max-w-xs"
                    />
                    <p v-if="form.errors.phone" class="mt-1 text-xs text-rose-600">{{ form.errors.phone }}</p>
                </div>

                <div class="flex items-center justify-between border-t border-slate-200 pt-4">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" />
                        Cabang aktif
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Menyimpan...' : isEdit ? 'Simpan Perubahan' : 'Buat Cabang' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
