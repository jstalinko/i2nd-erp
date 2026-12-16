<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    role: {
        type: Object,
        default: null,
    },
    permissionGroups: {
        type: Array,
        required: true,
    },
});

const isEdit = computed(() => props.role !== null);

const form = useForm({
    code: props.role?.code ?? '',
    name: props.role?.name ?? '',
    description: props.role?.description ?? '',
    is_global: props.role?.is_global ?? false,
    permission_ids: props.role?.permission_ids ? [...props.role.permission_ids] : [],
});

function toggleGroup(group) {
    const groupIds = group.permissions.map((p) => p.id);
    const allSelected = groupIds.every((id) => form.permission_ids.includes(id));

    if (allSelected) {
        form.permission_ids = form.permission_ids.filter((id) => !groupIds.includes(id));
    } else {
        form.permission_ids = Array.from(new Set([...form.permission_ids, ...groupIds]));
    }
}

function submit() {
    if (isEdit.value) {
        form.put(`/roles/${props.role.id}`);
    } else {
        form.post('/roles');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Edit Role ${role.code}` : 'Tambah Role'" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">
                        {{ isEdit ? `Edit Role — ${role.name}` : 'Tambah Role Baru' }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Pilih permission yang diizinkan untuk role ini.
                    </p>
                </div>
                <Link href="/roles" class="text-sm font-medium text-slate-600 hover:text-slate-900">
                    ← Kembali
                </Link>
            </div>

            <form
                class="space-y-6 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="code" class="block text-sm font-medium text-slate-700">Kode Role</label>
                        <input
                            id="code"
                            v-model="form.code"
                            type="text"
                            required
                            :readonly="isEdit && role.is_system"
                            placeholder="Contoh: AREA_MANAGER"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase read-only:bg-slate-100"
                        />
                        <p v-if="form.errors.code" class="mt-1 text-xs text-rose-600">{{ form.errors.code }}</p>
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Nama Role</label>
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
                    <label for="description" class="block text-sm font-medium text-slate-700">Deskripsi</label>
                    <input
                        id="description"
                        v-model="form.description"
                        type="text"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-sm">
                    <input v-model="form.is_global" type="checkbox" class="mt-0.5 rounded border-slate-300" />
                    <span>
                        <span class="font-medium text-slate-900">Global Scope (Seluruh Cabang Perusahaan)</span>
                        <span class="block text-xs text-slate-600">
                            Aktifkan hanya untuk role tingkat pusat seperti Owner, Super Admin, Finance pusat, atau Auditor.
                        </span>
                    </span>
                </label>

                <div class="space-y-4">
                    <div class="text-sm font-semibold text-slate-900">Matriks Permission</div>
                    <p v-if="form.errors.permission_ids" class="text-xs text-rose-600">
                        {{ form.errors.permission_ids }}
                    </p>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div
                            v-for="group in permissionGroups"
                            :key="group.module"
                            class="rounded-lg border border-slate-200 p-4"
                        >
                            <div class="mb-3 flex items-center justify-between border-b border-slate-100 pb-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-700">
                                    {{ group.module }}
                                </span>
                                <button
                                    type="button"
                                    class="text-xs font-medium text-slate-600 hover:text-slate-900 hover:underline"
                                    @click="toggleGroup(group)"
                                >
                                    Pilih / Hapus Semua
                                </button>
                            </div>
                            <div class="space-y-2">
                                <label
                                    v-for="perm in group.permissions"
                                    :key="perm.id"
                                    class="flex items-start gap-2 text-sm text-slate-700"
                                >
                                    <input
                                        v-model="form.permission_ids"
                                        type="checkbox"
                                        :value="perm.id"
                                        class="mt-0.5 rounded border-slate-300"
                                    />
                                    <span>
                                        <span class="block font-medium text-slate-900">{{ perm.name }}</span>
                                        <span class="font-mono text-xs text-slate-500">{{ perm.code }}</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end border-t border-slate-200 pt-4">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Menyimpan...' : isEdit ? 'Simpan Perubahan' : 'Buat Role' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
