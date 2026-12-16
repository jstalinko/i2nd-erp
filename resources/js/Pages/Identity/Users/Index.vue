<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    users: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? 'all',
});

function applyFilters() {
    router.get('/users', filterForm, {
        preserveState: true,
        replace: true,
    });
}
</script>

<template>
    <Head title="Manajemen Pengguna" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Pengguna & Akses Cabang</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kelola akun karyawan, role, dan assignment cabang/gudang.
                    </p>
                </div>

                <Link
                    href="/users/create"
                    class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Tambah Pengguna
                </Link>
            </div>

            <form
                class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterForm.search"
                    type="text"
                    placeholder="Cari nama, username, email, telepon..."
                    class="min-w-[220px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <select
                    v-model="filterForm.status"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                    @change="applyFilters"
                >
                    <option value="all">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
                <button
                    type="submit"
                    class="rounded-lg border border-slate-300 bg-slate-50 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                >
                    Filter
                </button>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Pengguna</th>
                                <th class="px-5 py-3">Role Global</th>
                                <th class="px-5 py-3">Assignment Cabang</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="u in users.data" :key="u.id" class="hover:bg-slate-50">
                                <td class="px-5 py-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-medium text-slate-900">{{ u.name }}</span>
                                        <span
                                            v-if="u.username"
                                            class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-600"
                                        >
                                            @{{ u.username }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-slate-500">{{ u.email }}</div>
                                    <div v-if="u.phone" class="text-xs text-slate-400">{{ u.phone }}</div>
                                </td>
                                <td class="px-5 py-3">
                                    <span
                                        v-if="u.global_role"
                                        class="inline-flex rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-800"
                                    >
                                        {{ u.global_role.code }}
                                    </span>
                                    <span v-else class="text-xs text-slate-400">-</span>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex flex-wrap gap-1.5">
                                        <span
                                            v-for="acc in u.branch_accesses"
                                            :key="acc.id"
                                            class="inline-flex items-center rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700"
                                        >
                                            {{ acc.branch_code }}
                                            <template v-if="acc.role_code"> ({{ acc.role_code }})</template>
                                            <template v-if="acc.warehouse_code"> · {{ acc.warehouse_code }}</template>
                                        </span>
                                        <span
                                            v-if="u.branch_accesses.length === 0"
                                            class="text-xs text-slate-400"
                                        >
                                            Tidak ada
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            u.is_active
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-rose-100 text-rose-800',
                                        ]"
                                    >
                                        {{ u.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <Link
                                        :href="`/users/${u.id}/edit`"
                                        class="font-medium text-slate-700 hover:text-slate-900 hover:underline"
                                    >
                                        Edit
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="users.data.length === 0">
                                <td colspan="5" class="px-5 py-8 text-center text-slate-500">
                                    Tidak ada pengguna ditemukan.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
