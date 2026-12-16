<script setup>
import { computed, watch } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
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

const page = usePage();
const authUser = computed(() => page.props.auth?.user ?? null);

const profileForm = useForm({
    name: authUser.value?.name ?? '',
    username: authUser.value?.username ?? '',
    phone: authUser.value?.phone ?? '',
});

watch(
    authUser,
    (user) => {
        if (!user) {
            return;
        }
        profileForm.name = user.name ?? '';
        profileForm.username = user.username ?? '';
        profileForm.phone = user.phone ?? '';
    },
    { deep: true }
);

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
    revoke_other_sessions: false,
});

const logoutOthersForm = useForm({
    password: '',
});

function updateProfile() {
    profileForm.put('/account/profile', {
        preserveScroll: true,
    });
}

function updatePassword() {
    passwordForm.put('/account/password', {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset('current_password', 'password', 'password_confirmation'),
        onError: () => passwordForm.reset('password', 'password_confirmation'),
    });
}

function logoutOthers() {
    logoutOthersForm.post('/account/sessions/logout-others', {
        preserveScroll: true,
        onFinish: () => logoutOthersForm.reset('password'),
    });
}
</script>

<template>
    <Head title="Akun & Keamanan" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Akun, Sesi & Keamanan</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Atur username untuk login cepat, perbarui password akun Anda, serta pantau sesi perangkat aktif.
                </p>
            </div>

            <!-- Profile & Username -->
            <form
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="updateProfile"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Profil & Username Akun</h2>
                        <p class="mt-1 text-sm text-slate-600">
                            Username bersifat unik dan dapat digunakan sebagai alternatif email saat login.
                        </p>
                    </div>
                    <span
                        v-if="authUser?.username"
                        class="inline-flex items-center rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700"
                    >
                        @{{ authUser.username }}
                    </span>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="profile_name" class="block text-sm font-medium text-slate-700">Nama Lengkap</label>
                        <input
                            id="profile_name"
                            v-model="profileForm.name"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        />
                        <p v-if="profileForm.errors.name" class="mt-1 text-xs text-rose-600">
                            {{ profileForm.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label for="profile_email" class="block text-sm font-medium text-slate-700">Email</label>
                        <input
                            id="profile_email"
                            :value="authUser?.email ?? ''"
                            type="email"
                            disabled
                            class="mt-1 block w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-500"
                        />
                        <p class="mt-1 text-xs text-slate-400">
                            Hubungi administrator jika perlu mengubah alamat email.
                        </p>
                    </div>

                    <div>
                        <label for="profile_username" class="block text-sm font-medium text-slate-700">Username</label>
                        <div class="mt-1 flex rounded-lg border border-slate-300 focus-within:border-slate-500">
                            <span class="inline-flex items-center rounded-l-lg border-r border-slate-200 bg-slate-50 px-3 text-sm text-slate-500">
                                @
                            </span>
                            <input
                                id="profile_username"
                                v-model="profileForm.username"
                                type="text"
                                autocomplete="username"
                                placeholder="contoh: kasir.cb01"
                                class="block w-full rounded-r-lg border-0 px-3 py-2 text-sm focus:outline-none"
                            />
                        </div>
                        <p v-if="profileForm.errors.username" class="mt-1 text-xs text-rose-600">
                            {{ profileForm.errors.username }}
                        </p>
                        <p v-else class="mt-1 text-xs text-slate-500">
                            3–50 karakter: huruf kecil, angka, titik (.), garis bawah (_), atau tanda hubung (-).
                        </p>
                    </div>

                    <div>
                        <label for="profile_phone" class="block text-sm font-medium text-slate-700">
                            Telepon (Opsional)
                        </label>
                        <input
                            id="profile_phone"
                            v-model="profileForm.phone"
                            type="text"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        />
                        <p v-if="profileForm.errors.phone" class="mt-1 text-xs text-rose-600">
                            {{ profileForm.errors.phone }}
                        </p>
                    </div>
                </div>

                <div class="flex justify-end pt-1">
                    <button
                        type="submit"
                        :disabled="profileForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ profileForm.processing ? 'Menyimpan...' : 'Simpan Profil & Username' }}
                    </button>
                </div>
            </form>

            <!-- Change Password -->
            <form
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="updatePassword"
            >
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Ubah Password</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Gunakan password kuat minimal 8 karakter dengan kombinasi huruf dan angka.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2 sm:max-w-sm">
                        <label for="current_password" class="block text-sm font-medium text-slate-700">
                            Password Saat Ini
                        </label>
                        <input
                            id="current_password"
                            v-model="passwordForm.current_password"
                            type="password"
                            required
                            autocomplete="current-password"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        />
                        <p v-if="passwordForm.errors.current_password" class="mt-1 text-xs text-rose-600">
                            {{ passwordForm.errors.current_password }}
                        </p>
                    </div>

                    <div>
                        <label for="new_password" class="block text-sm font-medium text-slate-700">
                            Password Baru
                        </label>
                        <input
                            id="new_password"
                            v-model="passwordForm.password"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        />
                        <p v-if="passwordForm.errors.password" class="mt-1 text-xs text-rose-600">
                            {{ passwordForm.errors.password }}
                        </p>
                    </div>

                    <div>
                        <label for="new_password_confirmation" class="block text-sm font-medium text-slate-700">
                            Konfirmasi Password Baru
                        </label>
                        <input
                            id="new_password_confirmation"
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        />
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-600">
                    <input
                        v-model="passwordForm.revoke_other_sessions"
                        type="checkbox"
                        class="rounded border-slate-300"
                    />
                    Akhiri semua sesi di perangkat lain setelah mengganti password
                </label>

                <div class="flex justify-end pt-1">
                    <button
                        type="submit"
                        :disabled="passwordForm.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ passwordForm.processing ? 'Memperbarui...' : 'Ubah Password' }}
                    </button>
                </div>
            </form>

            <!-- Active Sessions -->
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

            <!-- Logout Other Devices -->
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
                    <label for="logout_others_password" class="block text-sm font-medium text-slate-700">
                        Password Saat Ini
                    </label>
                    <input
                        id="logout_others_password"
                        v-model="logoutOthersForm.password"
                        type="password"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="logoutOthersForm.errors.password" class="mt-1 text-xs text-rose-600">
                        {{ logoutOthersForm.errors.password }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="logoutOthersForm.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                >
                    {{ logoutOthersForm.processing ? 'Memproses...' : 'Akhiri Sesi Perangkat Lain' }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
