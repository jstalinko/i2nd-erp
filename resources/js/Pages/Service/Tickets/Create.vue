<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    branches: { type: Array, required: true },
    customers: { type: Array, required: true },
    technicians: { type: Array, required: true },
});

const form = useForm({
    branch_id: props.branches[0]?.id ?? '',
    customer_id: '',
    device_brand: '',
    device_model: '',
    imei: '',
    serial_number: '',
    complaint: '',
    physical_condition: '',
    accessories_notes: '',
    assigned_technician_id: '',
    promised_at: '',
    photos: [],
});

function handlePhotos(event) {
    form.photos = Array.from(event.target.files ?? []);
}

function submit() {
    form.post('/service/tickets', {
        forceFormData: true,
    });
}
</script>

<template>
    <Head title="Terima HP Service" />

    <AppLayout>
        <div class="mx-auto max-w-3xl space-y-6">
            <div>
                <Link href="/service/tickets" class="text-xs font-medium text-slate-500 hover:underline">← Daftar Tiket Service</Link>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">Penerimaan HP Service</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Registrasi perangkat milik pelanggan (tidak masuk stok/inventory perusahaan) beserta kondisi fisik & foto masuk.
                </p>
            </div>

            <form
                class="space-y-4 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="submit"
            >
                <div
                    v-if="Object.keys(form.errors).length > 0"
                    class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800"
                >
                    <div v-for="(msg, field) in form.errors" :key="field">{{ msg }}</div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Cabang Penerima</label>
                        <select v-model="form.branch_id" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Pelanggan</label>
                        <select v-model="form.customer_id" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="">-- Pilih Pelanggan --</option>
                            <option v-for="c in customers" :key="c.id" :value="c.id">
                                {{ c.name }} {{ c.phone ? `(${c.phone})` : '' }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Brand Perangkat</label>
                        <input v-model="form.device_brand" type="text" placeholder="Apple / Samsung / Xiaomi" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Model Perangkat</label>
                        <input v-model="form.device_model" type="text" required placeholder="iPhone 13 Pro 256GB" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">IMEI (Opsional)</label>
                        <input v-model="form.imei" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Serial Number (Opsional)</label>
                        <input v-model="form.serial_number" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Assign Teknisi (Opsional)</label>
                        <select v-model="form.assigned_technician_id" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="">-- Belum Ditugaskan --</option>
                            <option v-for="u in technicians" :key="u.id" :value="u.id">{{ u.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Estimasi Selesai (Opsional)</label>
                        <input v-model="form.promised_at" type="datetime-local" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700">Keluhan Pelanggan</label>
                    <textarea v-model="form.complaint" rows="2" required placeholder="Contoh: LCD retak, touchscreen tidak merespons" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700">Kondisi Fisik Masuk</label>
                    <textarea v-model="form.physical_condition" rows="2" required placeholder="Contoh: Lecet di bezel kanan, backdoor mulus, unit menyala" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700">Catatan Kelengkapan Perangkat</label>
                    <input v-model="form.accessories_notes" type="text" placeholder="Contoh: Tanpa SIM card, ada casing bening, tanpa charger" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700">Foto Kondisi Masuk (JPG/PNG/WEBP, maks 5 file)</label>
                    <input type="file" multiple accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full text-xs text-slate-600" @change="handlePhotos" />
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <Link href="/service/tickets" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Batal</Link>
                    <button type="submit" :disabled="form.processing" class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                        {{ form.processing ? 'Menyimpan...' : 'Buat Tiket Service' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
