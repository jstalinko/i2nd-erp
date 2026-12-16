<script setup>
import { Head, Link } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Beranda" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-slate-50 px-4">
        <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                ERP Retail Multi-Cabang
            </div>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">i2ndstore ERP System</h1>
            <p class="mt-2 text-sm text-slate-600">
                Fondasi operasional perusahaan, cabang, gudang, dan penomoran dokumen terintegrasi.
            </p>

            <div class="mt-6 flex flex-wrap gap-3">
                <Link
                    href="/login"
                    class="inline-flex items-center justify-center rounded-lg bg-slate-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-slate-800"
                >
                    Masuk ke Aplikasi
                </Link>
                <a
                    href="/health"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    Cek Kesehatan Sistem
                </a>
            </div>
        </div>
    </div>
</template>
