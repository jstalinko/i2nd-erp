<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    branch: {
        type: Object,
        default: null,
    },
    hasDocuments: {
        type: Boolean,
        default: false,
    },
});

const isEdit = computed(() => props.branch !== null);

const form = useForm({
    code: props.branch?.code ?? '',
    name: props.branch?.name ?? '',
    address: props.branch?.address ?? '',
    city: props.branch?.city ?? '',
    province: props.branch?.province ?? '',
    postal_code: props.branch?.postal_code ?? '',
    phone: props.branch?.phone ?? '',
    google_maps_url: props.branch?.google_maps_url ?? '',
    latitude: props.branch?.latitude ?? '',
    longitude: props.branch?.longitude ?? '',
    work_start_time: props.branch?.work_start_time ?? '09:00',
    work_end_time: props.branch?.work_end_time ?? '17:00',
    attendance_radius_meters: props.branch?.attendance_radius_meters ?? 100,
    is_active: props.branch?.is_active ?? true,
});

const previewMapsUrl = computed(() => {
    const url = String(form.google_maps_url ?? '').trim();
    if (url !== '') {
        return url;
    }

    const lat = String(form.latitude ?? '').trim();
    const lng = String(form.longitude ?? '').trim();
    if (lat !== '' && lng !== '') {
        return `https://www.google.com/maps?q=${encodeURIComponent(lat)},${encodeURIComponent(lng)}`;
    }

    return null;
});

function submit() {
    if (isEdit.value) {
        form.put(`/branches/${props.branch.id}`);
    } else {
        form.post('/branches');
    }
}
</script>

