<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    branches: { type: Array, required: true },
    customers: { type: Array, required: true },
    serializedVariants: { type: Array, required: true },
    conditionGrades: { type: Array, required: true },
    maxPriceWithoutApproval: { type: String, required: true },
});

const defaultBranch = props.branches[0] ?? null;

const form = useForm({
    branch_id: defaultBranch?.id ?? '',
    customer_id: '',
    purchase_date: new Date().toISOString().slice(0, 10),
    notes: '',
    photos: [],
    items: [
        {
            product_variant_id: props.serializedVariants[0]?.id ?? '',
            target_warehouse_id: defaultBranch?.warehouses?.[0]?.id ?? '',
            imei1: '',
            imei2: '',
            serial_number: '',
            brand: '',
            model: '',
            storage: '',
            color: '',
            condition_grade: props.conditionGrades[1] ?? 'GOOD',
            functional_test: {
                screen: true,
                battery_ok: true,
                camera: true,
                speaker_mic: true,
                network_wifi: true,
            },
            cosmetic_notes: '',
            inspection_result: 'PASS',
            offered_price: '',
            agreed_price: '',
        },
    ],
});

const warehousesForBranch = computed(() => {
    const b = props.branches.find((br) => Number(br.id) === Number(form.branch_id));
    return b?.warehouses ?? [];
});

watch(
    () => form.branch_id,
    () => {
        const firstWh = warehousesForBranch.value[0]?.id ?? '';
        form.items.forEach((item) => {
            item.target_warehouse_id = firstWh;
        });
    }
);

function handlePhotos(e) {
    form.photos = Array.from(e.target.files ?? []);
}

function submit() {
    form.post('/used-phones', { forceFormData: true });
}
</script>

<template>
    <Head title="Catat Pembelian HP Bekas" />

    <AppLayout>
        <div class="mx-auto max-w-4xl space-y-6">
            <div>
                <Link href="/used-phones" class="text-xs font-medium text-slate-500 hover:underline">← Daftar Pembelian HP Bekas</Link>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">Catat Pembelian & Inspeksi HP Bekas</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Unit tidak akan masuk stok sebelum disetujui, dibayar, dan diposting. Harga di atas Rp {{ Number(maxPriceWithoutApproval).toLocaleString('id-ID') }} memerlukan approval.
                </p>
            </div>

            <form class="space-y-5" @submit.prevent="submit">
                <div v-if="Object.keys(form.errors).length > 0" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                    <div v-for="(msg, field) in form.errors" :key="field">{{ msg }}</div>
                </div>

                <div class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Cabang</label>
                        <select v-model="form.branch_id" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.code }} — {{ b.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Pelanggan Penjual</label>
                        <select v-model="form.customer_id" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="">-- Pilih Pelanggan --</option>
                            <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }} {{ c.phone ? `(${c.phone})` : '' }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Tanggal Pembelian</label>
                        <input v-model="form.purchase_date" type="date" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                </div>

                <div v-for="(item, idx) in form.items" :key="idx" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <h2 class="text-sm font-semibold text-slate-900">Inspeksi Unit #{{ idx + 1 }}</h2>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-700">Varian Produk Katalog (Serialized)</label>
                            <select v-model="item.product_variant_id" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                <option v-for="v in serializedVariants" :key="v.id" :value="v.id">{{ v.sku }} — {{ v.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Gudang Tujuan</label>
                            <select v-model="item.target_warehouse_id" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                <option v-for="w in warehousesForBranch" :key="w.id" :value="w.id">{{ w.code }} — {{ w.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">IMEI 1 (Wajib Unik)</label>
                            <input v-model="item.imei1" type="text" required placeholder="35xxxxxxxxxxxxx" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">IMEI 2 (Opsional)</label>
                            <input v-model="item.imei2" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Serial Number (Opsional)</label>
                            <input v-model="item.serial_number" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Brand</label>
                            <input v-model="item.brand" type="text" required placeholder="Apple" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Model</label>
                            <input v-model="item.model" type="text" required placeholder="iPhone 13 Pro" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-slate-700">Storage</label>
                                <input v-model="item.storage" type="text" placeholder="256GB" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700">Warna</label>
                                <input v-model="item.color" type="text" placeholder="Graphite" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm" />
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Grade Kondisi</label>
                            <select v-model="item.condition_grade" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                <option v-for="g in conditionGrades" :key="g" :value="g">{{ g }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Hasil Inspeksi</label>
                            <select v-model="item.inspection_result" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                <option value="PASS">PASS</option>
                                <option value="PASS_WITH_NOTES">PASS_WITH_NOTES</option>
                                <option value="FAIL">FAIL</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-slate-700">Harga Tawaran</label>
                                <input v-model="item.offered_price" type="number" min="0" step="0.01" required class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 font-mono text-sm" />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700">Harga Deal</label>
                                <input v-model="item.agreed_price" type="number" min="1" step="0.01" required class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 font-mono text-sm" />
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-4 border-t border-slate-100 pt-3 text-xs text-slate-700">
                        <label class="flex items-center gap-1.5"><input v-model="item.functional_test.screen" type="checkbox" /> Layar & Touch OK</label>
                        <label class="flex items-center gap-1.5"><input v-model="item.functional_test.battery_ok" type="checkbox" /> Kesehatan Baterai OK</label>
                        <label class="flex items-center gap-1.5"><input v-model="item.functional_test.camera" type="checkbox" /> Kamera OK</label>
                        <label class="flex items-center gap-1.5"><input v-model="item.functional_test.speaker_mic" type="checkbox" /> Speaker/Mic OK</label>
                        <label class="flex items-center gap-1.5"><input v-model="item.functional_test.network_wifi" type="checkbox" /> Sinyal & WiFi OK</label>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-700">Catatan Fisik / Kosmetik</label>
                        <textarea v-model="item.cosmetic_notes" rows="2" placeholder="Lecet halus di sudut kiri, battery health 89%, kelengkapan dus..." class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Foto Perangkat / Dokumen Pendukung (Tanpa data identitas sensitif)</label>
                        <input type="file" multiple accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full text-xs text-slate-600" @change="handlePhotos" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Catatan Tambahan</label>
                        <input v-model="form.notes" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <Link href="/used-phones" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Batal</Link>
                    <button type="submit" :disabled="form.processing" class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Inspeksi & Penawaran' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
