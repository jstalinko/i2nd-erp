<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    branch: {
        type: Object,
        required: true,
    },
    canUpdate: {
        type: Boolean,
        required: true,
    },
    canCreateWarehouse: {
        type: Boolean,
        required: true,
    },
});

function toggleStatus() {
    router.patch(`/branches/${props.branch.id}/status`, {
        is_active: !props.branch.is_active,
    });
}
</script>

<template>
    <Head :title="`Cabang ${branch.code}`" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-slate-900 px-2 py-0.5 font-mono text-xs font-semibold text-white">
                            {{ branch.code }}
                        </span>
                        <span
                            :class="[
                                'rounded-full px-2.5 py-0.5 text-xs font-medium',
                                branch.is_active
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-slate-200 text-slate-700',
                            ]"
                        >
                            {{ branch.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ branch.name }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ branch.address }} — {{ branch.city }}, {{ branch.province }}
                        <span v-if="branch.postal_code">({{ branch.postal_code }})</span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        href="/branches"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        ← Daftar Cabang
                    </Link>
                    <Link
                        v-if="canUpdate"
                        :href="`/branches/${branch.id}/edit`"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Edit
                    </Link>
                    <button
                        v-if="canUpdate"
                        type="button"
                        class="rounded-lg bg-slate-900 px-3.5 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        @click="toggleStatus"
                    >
                        {{ branch.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                    </button>
                </div>
            </div>

            <div
                v-if="!branch.is_active"
                class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                Cabang ini berstatus nonaktif. Histori tetap dapat dibaca, tetapi tidak dapat dipakai untuk transaksi baru.
            </div>

            <!-- Info summary -->
            <div class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Telepon</div>
                    <div class="mt-1 text-sm font-medium text-slate-900">{{ branch.phone || '-' }}</div>
                </div>
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Jam Kerja & Radius</div>
                    <div class="mt-1 text-sm font-medium text-slate-900 font-mono">
                        {{ branch.work_start_time || '09:00' }} – {{ branch.work_end_time || '17:00' }}
                    </div>
                    <div class="text-xs text-slate-500">
                        Radius maks. {{ branch.attendance_radius_meters ?? 100 }} m
                    </div>
                </div>
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Lokasi / Google Maps</div>
                    <div class="mt-1 space-y-0.5 text-sm">
                        <a
                            v-if="branch.resolved_google_maps_url"
                            :href="branch.resolved_google_maps_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-block font-medium text-blue-700 hover:text-blue-900 hover:underline"
                        >
                            Buka Google Maps ↗
                        </a>
                        <div
                            v-if="branch.latitude !== null && branch.longitude !== null"
                            class="font-mono text-xs text-slate-600"
                        >
                            {{ branch.latitude }}, {{ branch.longitude }}
                        </div>
                        <div
                            v-if="!branch.resolved_google_maps_url && (branch.latitude === null || branch.longitude === null)"
                            class="font-medium text-slate-900"
                        >
                            -
                        </div>
                    </div>
                </div>
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Total Gudang</div>
                    <div class="mt-1 text-sm font-medium text-slate-900">{{ branch.warehouses.length }}</div>
                </div>
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Status Dokumen</div>
                    <div class="mt-1 text-sm font-medium text-slate-900">
                        {{ branch.has_documents ? 'Sudah digunakan dokumen (kode terkunci)' : 'Belum memiliki dokumen' }}
                    </div>
                </div>
            </div>

            <!-- Warehouses under this branch -->
            <div class="rounded-xl border border-slate-200 bg-white">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-900">Gudang pada Cabang Ini</h2>
                    <Link
                        v-if="canCreateWarehouse && branch.is_active"
                        :href="`/warehouses/create?branch_id=${branch.id}`"
                        class="rounded-lg bg-slate-900 px-3.5 py-1.5 text-xs font-medium text-white hover:bg-slate-800"
                    >
                        + Tambah Gudang
                    </Link>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Kode</th>
                                <th class="px-5 py-3">Nama Gudang</th>
                                <th class="px-5 py-3">Tipe</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="wh in branch.warehouses" :key="wh.id" class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono font-medium text-slate-900">{{ wh.code }}</td>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ wh.name }}</td>
                                <td class="px-5 py-3 text-slate-600">
                                    {{ wh.type_label }} <span class="font-mono text-xs text-slate-400">({{ wh.type }})</span>
                                </td>
                                <td class="px-5 py-3">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            wh.is_active
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-slate-200 text-slate-700',
                                        ]"
                                    >
                                        {{ wh.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <Link
                                        :href="`/warehouses/${wh.id}`"
                                        class="font-medium text-slate-700 hover:text-slate-900 hover:underline"
                                    >
                                        Detail
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="branch.warehouses.length === 0">
                                <td colspan="5" class="px-5 py-6 text-center text-slate-500">
                                    Belum ada gudang pada cabang ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
