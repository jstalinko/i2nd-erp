<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

defineProps({
    roles: {
        type: Array,
        required: true,
    },
});

function deleteRole(role) {
    if (!confirm(`Hapus role "${role.name}"?`)) {
        return;
    }

    router.delete(`/roles/${role.id}`);
}
</script>

<template>
    <Head title="Role & Permission" />

    <AppLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Role & Permission</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Atur role, cakupan global/cabang, serta matriks permission perusahaan.
                    </p>
                </div>

                <Link
                    href="/roles/create"
                    class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + Tambah Role
                </Link>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Kode</th>
                                <th class="px-5 py-3">Nama Role</th>
                                <th class="px-5 py-3">Scope</th>
                                <th class="px-5 py-3">Permission</th>
                                <th class="px-5 py-3">Assignment</th>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="role in roles" :key="role.id" class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-mono font-medium text-slate-900">
                                    {{ role.code }}
                                </td>
                                <td class="px-5 py-3">
                                    <div class="font-medium text-slate-900">{{ role.name }}</div>
                                    <div v-if="role.description" class="text-xs text-slate-500">
                                        {{ role.description }}
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <span
                                        :class="[
                                            'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            role.is_global
                                                ? 'bg-indigo-100 text-indigo-800'
                                                : 'bg-slate-100 text-slate-700',
                                        ]"
                                    >
                                        {{ role.is_global ? 'Global (Semua Cabang)' : 'Per Cabang' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-slate-600">{{ role.permissions_count }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ role.users_count }}</td>
                                <td class="px-5 py-3 text-right">
                                    <div class="inline-flex items-center gap-3">
                                        <Link
                                            :href="`/roles/${role.id}/edit`"
                                            class="font-medium text-slate-700 hover:text-slate-900 hover:underline"
                                        >
                                            Edit
                                        </Link>
                                        <button
                                            v-if="!role.is_system"
                                            type="button"
                                            class="font-medium text-rose-600 hover:text-rose-800 hover:underline"
                                            @click="deleteRole(role)"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="roles.length === 0">
                                <td colspan="6" class="px-5 py-8 text-center text-slate-500">
                                    Belum ada role yang dikonfigurasi.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