<template>
    <Head :title="isEdit ? `Edit Cabang ${branch.code}` : 'Tambah Cabang'" />

    <AppLayout>
        <div class="mx-auto max-w-3xl space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">
                        {{ isEdit ? `Edit Cabang — ${branch.name}` : 'Tambah Cabang Baru' }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Kode cabang harus unik dalam perusahaan (huruf besar, angka, tanda hubung/garis bawah).
                    </p>
                </div>
                <Link
                    :href="isEdit ? `/branches/${branch.id}` : '/branches'"
                    class="text-sm font-medium text-slate-600 hover:text-slate-900"
                >
                    ← Kembali
                </Link>
            </div>

            <form
                class="space-y-5 rounded-xl border border-slate-200 bg-white p-6"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="code" class="block text-sm font-medium text-slate-700">Kode Cabang</label>
                        <input
                            id="code"
                            v-model="form.code"
                            type="text"
                            required
                            :readonly="isEdit && hasDocuments"
                            placeholder="Contoh: JKT-01"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm uppercase read-only:bg-slate-100"
                        />
                        <p v-if="isEdit && hasDocuments" class="mt-1 text-xs text-amber-700">
                            Kode dikunci karena cabang sudah memiliki dokumen.
                        </p>
                        <p v-if="form.errors.code" class="mt-1 text-xs text-rose-600">{{ form.errors.code }}</p>
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Nama Cabang</label>
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
                    </div>
                </div>

                <div>
                    <label for="address" class="block text-sm font-medium text-slate-700">Alamat</label>
                    <textarea
                        id="address"
                        v-model="form.address"
                        rows="3"
                        required
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <p v-if="form.errors.address" class="mt-1 text-xs text-rose-600">{{ form.errors.address }}</p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="city" class="block text-sm font-medium text-slate-700">Kota</label>
                        <input
                            id="city"
                            v-model="form.city"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.city" class="mt-1 text-xs text-rose-600">{{ form.errors.city }}</p>
                    </div>

                    <div>
                        <label for="province" class="block text-sm font-medium text-slate-700">Provinsi</label>
                        <input
                            id="province"
                            v-model="form.province"
                            type="text"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.province" class="mt-1 text-xs text-rose-600">{{ form.errors.province }}</p>
                    </div>

                    <div>
                        <label for="postal_code" class="block text-sm font-medium text-slate-700">Kode Pos</label>
                        <input
                            id="postal_code"
                            v-model="form.postal_code"
                            type="text"
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.postal_code" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.postal_code }}
                        </p>
                    </div>
                </div>

                <div>
                    <label for="phone" class="block text-sm font-medium text-slate-700">Telepon (Opsional)</label>
                    <input
                        id="phone"
                        v-model="form.phone"
                        type="text"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:max-w-xs"
                    />
                    <p v-if="form.errors.phone" class="mt-1 text-xs text-rose-600">{{ form.errors.phone }}</p>
                </div>

                <div class="space-y-4 rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-800">Lokasi & Google Maps (Opsional)</h2>
                            <p class="text-xs text-slate-500">
                                Isi URL Google Maps dan/atau koordinat latitude & longitude cabang.
                            </p>
                        </div>
                        <a
                            v-if="previewMapsUrl"
                            :href="previewMapsUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-xs font-medium text-blue-700 hover:text-blue-900 hover:underline"
                        >
                            Buka di Google Maps ↗
                        </a>
                    </div>

                    <div>
                        <label for="google_maps_url" class="block text-sm font-medium text-slate-700">
                            URL Google Maps
                        </label>
                        <input
                            id="google_maps_url"
                            v-model="form.google_maps_url"
                            type="url"
                            placeholder="https://maps.google.com/..."
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.google_maps_url" class="mt-1 text-xs text-rose-600">
                            {{ form.errors.google_maps_url }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="latitude" class="block text-sm font-medium text-slate-700">Latitude</label>
                            <input
                                id="latitude"
                                v-model="form.latitude"
                                type="number"
                                step="any"
                                min="-90"
                                max="90"
                                placeholder="-6.5888"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm"
                            />
                            <p v-if="form.errors.latitude" class="mt-1 text-xs text-rose-600">
                                {{ form.errors.latitude }}
                            </p>
                        </div>

                        <div>
                            <label for="longitude" class="block text-sm font-medium text-slate-700">Longitude</label>
                            <input
                                id="longitude"
                                v-model="form.longitude"
                                type="number"
                                step="any"
                                min="-180"
                                max="180"
                                placeholder="110.6684"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm"
                            />
                            <p v-if="form.errors.longitude" class="mt-1 text-xs text-rose-600">
                                {{ form.errors.longitude }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="space-y-4 rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-800">Jam Kerja & Absensi Cabang</h2>
                        <p class="text-xs text-slate-500">
                            Atur jam masuk, jam keluar kerja, dan radius maksimal absensi karyawan (maksimal 100 meter dari koordinat cabang).
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label for="work_start_time" class="block text-sm font-medium text-slate-700">Jam Masuk Kerja</label>
                            <input
                                id="work_start_time"
                                v-model="form.work_start_time"
                                type="time"
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm"
                            />
                            <p v-if="form.errors.work_start_time" class="mt-1 text-xs text-rose-600">
                                {{ form.errors.work_start_time }}
                            </p>
                        </div>

                        <div>
                            <label for="work_end_time" class="block text-sm font-medium text-slate-700">Jam Keluar Kerja</label>
                            <input
                                id="work_end_time"
                                v-model="form.work_end_time"
                                type="time"
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm"
                            />
                            <p v-if="form.errors.work_end_time" class="mt-1 text-xs text-rose-600">
                                {{ form.errors.work_end_time }}
                            </p>
                        </div>

                        <div>
                            <label for="attendance_radius_meters" class="block text-sm font-medium text-slate-700">
                                Radius Absensi (meter)
                            </label>
                            <input
                                id="attendance_radius_meters"
                                v-model.number="form.attendance_radius_meters"
                                type="number"
                                min="10"
                                max="100"
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-sm"
                            />
                            <p class="mt-1 text-[11px] text-slate-500">Maksimal 100 meter.</p>
                            <p v-if="form.errors.attendance_radius_meters" class="mt-1 text-xs text-rose-600">
                                {{ form.errors.attendance_radius_meters }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-200 pt-4">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" />
                        Cabang aktif
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                    >
                        {{ form.processing ? 'Menyimpan...' : isEdit ? 'Simpan Perubahan' : 'Buat Cabang' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
