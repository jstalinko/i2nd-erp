<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    sourceWarehouses: { type: Array, required: true },
    destinationWarehouses: { type: Array, required: true },
});

const sourceStock = ref([]);
const loadingStock = ref(false);
const selectedRows = ref([]);

const form = useForm({
    source_warehouse_id: props.sourceWarehouses[0]?.id ?? '',
    destination_warehouse_id: '',
    notes: '',
    items: [],
});

const availableDestinations = computed(() =>
    props.destinationWarehouses.filter((w) => Number(w.id) !== Number(form.source_warehouse_id))
);

async function fetchSourceStock(whId) {
    if (!whId) {
        sourceStock.value = [];
        return;
    }
    loadingStock.value = true;
    try {
        const res = await fetch(`/inventory/transfers/source-stock?warehouse_id=${encodeURIComponent(whId)}`, {
            headers: { Accept: 'application/json' },
        });
        const json = await res.json();
        sourceStock.value = json.data ?? [];
    } catch {
        sourceStock.value = [];
    } finally {
        loadingStock.value = false;
    }
}

watch(
    () => form.source_warehouse_id,
    (whId) => {
        selectedRows.value = [];
        if (Number(form.destination_warehouse_id) === Number(whId)) {
            form.destination_warehouse_id = '';
        }
        fetchSourceStock(whId);
    },
    { immediate: true }
);

function addVariantToTransfer(variant) {
    if (selectedRows.value.some((r) => r.product_variant_id === variant.id)) {
        return;
    }
    selectedRows.value.push({
        product_variant_id: variant.id,
        sku: variant.sku,
        product_name: variant.product_name,
        product_type: variant.product_type,
        available_quantity: Number(variant.available_quantity),
        available_serials: variant.available_serials,
        quantity: variant.product_type === 'SERIALIZED' ? '0' : '1',
        serial_ids: [],
    });
}

function removeRow(variantId) {
    selectedRows.value = selectedRows.value.filter((r) => r.product_variant_id !== variantId);
}

function toggleSerial(row, serialId) {
    if (row.serial_ids.includes(serialId)) {
        row.serial_ids = row.serial_ids.filter((id) => id !== serialId);
    } else {
        row.serial_ids = [...row.serial_ids, serialId];
    }
    row.quantity = String(row.serial_ids.length);
}

function submit() {
    form.items = selectedRows.value
        .filter((r) => Number(r.quantity || 0) > 0)
        .map((r) => ({
            product_variant_id: r.product_variant_id,
            quantity: String(r.quantity),
            ...(r.product_type === 'SERIALIZED' ? { serial_ids: r.serial_ids } : {}),
        }));

    form.post('/inventory/transfers');
}
</script>

