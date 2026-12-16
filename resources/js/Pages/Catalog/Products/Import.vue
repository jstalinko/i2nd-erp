<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    preview: { type: Object, default: null },
    requiredHeaders: { type: Array, required: true },
});

const uploadForm = useForm({
    file: null,
});

const commitForm = useForm({
    preview_token: props.preview?.preview_token ?? '',
    confirmed: false,
});

function onFileChange(event) {
    uploadForm.file = event.target.files?.[0] ?? null;
}

function runPreview() {
    uploadForm.post('/catalog/products/import/preview', {
        forceFormData: true,
    });
}

function runCommit() {
    commitForm.preview_token = props.preview?.preview_token ?? '';
    commitForm.post('/catalog/products/import/commit');
}
</script>

<template>
    <Head title="Import Produk CSV" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Import Katalog Produk (CSV)</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Upload file CSV untuk validasi dan preview terlebih dahulu. Data tidak disimpan sampai Anda mengonfirmasi commit.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <a
                        href="/catalog/products/import/template"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Download Template CSV
                    </a>
                    <Link
                        href="/catalog/products"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        ← Kembali
                    </Link>
                </div>
            </div>

            <!-- Upload Step -->
            <form
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="runPreview"
            >
                <div class="text-sm font-semibold text-slate-900">Langkah 1: Upload & Validasi Preview</div>
                <div class="text-xs text-slate-500">
                    Kolom didukung: <span class="font-mono">{{ requiredHeaders.join(', ') }}</span>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <input
                        type="file"
                        accept=".csv,text/csv"
                        required
                        class="block text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-slate-800 hover:file:bg-slate-200"
                        @change="onFileChange"
                    />
                    <button
                        type="submit"
                        :disabled="uploadForm.processing || !uploadForm.file"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ uploadForm.processing ? 'Memvalidasi...' : 'Validasi & Preview' }}
                    </button>
                </div>
                <p v-if="uploadForm.errors.file" class="text-xs text-rose-600">{{ uploadForm.errors.file }}</p>
            </form>

            <!-- Preview & Confirmation Step -->
            <div v-if="preview" class="space-y-5 rounded-xl border border-slate-200 bg-white p-6">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Langkah 2: Hasil Preview Validasi</h2>
                        <div class="mt-1 flex flex-wrap gap-3 text-xs">
                            <span class="rounded bg-slate-100 px-2.5 py-1 font-medium text-slate-700">
                                Total Baris: {{ preview.summary.total_rows }}
                            </span>
                            <span class="rounded bg-emerald-100 px-2.5 py-1 font-medium text-emerald-800">
                                Valid: {{ preview.summary.valid_rows }}
                            </span>
                            <span class="rounded bg-rose-100 px-2.5 py-1 font-medium text-rose-800">
                                Gagal: {{ preview.summary.failed_rows }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50 text-left font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-2.5">Baris</th>
                                <th class="px-4 py-2.5">Status</th>
                                <th class="px-4 py-2.5">SKU Produk / Varian</th>
                                <th class="px-4 py-2.5">Nama</th>
                                <th class="px-4 py-2.5">Tipe & Unit</th>
                                <th class="px-4 py-2.5">Alasan Gagal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="row in preview.rows"
                                :key="row.row_number"
                                :class="row.status === 'failed' ? 'bg-rose-50/60' : 'bg-white'"
                            >
                                <td class="px-4 py-2.5 font-mono text-slate-700">#{{ row.row_number }}</td>
                                <td class="px-4 py-2.5">
                                    <span
                                        :class="[
                                            'rounded-full px-2 py-0.5 font-medium',
                                            row.status === 'valid'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-rose-100 text-rose-800',
                                        ]"
                                    >
                                        {{ row.status === 'valid' ? 'Valid' : 'Gagal' }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 font-mono text-slate-900">
                                    <div>{{ row.data.product_sku || '-' }}</div>
                                    <div class="text-slate-500">{{ row.data.variant_sku || '-' }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-slate-800">
                                    <div class="font-medium">{{ row.data.product_name || '-' }}</div>
                                    <div class="text-slate-500">{{ row.data.variant_name || '-' }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-slate-600">
                                    {{ row.data.product_type }} · {{ row.data.unit_abbreviation }}
                                </td>
                                <td class="px-4 py-2.5 text-rose-700">
                                    <ul v-if="row.errors.length > 0" class="list-disc space-y-0.5 pl-4">
                                        <li v-for="(err, i) in row.errors" :key="i">{{ err }}</li>
                                    </ul>
                                    <span v-else class="text-emerald-700">Siap diimpor</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <form
                    v-if="preview.summary.valid_rows > 0"
                    class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-4"
                    @submit.prevent="runCommit"
                >
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input v-model="commitForm.confirmed" type="checkbox" required class="rounded border-slate-300" />
                        Saya sudah memeriksa preview dan mengonfirmasi penyimpanan {{ preview.summary.valid_rows }} baris valid.
                    </label>
                    <button
                        type="submit"
                        :disabled="commitForm.processing || !commitForm.confirmed"
                        class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-medium text-white hover:bg-emerald-800 disabled:opacity-60"
                    >
                        {{ commitForm.processing ? 'Menyimpan...' : 'Konfirmasi & Commit Import' }}
                    </button>
                </form>
                <p v-if="commitForm.errors.preview_token" class="text-xs text-rose-600">
                    {{ commitForm.errors.preview_token }}
                </p>
            </div>
        </div>
    </AppLayout>
</template>
