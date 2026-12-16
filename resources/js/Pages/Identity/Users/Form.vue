<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    targetUser: {
        type: Object,
        default: null,
    },
    roles: {
        type: Array,
        required: true,
    },
    globalRoles: {
        type: Array,
        required: true,
    },
    branches: {
        type: Array,
        required: true,
    },
});

const isEdit = computed(() => props.targetUser !== null);

const form = useForm({
    name: props.targetUser?.name ?? '',
    email: props.targetUser?.email ?? '',
    username: props.targetUser?.username ?? '',
    phone: props.targetUser?.phone ?? '',
    password: '',
    password_confirmation: '',
    is_active: props.targetUser?.is_active ?? true,
    global_role_id: props.targetUser?.global_role_id ?? '',
    branch_accesses: props.targetUser?.branch_accesses
        ? props.targetUser.branch_accesses.map((item) => ({
              branch_id: item.branch_id,
              role_id: item.role_id ?? '',
              warehouse_id: item.warehouse_id ?? '',
              is_default: item.is_default,
              is_active: item.is_active,
          }))
        : [],
});

function warehousesForBranch(branchId) {
    const branch = props.branches.find((b) => Number(b.id) === Number(branchId));
    return branch ? branch.warehouses : [];
}

function addBranchAccess() {
    form.branch_accesses.push({
        branch_id: props.branches[0]?.id ?? '',
        role_id: props.roles.find((r) => !r.is_global)?.id ?? props.roles[0]?.id ?? '',
        warehouse_id: '',
        is_default: form.branch_accesses.length === 0,
        is_active: true,
    });
}

function removeBranchAccess(index) {
    form.branch_accesses.splice(index, 1);
}

function onBranchChanged(row) {
    row.warehouse_id = '';
}