<template>
    <Head title="Buat Transfer Stok" />

    <AppLayout>
        <div class="space-y-6">
            <div>
                <Link href="/inventory/transfers" class="text-xs font-medium text-slate-500 hover:underline">← Daftar Transfer Stok</Link>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">Buat Transfer Stok</h1>
                <p class="mt-1 text-sm text-slate-600">Pilih gudang asal, gudang tujuan, serta barang/IMEI yang akan dipindahkan.</p>
            </div>

            <form class="space-y-5" @submit.prevent="submit">
                <div
                    v-if="Object.keys(form.errors).length > 0"
                    class="rounded-lg border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800"
                >
                    <div v-for="(msg, field) in form.errors" :key="field">{{ msg }}</div>
                </div>

                <div class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Gudang Asal</label>
                        <select
                            v-model="form.source_warehouse_id"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="w in sourceWarehouses" :key="w.id" :value="w.id">
                                {{ w.branch_code }} / {{ w.code }} — {{ w.name }} ({{ w.type }})
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Gudang Tujuan (Sama / Lintas Cabang)</label>
                        <select
                            v-model="form.destination_warehouse_id"
                            required
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">-- Pilih Gudang Tujuan --</option>
                            <option v-for="w in availableDestinations" :key="w.id" :value="w.id">
                                {{ w.branch_code }} / {{ w.code }} — {{ w.name }} ({{ w.type }})
                            </option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-700">Catatan</label>
                        <input
                            v-model="form.notes"
                            type="text"
                            placeholder="Alasan / keterangan pengiriman stok..."
                            class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                    <!-- Source Stock Picker -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-5">
                        <h2 class="text-sm font-semibold text-slate-900">Stok Tersedia di Gudang Asal</h2>
                        <div v-if="loadingStock" class="py-6 text-center text-xs text-slate-500">Memuat stok...</div>
                        <div v-else class="mt-3 max-h-96 space-y-2 overflow-y-auto pr-1">
                            <div
                                v-for="v in sourceStock"
                                :key="v.id"
                                class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 p-3 text-xs"
                            >
                                <div>
                                    <div class="font-medium text-slate-900">{{ v.product_name }}</div>
                                    <div class="font-mono text-[11px] text-slate-500">
                                        {{ v.sku }} · Tersedia: <strong>{{ Number(v.available_quantity) }} {{ v.unit_code }}</strong>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-slate-800"
                                    @click="addVariantToTransfer(v)"
                                >
                                    + Pilih
                                </button>
                            </div>
                            <div v-if="sourceStock.length === 0" class="py-6 text-center text-xs text-slate-400">
                                Tidak ada stok tersedia pada gudang ini.
                            </div>
                        </div>
                    </div>

                    <!-- Selected Items -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-7">
                        <h2 class="text-sm font-semibold text-slate-900">Item Transfer ({{ selectedRows.length }})</h2>
                        <div class="mt-3 space-y-3">
                            <div
                                v-for="row in selectedRows"
                                :key="row.product_variant_id"
                                class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 text-xs"
                            >
                                <div class="flex items-center justify-between">
                                    <div>
                                        <span class="font-semibold text-slate-900">{{ row.product_name }}</span>
                                        <span class="ml-2 font-mono text-slate-500">{{ row.sku }}</span>
                                    </div>
                                    <button type="button" class="text-rose-600 hover:underline" @click="removeRow(row.product_variant_id)">
                                        Hapus
                                    </button>
                                </div>

                                <div v-if="row.product_type === 'SERIALIZED'" class="mt-2">
                                    <div class="text-[11px] text-slate-600">Pilih IMEI yang akan dikirim ({{ row.serial_ids.length }} dipilih):</div>
                                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                                        <label
                                            v-for="s in row.available_serials"
                                            :key="s.id"
                                            class="inline-flex items-center gap-1 rounded border border-indigo-200 bg-white px-2 py-1 font-mono text-[11px]"
                                        >
                                            <input
                                                type="checkbox"
                                                :checked="row.serial_ids.includes(s.id)"
                                                @change="toggleSerial(row, s.id)"
                                            />
                                            <span>{{ s.imei1 }}</span>
                                        </label>
                                    </div>
                                </div>

                                <div v-else class="mt-2 flex items-center gap-2">
                                    <label class="text-slate-600">Quantity (maks {{ row.available_quantity }}):</label>
                                    <input
                                        v-model="row.quantity"
                                        type="number"
                                        min="1"
                                        :max="row.available_quantity"
                                        step="1"
                                        class="w-24 rounded border border-slate-300 bg-white px-2 py-1 font-mono text-xs"
                                    />
                                </div>
                            </div>

                            <div v-if="selectedRows.length === 0" class="py-8 text-center text-xs text-slate-400">
                                Pilih produk dari daftar stok gudang asal di sebelah kiri.
                            </div>
                        </div>

                        <div class="mt-5 flex justify-end">
                            <button
                                type="submit"
                                :disabled="form.processing || selectedRows.length === 0"
                                class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                            >
                                {{ form.processing ? 'Menyimpan...' : 'Simpan Draft Transfer' }}
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
