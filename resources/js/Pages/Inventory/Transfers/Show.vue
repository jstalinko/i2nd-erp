<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    transfer: { type: Object, required: true },
    canApprove: { type: Boolean, default: false },
    canShip: { type: Boolean, default: false },
    canReceive: { type: Boolean, default: false },
    currentUserId: { type: Number, required: true },
    enforceMakerChecker: { type: Boolean, default: true },
});

const showRejectBox = ref(false);
const showReceiveBox = ref(false);
const showDiscrepancyBox = ref(false);

const rejectForm = useForm({ reason: '' });

const receiveDraft = ref(
    props.transfer.items.map((item) => ({
        stock_transfer_item_id: item.id,
        product_name: item.product_name,
        variant_sku: item.variant_sku,
        product_type: item.product_type,
        remaining: Number(item.remaining_transit_quantity),
        quantity: '0',
        selected_serial_ids: [],
        in_transit_serials: item.serials.filter((s) => s.transfer_status === 'IN_TRANSIT'),
    }))
);

const receiveForm = useForm({ items: [] });

const discrepancyForm = useForm({
    stock_transfer_item_id: props.transfer.items[0]?.id ?? '',
    discrepancy_type: 'MISSING',
    quantity: '1',
    product_serial_id: '',
    notes: '',
});

const selectedDiscItem = computed(() =>
    props.transfer.items.find((i) => Number(i.id) === Number(discrepancyForm.stock_transfer_item_id)) ?? null
);

const canActAsChecker = computed(() =>
    props.canApprove && (!props.enforceMakerChecker || Number(props.currentUserId) !== Number(props.transfer.requester_id))
);

function toggleReceiveSerial(draft, serialId) {
    if (draft.selected_serial_ids.includes(serialId)) {
        draft.selected_serial_ids = draft.selected_serial_ids.filter((id) => id !== serialId);
    } else {
        draft.selected_serial_ids = [...draft.selected_serial_ids, serialId];
    }
    draft.quantity = String(draft.selected_serial_ids.length);
}

function submitReceive() {
    receiveForm.items = receiveDraft.value
        .filter((d) => Number(d.quantity || 0) > 0)
        .map((d) => ({
            stock_transfer_item_id: d.stock_transfer_item_id,
            quantity: String(d.quantity),
            ...(d.product_type === 'SERIALIZED' ? { serial_ids: d.selected_serial_ids } : {}),
        }));

    receiveForm.post(`/inventory/transfers/${props.transfer.id}/receive`, {
        onSuccess: () => {
            showReceiveBox.value = false;
        },
    });
}

function submitDiscrepancy() {
    discrepancyForm.post(`/inventory/transfers/${props.transfer.id}/discrepancies`, {
        onSuccess: () => {
            showDiscrepancyBox.value = false;
            discrepancyForm.notes = '';
            discrepancyForm.product_serial_id = '';
        },
    });
}

function postAction(path) {
    router.post(`/inventory/transfers/${props.transfer.id}/${path}`);
}

function submitReject() {
    rejectForm.post(`/inventory/transfers/${props.transfer.id}/reject`, {
        onSuccess: () => {
            showRejectBox.value = false;
        },
    });
}

function approveDiscrepancy(discId) {
    router.post(`/inventory/transfers/${props.transfer.id}/discrepancies/${discId}/approve`);
}
</script>