function submit() {
    const payload = {
        ...form.data(),
        global_role_id: form.global_role_id === '' ? null : Number(form.global_role_id),
        branch_accesses: form.branch_accesses.map((row) => ({
            branch_id: Number(row.branch_id),
            role_id: Number(row.role_id),
            warehouse_id: row.warehouse_id === '' || row.warehouse_id === null ? null : Number(row.warehouse_id),
            is_default: Boolean(row.is_default),
            is_active: Boolean(row.is_active),
        })),
    };

    if (isEdit.value) {
        form.transform(() => payload).put(`/users/${props.targetUser.id}`);
    } else {
        form.transform(() => payload).post('/users');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Edit Pengguna ${targetUser.name}` : 'Tambah Pengguna'" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">
                        {{ isEdit ? `Edit Pengguna — ${targetUser.name}` : 'Tambah Pengguna Baru' }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Tetapkan role global (jika perlu) dan/atau assignment cabang serta gudang.
                    </p>
                </div>
                <Link href="/users" class="text-sm font-medium text-slate-600 hover:text-slate-900">
                    ← Kembali
                </Link>
            </div>

            <form
                class="space-y-6 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Nama Lengkap</label>
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.email" class="mt-1 text-xs text-rose-600">{{ form.errors.email }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="username" class="block text-sm font-medium text-slate-700">
                            Username (Opsional)
                        </label>
                        <div class="mt-1 flex rounded-lg border border-slate-300 focus-within:border-slate-500">
                            <span class="inline-flex items-center rounded-l-lg border-r border-slate-200 bg-slate-50 px-3 text-sm text-slate-500">
                                @
                            </span>
                            <input
                                id="username"
                                v-model="form.username"
                                type="text"
                                placeholder="contoh: kasir.cb01"
                                class="block w-full rounded-r-lg border-0 px-3 py-2 text-sm focus:outline-none"
                            />
                        </div>
                        <p v-if="form.errors.username" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.username }}
                        </p>
                        <p v-else class="mt-1 text-xs text-slate-500">
                            Huruf kecil, angka, titik (.), garis bawah (_), atau tanda hubung (-).
                        </p>
                    </div>

                    <div>
                        <label for="phone" class="block text-sm font-medium text-slate-700">Telepon (Opsional)</label>
                        <input
                            id="phone"
                            v-model="form.phone"
                            type="text"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.phone" class="mt-1 text-xs text-rose-600">{{ form.errors.phone }}</p>
                    </div>
                </div>

                <div>
                    <label for="global_role_id" class="block text-sm font-medium text-slate-700">
                        Role Global (Opsional)
                    </label>
                    <select
                        id="global_role_id"
                        v-model="form.global_role_id"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    >
                        <option value="">Tidak ada (hanya scope cabang di bawah)</option>
                        <option v-for="role in globalRoles" :key="role.id" :value="role.id">
                            {{ role.code }} — {{ role.name }}
                        </option>
                    </select>
                    <p v-if="form.errors.global_role_id" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.global_role_id }}
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700">
                            {{ isEdit ? 'Password Baru (kosongkan jika tidak diubah)' : 'Password' }}
                        </label>
                        <input
                            id="password"
                            v-model="form.password"
                            type="password"
                            :required="!isEdit"
                            autocomplete="new-password"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.password" class="mt-1 text-xs text-rose-600">{{ form.errors.password }}</p>
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">
                            Konfirmasi Password
                        </label>
                        <input
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            type="password"
                            :required="!isEdit || form.password.length > 0"
                            autocomplete="new-password"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <!-- Branch Access Repeater -->
                <div class="space-y-3 border-t border-slate-200 pt-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Assignment Cabang & Gudang</h2>
                            <p class="text-xs text-slate-500">
                                Pilih cabang yang boleh diakses pengguna, role di cabang tersebut, dan gudang opsional.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            @click="addBranchAccess"
                        >
                            + Tambah Cabang
                        </button>
                    </div>

                    <div
                        v-for="(row, idx) in form.branch_accesses"
                        :key="idx"
                        class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 sm:grid-cols-12"
                    >
                        <div class="sm:col-span-4">
                            <label class="block text-xs font-medium text-slate-700">Cabang</label>
                            <select
                                v-model="row.branch_id"
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                                @change="onBranchChanged(row)"
                            >
                                <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                                    {{ branch.code }} — {{ branch.name }}
                                </option>
                            </select>
                            <p
                                v-if="form.errors[`branch_accesses.${idx}.branch_id`]"
                                class="mt-1 text-xs text-rose-600"
                            >
                                {{ form.errors[`branch_accesses.${idx}.branch_id`] }}
                            </p>
                        </div>

                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-700">Role</label>
                            <select
                                v-model="row.role_id"
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                            >
                                <option v-for="role in roles" :key="role.id" :value="role.id">
                                    {{ role.code }} — {{ role.name }}
                                </option>
                            </select>
                            <p
                                v-if="form.errors[`branch_accesses.${idx}.role_id`]"
                                class="mt-1 text-xs text-rose-600"
                            >
                                {{ form.errors[`branch_accesses.${idx}.role_id`] }}
                            </p>
                        </div>

                        <div class="sm:col-span-3">
                            <label class="block text-xs font-medium text-slate-700">Gudang (Opsional)</label>
                            <select
                                v-model="row.warehouse_id"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs"
                            >
                                <option value="">Semua gudang cabang</option>
                                <option
                                    v-for="wh in warehousesForBranch(row.branch_id)"
                                    :key="wh.id"
                                    :value="wh.id"
                                >
                                    {{ wh.code }} — {{ wh.name }}
                                </option>
                            </select>
                            <p
                                v-if="form.errors[`branch_accesses.${idx}.warehouse_id`]"
                                class="mt-1 text-xs text-rose-600"
                            >
                                {{ form.errors[`branch_accesses.${idx}.warehouse_id`] }}
                            </p>
                        </div>

                        <div class="flex items-end justify-between gap-2 sm:col-span-2">
                            <label class="flex items-center gap-1 text-xs text-slate-700">
                                <input v-model="row.is_default" type="checkbox" class="rounded border-slate-300" />
                                Default
                            </label>
                            <button
                                type="button"
                                class="text-xs font-medium text-rose-600 hover:underline"
                                @click="removeBranchAccess(idx)"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-200 pt-4">
                    <div>
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" />
                            Akun aktif
                        </label>
                        <p v-if="form.errors.is_active" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.is_active }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Menyimpan...' : isEdit ? 'Simpan Perubahan' : 'Buat Pengguna' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
