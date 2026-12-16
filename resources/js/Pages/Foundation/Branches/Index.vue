<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    branches: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
    canCreate: {
        type: Boolean,
        required: true,
    },
    canExport: {
        type: Boolean,
        default: false,
    },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? 'all',
});

function applyFilters() {
    router.get('/branches', filterForm, {
        preserveState: true,
        replace: true,
    });
}
</script>

<template>
    <Head title="Daftar Cabang" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Cabang</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Daftar cabang yang berada dalam ruang lingkup akses Anda.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <a
                        v-if="canExport"
                        href="/branches/export"
                        class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Export CSV
                    </a>
                    <Link
                        v-if="canCreate"
                        href="/branches/create"
                        class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        + Tambah Cabang
                    </Link>
                </div>
            </div>

            <!-- Filter bar -->
            <form
                class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4"
                @submit.prevent="applyFilters"
            >
                <input
                    v-model="filterForm.search"
                    type="text"
                    placeholder="Cari kode, nama, kota, provinsi..."
                    class="min-w-[220px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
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

            <!-- Table -->
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Kode</th>
                                <th class="px-5 py-3">Nama Cabang</th>
                                <th class="px-5 py-3">Kota / Provinsi</th>
                                <th class="px-5 py-3">Telepon</th>
                                <th class="px-5 py-3">Gudang</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="branch in branches.data" :key="branch.id" class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono font-medium text-slate-900">
                                    {{ branch.code }}
                                </td>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ branch.name }}</td>
                                <td class="px-5 py-3 text-slate-600">
                                    {{ branch.city }}, {{ branch.province }}
                                </td>
                                <td class="px-5 py-3 text-slate-600">{{ branch.phone || '-' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ branch.warehouses_count }}</td>
                                <td class="px-5 py-3">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            branch.is_active
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-slate-200 text-slate-700',
                                        ]"
                                    >
                                        {{ branch.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <Link
                                        :href="`/branches/${branch.id}`"
                                        class="font-medium text-slate-700 hover:text-slate-900 hover:underline"
                                    >
                                        Detail
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="branches.data.length === 0">
                                <td colspan="7" class="px-5 py-8 text-center text-slate-500">
                                    Tidak ada cabang ditemukan.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div
                    v-if="branches.links && branches.links.length > 3"
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-5 py-3 text-xs text-slate-600"
                >
                    <div>Menampilkan {{ branches.from || 0 }}–{{ branches.to || 0 }} dari {{ branches.total }}</div>
                    <div class="flex flex-wrap gap-1">
                        <template v-for="(link, idx) in branches.links" :key="idx">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                :class="[
                                    'rounded border px-2.5 py-1',
                                    link.active
                                        ? 'border-slate-900 bg-slate-900 text-white'
                                        : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
                                ]"
                                v-html="link.label"
                            />
                            <span
                                v-else
                                class="rounded border border-slate-100 px-2.5 py-1 text-slate-400"
                                v-html="link.label"
                            />
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
