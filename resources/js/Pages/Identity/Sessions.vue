<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    sessions: {
        type: Array,
        required: true,
    },
    lastLoginAt: {
        type: String,
        default: null,
    },
});

const form = useForm({
    password: '',
});

function logoutOthers() {
    form.post('/account/sessions/logout-others', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Sesi & Keamanan" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Sesi Aktif & Keamanan</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Pantau sesi perangkat yang sedang masuk dan akhiri sesi pada perangkat lain bila diperlukan.
                </p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-900">Daftar Sesi Aktif</h2>
                    <p v-if="lastLoginAt" class="mt-0.5 text-xs text-slate-500">
                        Login terakhir (UTC): {{ lastLoginAt }}
                    </p>
                </div>

                <div class="divide-y divide-slate-100">
                    <div
                        v-for="session in sessions"
                        :key="session.id"
                        class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 font-medium text-slate-900">
                                <span>IP: {{ session.ip_address || '-' }}</span>
                                <span
                                    v-if="session.is_current"
                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                                >
                                    Perangkat Ini
                                </span>
                            </div>
                            <div class="mt-0.5 truncate text-xs text-slate-500">
                                {{ session.user_agent || 'User agent tidak tersedia' }}
                            </div>
                        </div>
                        <div class="text-xs text-slate-500">Aktivitas (UTC): {{ session.last_active_at }}</div>
                    </div>
                </div>
            </div>

            <form
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="logoutOthers"
            >
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Keluar dari Semua Perangkat Lain</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Masukkan password Anda saat ini untuk mengakhiri seluruh sesi lain.
                    </p>
                </div>

                <div class="max-w-sm">
                    <label for="password" class="block text-sm font-medium text-slate-700">Password Saat Ini</label>
                    <input
                        id="password"
                        v-model="form.password"
                        type="password"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-rose-600">{{ form.errors.password }}</p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                >
                    {{ form.processing ? 'Memproses...' : 'Akhiri Sesi Perangkat Lain' }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
