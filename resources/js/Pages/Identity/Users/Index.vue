<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';
import { toWhatsAppUrl } from '../../../utils/whatsapp';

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
                                <th class="px-5 py-3">No Hp</th>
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
                                </td>
                                <td class="whitespace-nowrap px-5 py-3">
                                    <a
                                        v-if="toWhatsAppUrl(u.phone)"
                                        :href="toWhatsAppUrl(u.phone)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        :title="`Hubungi ${u.name} via WhatsApp`"
                                        class="inline-flex items-center gap-1.5 font-medium text-emerald-700 hover:text-emerald-800 hover:underline"
                                    >
                                        <svg
                                            xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 24 24"
                                            fill="currentColor"
                                            class="h-4 w-4 shrink-0"
                                            aria-hidden="true"
                                        >
                                            <path
                                                d="M20.52 3.48A11.86 11.86 0 0 0 12.06 0C5.5 0 .16 5.34.16 11.9c0 2.1.55 4.15 1.59 5.96L0 24l6.31-1.65a11.86 11.86 0 0 0 5.75 1.47h.01c6.56 0 11.9-5.34 11.9-11.9 0-3.18-1.24-6.17-3.45-8.44ZM12.07 21.8h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.87 9.87 0 0 1-1.52-5.27c0-5.46 4.44-9.9 9.91-9.9 2.65 0 5.13 1.03 7 2.9a9.84 9.84 0 0 1 2.9 7c0 5.46-4.44 9.9-9.91 9.9Zm5.43-7.42c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.39-1.47-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35Z"
                                            />
                                        </svg>
                                        <span>{{ u.phone }}</span>
                                    </a>
                                    <span v-else-if="u.phone" class="text-xs text-slate-600">{{ u.phone }}</span>
                                    <span v-else class="text-xs text-slate-400">-</span>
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
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">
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
