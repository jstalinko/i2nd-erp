<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    warehouse: {
        type: Object,
        required: true,
    },
    canUpdate: {
        type: Boolean,
        required: true,
    },
});

function toggleStatus() {
    router.patch(`/warehouses/${props.warehouse.id}/status`, {
        is_active: !props.warehouse.is_active,
    });
}
</script>

<template>
    <Head :title="`Gudang ${warehouse.code}`" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="rounded bg-slate-900 px-2 py-0.5 font-mono text-xs font-semibold text-white">
                            {{ warehouse.code }}
                        </span>
                        <span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                            {{ warehouse.type_label }} ({{ warehouse.type }})
                        </span>
                        <span
                            :class="[
                                'rounded-full px-2.5 py-0.5 text-xs font-medium',
                                warehouse.is_active
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-slate-200 text-slate-700',
                            ]"
                        >
                            {{ warehouse.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ warehouse.name }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ warehouse.address || 'Mengikuti alamat cabang.' }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        href="/warehouses"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        ← Daftar Gudang
                    </Link>
                    <Link
                        v-if="canUpdate"
                        :href="`/warehouses/${warehouse.id}/edit`"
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
                        {{ warehouse.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                    </button>
                </div>
            </div>

            <div
                v-if="!warehouse.is_active"
                class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                Gudang ini berstatus nonaktif dan tidak dapat digunakan untuk transaksi baru.
            </div>

            <div class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-6 sm:grid-cols-2">
                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Cabang Pemilik</div>
                    <div v-if="warehouse.branch" class="mt-1 text-sm font-medium text-slate-900">
                        <Link :href="`/branches/${warehouse.branch.id}`" class="hover:underline">
                            {{ warehouse.branch.code }} — {{ warehouse.branch.name }}
                        </Link>
                        <div class="text-xs text-slate-500">
                            {{ warehouse.branch.city }}, {{ warehouse.branch.province }}
                        </div>
                    </div>
                </div>

                <div>
                    <div class="text-xs font-medium uppercase text-slate-500">Status Transaksi</div>
                    <div class="mt-1 text-sm font-medium text-slate-900">
                        {{
                            warehouse.has_transactions
                                ? 'Sudah memiliki transaksi (cabang & kode terkunci)'
                                : 'Belum memiliki transaksi'
                        }}
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