<template>
    <Head :title="`Transfer ${transfer.transfer_number}`" />

    <AppLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <Link href="/inventory/transfers" class="text-xs font-medium text-slate-500 hover:underline">← Daftar Transfer Stok</Link>
                    <h1 class="mt-1 font-mono text-2xl font-bold text-slate-900">{{ transfer.transfer_number }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ transfer.source_warehouse.branch_code }}/{{ transfer.source_warehouse.code }}
                        →
                        {{ transfer.destination_warehouse.branch_code }}/{{ transfer.destination_warehouse.code }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-800">
                        {{ transfer.status_label }}
                    </span>

                    <button
                        v-if="transfer.status === 'DRAFT' && canShip"
                        type="button"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
                        @click="postAction('submit')"
                    >
                        Ajukan Approval
                    </button>

                    <template v-if="transfer.status === 'PENDING_APPROVAL' && canActAsChecker">
                        <button
                            type="button"
                            class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                            @click="postAction('approve')"
                        >
                            Setujui
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100"
                            @click="showRejectBox = !showRejectBox"
                        >
                            Tolak
                        </button>
                    </template>

                    <button
                        v-if="transfer.status === 'APPROVED' && canShip"
                        type="button"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
                        @click="postAction('ship')"
                    >
                        Posting Pengiriman (IN_TRANSIT)
                    </button>

                    <template v-if="(transfer.status === 'IN_TRANSIT' || transfer.status === 'PARTIALLY_RECEIVED') && canReceive">
                        <button
                            type="button"
                            class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                            @click="showReceiveBox = !showReceiveBox; showDiscrepancyBox = false"
                        >
                            Terima Barang (Parsial/Penuh)
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm font-semibold text-amber-900 hover:bg-amber-100"
                            @click="showDiscrepancyBox = !showDiscrepancyBox; showReceiveBox = false"
                        >
                            Laporkan Selisih / Rusak
                        </button>
                    </template>

                    <button
                        v-if="['DRAFT', 'PENDING_APPROVAL', 'APPROVED'].includes(transfer.status) && canShip"
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50"
                        @click="postAction('cancel')"
                    >
                        Batalkan
                    </button>
                </div>
            </div>

            <!-- Maker-checker note -->
            <div
                v-if="transfer.status === 'PENDING_APPROVAL' && canApprove && !canActAsChecker"
                class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900"
            >
                Kebijakan Maker-Checker aktif: dokumen ini diajukan oleh Anda sendiri dan harus disetujui oleh approver lain.
            </div>

            <!-- Reject Form -->
            <form
                v-if="showRejectBox"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4"
                @submit.prevent="submitReject"
            >
                <div class="flex-1">
                    <label class="block text-xs font-medium text-rose-900">Alasan Penolakan</label>
                    <input v-model="rejectForm.reason" type="text" required class="mt-1 block w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-sm" />
                </div>
                <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white">Konfirmasi Tolak</button>
            </form>

            <!-- Partial/Full Receive Form -->
            <form
                v-if="showReceiveBox"
                class="space-y-4 rounded-xl border border-emerald-200 bg-emerald-50/50 p-5"
                @submit.prevent="submitReceive"
            >
                <h2 class="text-base font-semibold text-slate-900">Penerimaan Barang di {{ transfer.destination_warehouse.code }}</h2>
                <div v-if="Object.keys(receiveForm.errors).length > 0" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                    <div v-for="(msg, field) in receiveForm.errors" :key="field">{{ msg }}</div>
                </div>
                <div class="space-y-3">
                    <div
                        v-for="d in receiveDraft.filter((x) => x.remaining > 0)"
                        :key="d.stock_transfer_item_id"
                        class="rounded-lg border border-slate-200 bg-white p-3 text-xs"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-semibold text-slate-900">{{ d.product_name }}</span>
                                <span class="ml-2 font-mono text-slate-500">{{ d.variant_sku }}</span>
                                <span class="ml-2 text-indigo-700">Sisa transit: {{ d.remaining }}</span>
                            </div>
                            <input
                                v-if="d.product_type !== 'SERIALIZED'"
                                v-model="d.quantity"
                                type="number"
                                min="0"
                                :max="d.remaining"
                                step="1"
                                class="w-24 rounded border border-slate-300 px-2 py-1 font-mono text-xs"
                            />
                        </div>
                        <div v-if="d.product_type === 'SERIALIZED'" class="mt-2 flex flex-wrap gap-1.5">
                            <label
                                v-for="s in d.in_transit_serials"
                                :key="s.id"
                                class="inline-flex items-center gap-1 rounded border border-emerald-200 bg-emerald-50 px-2 py-1 font-mono text-[11px]"
                            >
                                <input type="checkbox" :checked="d.selected_serial_ids.includes(s.id)" @change="toggleReceiveSerial(d, s.id)" />
                                <span>{{ s.imei1 }}</span>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" :disabled="receiveForm.processing" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">
                        Posting Penerimaan
                    </button>
                </div>
            </form>

            <!-- Discrepancy Report Form -->
            <form
                v-if="showDiscrepancyBox"
                class="space-y-3 rounded-xl border border-amber-200 bg-amber-50/50 p-5"
                @submit.prevent="submitDiscrepancy"
            >
                <h2 class="text-base font-semibold text-slate-900">Laporkan Selisih / Hilang / Rusak</h2>
                <div v-if="Object.keys(discrepancyForm.errors).length > 0" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                    <div v-for="(msg, field) in discrepancyForm.errors" :key="field">{{ msg }}</div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-700">Item</label>
                        <select v-model="discrepancyForm.stock_transfer_item_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                            <option v-for="i in transfer.items" :key="i.id" :value="i.id">
                                {{ i.product_name }} ({{ i.variant_sku }}) — Sisa: {{ Number(i.remaining_transit_quantity) }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Tipe</label>
                        <select v-model="discrepancyForm.discrepancy_type" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                            <option value="MISSING">MISSING (Hilang)</option>
                            <option value="DAMAGED">DAMAGED (Rusak)</option>
                            <option value="SHORTAGE">SHORTAGE (Kurang)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Qty</label>
                        <input v-model="discrepancyForm.quantity" type="number" min="1" step="1" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs" />
                    </div>
                    <div v-if="selectedDiscItem && selectedDiscItem.product_type === 'SERIALIZED'" class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-700">IMEI Terdampak</label>
                        <select v-model="discrepancyForm.product_serial_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs">
                            <option value="">-- Pilih IMEI IN_TRANSIT --</option>
                            <option
                                v-for="s in selectedDiscItem.serials.filter((x) => x.transfer_status === 'IN_TRANSIT')"
                                :key="s.id"
                                :value="s.id"
                            >
                                {{ s.imei1 }}
                            </option>
                        </select>
                    </div>
                    <div :class="selectedDiscItem && selectedDiscItem.product_type === 'SERIALIZED' ? 'sm:col-span-2' : 'sm:col-span-4'">
                        <label class="block text-xs font-medium text-slate-700">Keterangan Selisih</label>
                        <input v-model="discrepancyForm.notes" type="text" required placeholder="Jelaskan kronologi selisih / kerusakan..." class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs" />
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" :disabled="discrepancyForm.processing" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white">
                        Kirim Laporan Selisih
                    </button>
                </div>
            </form>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-4 text-xs">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-slate-500">Gudang Asal</div>
                    <div class="mt-1 font-semibold text-slate-900">{{ transfer.source_warehouse.branch_code }} / {{ transfer.source_warehouse.code }}</div>
                    <div class="text-slate-600">{{ transfer.source_warehouse.name }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-slate-500">Gudang Transit</div>
                    <div class="mt-1 font-semibold text-indigo-800">{{ transfer.transit_warehouse ? transfer.transit_warehouse.code : 'Belum dikirim' }}</div>
                    <div class="text-slate-600">{{ transfer.transit_warehouse?.name || '-' }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-slate-500">Gudang Tujuan</div>
                    <div class="mt-1 font-semibold text-slate-900">{{ transfer.destination_warehouse.branch_code }} / {{ transfer.destination_warehouse.code }}</div>
                    <div class="text-slate-600">{{ transfer.destination_warehouse.name }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-1">
                    <div>Pemohon: <strong>{{ transfer.requester || '-' }}</strong></div>
                    <div>Approver: <strong>{{ transfer.approver || '-' }}</strong></div>
                    <div>Pengirim: <strong>{{ transfer.shipper || '-' }}</strong></div>
                    <div>Penerima: <strong>{{ transfer.receiver || '-' }}</strong></div>
                </div>
            </div>

            <!-- Items & IMEI Journey -->
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Item Transfer & Pelacakan IMEI</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Produk / SKU</th>
                                <th class="px-4 py-3 text-right">Dikirim</th>
                                <th class="px-4 py-3 text-right">Diterima</th>
                                <th class="px-4 py-3 text-right">Selisih</th>
                                <th class="px-4 py-3 text-right">Sisa Transit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="item in transfer.items" :key="item.id">
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ item.product_name }}</div>
                                    <div class="font-mono text-xs text-slate-500">{{ item.variant_sku }}</div>
                                    <div v-if="item.serials.length > 0" class="mt-1.5 flex flex-wrap gap-1.5">
                                        <span
                                            v-for="s in item.serials"
                                            :key="s.id"
                                            class="rounded bg-indigo-50 px-2 py-0.5 font-mono text-[10px] text-indigo-800"
                                        >
                                            IMEI: {{ s.imei1 }} · Transfer: {{ s.transfer_status }} · Unit: {{ s.serial_status }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono">{{ Number(item.quantity) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-emerald-700">{{ Number(item.received_quantity) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-rose-600">{{ Number(item.discrepancy_quantity) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-indigo-700">{{ Number(item.remaining_transit_quantity) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Discrepancies -->
            <div v-if="transfer.discrepancies.length > 0" class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-sm font-semibold text-slate-900">Laporan Selisih & Penyesuaian</h2>
                <div class="mt-3 space-y-2 text-xs">
                    <div
                        v-for="d in transfer.discrepancies"
                        :key="d.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-3"
                    >
                        <div>
                            <span class="font-semibold text-slate-900">{{ d.product_name }}</span>
                            <span class="ml-2 rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] text-amber-900">{{ d.discrepancy_type }}</span>
                            <span class="ml-2 font-mono">Qty: {{ Number(d.quantity) }}</span>
                            <span v-if="d.imei1" class="ml-2 font-mono text-indigo-700">IMEI: {{ d.imei1 }}</span>
                            <div class="mt-1 text-slate-600">{{ d.notes }} · Pelapor: {{ d.reporter }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-medium text-slate-800">{{ d.status }}</span>
                            <button
                                v-if="d.status === 'PENDING_APPROVAL' && canApprove && (!enforceMakerChecker || Number(currentUserId) !== Number(d.reported_by))"
                                type="button"
                                class="rounded-md bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-700"
                                @click="approveDiscrepancy(d.id)"
                            >
                                Setujui & Sesuaikan Transit
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Movement History -->
            <div v-if="transfer.movements.length > 0" class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-sm font-semibold text-slate-900">Riwayat Kartu Stok (Audit Trail)</h2>
                <div class="mt-3 space-y-2 text-xs">
                    <div v-for="m in transfer.movements" :key="m.id" class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2">
                        <div>
                            <Link :href="`/inventory/movements/${m.id}`" class="font-mono font-semibold text-indigo-600 hover:underline">
                                {{ m.movement_number }}
                            </Link>
                            <span class="ml-2 rounded bg-slate-200 px-1.5 py-0.5 font-mono text-[10px]">{{ m.movement_type }}</span>
                            <span class="ml-2 text-slate-600">{{ m.notes }}</span>
                        </div>
                        <span class="text-slate-500">{{ m.posted_at ? new Date(m.posted_at).toLocaleString('id-ID') : '-' }}</span>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
