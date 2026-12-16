<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    company: {
        type: Object,
        required: true,
    },
    canEdit: {
        type: Boolean,
        required: true,
    },
    commonTimezones: {
        type: Array,
        required: true,
    },
    commonLocales: {
        type: Array,
        required: true,
    },
    commonCurrencies: {
        type: Array,
        required: true,
    },
});

const form = useForm({
    name: props.company.name,
    legal_name: props.company.legal_name,
    tax_number: props.company.tax_number ?? '',
    currency_code: props.company.currency_code,
    timezone: props.company.timezone,
    locale: props.company.locale,
    is_active: props.company.is_active,
});

function submit() {
    form.put('/settings/company');
}
</script>

<template>
    <Head title="Pengaturan Perusahaan" />

    <AppLayout>
        <div class="mx-auto max-w-3xl space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Pengaturan Perusahaan</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Konfigurasi identitas perusahaan, mata uang default, timezone tampilan, dan locale.
                </p>
            </div>

            <form
                class="space-y-5 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Kode Perusahaan</label>
                        <input
                            :value="company.code"
                            type="text"
                            disabled
                            class="mt-1 block w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 font-mono text-sm text-slate-600"
                        />
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Nama Perusahaan</label>
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            :disabled="!canEdit"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="legal_name" class="block text-sm font-medium text-slate-700">Nama Badan Hukum</label>
                        <input
                            id="legal_name"
                            v-model="form.legal_name"
                            type="text"
                            :disabled="!canEdit"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
                        />
                        <p v-if="form.errors.legal_name" class="mt-1 text-xs text-rose-600">{{ form.errors.legal_name }}</p>
                    </div>

                    <div>
                        <label for="tax_number" class="block text-sm font-medium text-slate-700">NPWP (Opsional)</label>
                        <input
                            id="tax_number"
                            v-model="form.tax_number"
                            type="text"
                            :disabled="!canEdit"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
                        />
                        <p v-if="form.errors.tax_number" class="mt-1 text-xs text-rose-600">{{ form.errors.tax_number }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="currency_code" class="block text-sm font-medium text-slate-700">Mata Uang</label>
                        <select
                            id="currency_code"
                            v-model="form.currency_code"
                            :disabled="!canEdit"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                        >
                            <option
                                v-for="curr in commonCurrencies"
                                :key="curr.value"
                                :value="curr.value"
                            >
                                {{ curr.label }}
                            </option>
                        </select>
                        <p v-if="form.errors.currency_code" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.currency_code }}
                        </p>
                    </div>

                    <div>
                        <label for="timezone" class="block text-sm font-medium text-slate-700">Timezone Tampilan</label>
                        <select
                            id="timezone"
                            v-model="form.timezone"
                            :disabled="!canEdit"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                        >
                            <option v-for="tz in commonTimezones" :key="tz" :value="tz">{{ tz }}</option>
                        </select>
                        <p v-if="form.errors.timezone" class="mt-1 text-xs text-rose-600">{{ form.errors.timezone }}</p>
                    </div>

                    <div>
                        <label for="locale" class="block text-sm font-medium text-slate-700">Locale</label>
                        <select
                            id="locale"
                            v-model="form.locale"
                            :disabled="!canEdit"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                        >
                            <option v-for="loc in commonLocales" :key="loc.value" :value="loc.value">
                                {{ loc.label }}
                            </option>
                        </select>
                        <p v-if="form.errors.locale" class="mt-1 text-xs text-rose-600">{{ form.errors.locale }}</p>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-200 pt-4">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input
                            v-model="form.is_active"
                            type="checkbox"
                            :disabled="!canEdit"
                            class="rounded border-slate-300"
                        />
                        Perusahaan aktif
                    </label>

                    <button
                        v-if="canEdit"
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
