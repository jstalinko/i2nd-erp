<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success ?? null);

const form = useForm({
    email: '',
});

function submit() {
    form.post('/forgot-password');
}
</script>

<template>
    <Head title="Lupa Password" />

    <div class="flex min-h-screen items-center justify-center bg-slate-50 px-4">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
            <h1 class="text-xl font-bold text-slate-900">Reset Password</h1>
            <p class="mt-1 text-sm text-slate-600">
                Masukkan email akun Anda untuk menerima tautan reset password.
            </p>

            <div
                v-if="flashSuccess"
                class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-800"
            >
                {{ flashSuccess }}
            </div>

            <form class="mt-6 space-y-4" @submit.prevent="submit">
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

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                >
                    {{ form.processing ? 'Mengirim...' : 'Kirim Tautan Reset' }}
                </button>
            </form>

            <div class="mt-4 text-center">
                <Link href="/login" class="text-xs font-medium text-slate-600 hover:text-slate-900 hover:underline">
                    ← Kembali ke halaman masuk
                </Link>
            </div>
        </div>
    </div>
</template>
