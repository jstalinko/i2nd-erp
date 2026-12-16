<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';

const props = defineProps({
    ticket: { type: Object, required: true },
    warehouses: { type: Array, required: true },
    sparepartVariants: { type: Array, required: true },
    technicians: { type: Array, required: true },
    paymentMethods: { type: Array, required: true },
    defaultWarrantyDays: { type: Number, default: 30 },
    defaultWarrantyTerms: { type: String, default: '' },
    canManage: { type: Boolean, default: false },
});

const assignForm = useForm({
    assigned_technician_id: props.ticket.assigned_technician_id ?? '',
});

const statusForm = useForm({
    status: props.ticket.allowed_transitions[0]?.value ?? '',
    notes: '',
    warranty_days: props.defaultWarrantyDays,
    warranty_terms: props.defaultWarrantyTerms,
});

const diagForm = useForm({
    diagnosis: '',
    estimated_labor: props.ticket.labor_fee || '0.00',
    estimated_parts: '0.00',
    notes: '',
    require_approval: true,
});

const partForm = useForm({
    product_variant_id: props.sparepartVariants[0]?.id ?? '',
    warehouse_id: props.warehouses[0]?.id ?? '',
    quantity: '1',
    unit_price: '',
});

const paymentForm = useForm({
    payment_method_id: props.paymentMethods[0]?.id ?? '',
    amount: props.ticket.remaining_balance,
});

const photoForm = useForm({
    photo: null,
    category: 'INTAKE_PHOTO',
});

function formatMoney(val) {
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(val || 0));
}

function submitAssign() {
    assignForm.post(`/service/tickets/${props.ticket.id}/assign`);
}

function submitStatus() {
    statusForm.post(`/service/tickets/${props.ticket.id}/status`, {
        onSuccess: () => {
            statusForm.notes = '';
        },
    });
}

function submitDiagnosis() {
    diagForm.post(`/service/tickets/${props.ticket.id}/diagnoses`, {
        onSuccess: () => {
            diagForm.diagnosis = '';
            diagForm.notes = '';
        },
    });
}

function approveDiagnosis(diagId) {
    router.post(`/service/tickets/${props.ticket.id}/diagnoses/${diagId}/approve`);
}

function submitPart() {
    partForm.post(`/service/tickets/${props.ticket.id}/parts`, {
        onSuccess: () => {
            partForm.quantity = '1';
            partForm.unit_price = '';
        },
    });
}

function issuePart(partId) {
    router.post(`/service/tickets/${props.ticket.id}/parts/${partId}/issue`);
}

function returnPart(partId) {
    router.post(`/service/tickets/${props.ticket.id}/parts/${partId}/return`);
}

function submitPayment() {
    paymentForm.post(`/service/tickets/${props.ticket.id}/payments`);
}

function submitPhoto() {
    if (!photoForm.photo) return;
    photoForm.post(`/service/tickets/${props.ticket.id}/attachments`, {
        forceFormData: true,
        onSuccess: () => {
            photoForm.photo = null;
        },
    });
}
</script>

<template>
    <Head :title="`Tiket ${ticket.ticket_number}`" />

    <AppLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <Link href="/service/tickets" class="text-xs font-medium text-slate-500 hover:underline">← Daftar Tiket Service</Link>
                    <h1 class="mt-1 font-mono text-2xl font-bold text-slate-900">{{ ticket.ticket_number }}</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ ticket.device_brand }} {{ ticket.device_model }}
                        <span v-if="ticket.imei" class="font-mono"> · IMEI: {{ ticket.imei }}</span>
                        · Cabang {{ ticket.branch.code }}
                    </p>
                </div>
                <span class="rounded-full bg-indigo-100 px-3 py-1 text-xs font-semibold text-indigo-800">
                    {{ ticket.status_label }} ({{ ticket.status }})
                </span>
            </div>

            <!-- Device & Financial Overview -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-4 text-xs">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-slate-500">Pelanggan</div>
                    <div class="mt-1 text-sm font-semibold text-slate-900">{{ ticket.customer.name }}</div>
                    <div class="text-slate-600">{{ ticket.customer.phone || '-' }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-slate-500">Biaya Jasa / Sparepart</div>
                    <div class="mt-1 font-mono font-semibold text-slate-900">Jasa: Rp {{ formatMoney(ticket.labor_fee) }}</div>
                    <div class="font-mono text-slate-700">Part: Rp {{ formatMoney(ticket.parts_fee) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-slate-500">Total / Dibayar</div>
                    <div class="mt-1 font-mono text-sm font-bold text-slate-900">Rp {{ formatMoney(ticket.total_fee) }}</div>
                    <div class="font-mono text-emerald-700">Terbayar: Rp {{ formatMoney(ticket.paid_total) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <div class="text-slate-500">Teknisi & QC</div>
                    <div class="mt-1 font-semibold text-slate-900">{{ ticket.technician_name || 'Belum ditugaskan' }}</div>
                    <div class="text-slate-600">QC: {{ ticket.qc_passed_at ? `Lulus (${ticket.qc_checker_name})` : 'Belum QC' }}</div>
                </div>
            </div>

            <!-- Condition + Kelengkapan + Assign + Status Transition -->
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                <div class="space-y-4 lg:col-span-7">
                    <div class="rounded-xl border border-slate-200 bg-white p-5 text-sm space-y-2">
                        <h2 class="font-semibold text-slate-900">Detail Perangkat & Keluhan</h2>
                        <div><span class="text-xs font-semibold text-slate-500">Keluhan:</span> {{ ticket.complaint }}</div>
                        <div><span class="text-xs font-semibold text-slate-500">Kondisi Fisik:</span> {{ ticket.physical_condition }}</div>
                        <div><span class="text-xs font-semibold text-slate-500">Kelengkapan:</span> {{ ticket.accessories_notes || '-' }}</div>
                    </div>

                    <!-- Diagnosis & Customer Approval -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
                        <h2 class="text-sm font-semibold text-slate-900">Diagnosis & Estimasi Biaya</h2>
                        <form v-if="canManage && !['DELIVERED', 'CANCELLED'].includes(ticket.status)" class="grid grid-cols-1 gap-2 sm:grid-cols-12" @submit.prevent="submitDiagnosis">
                            <div class="sm:col-span-12">
                                <input v-model="diagForm.diagnosis" type="text" required placeholder="Hasil pengecekan / diagnosis teknisi..." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                            </div>
                            <div class="sm:col-span-4">
                                <label class="text-[11px] text-slate-500">Estimasi Jasa (Rp)</label>
                                <input v-model="diagForm.estimated_labor" type="number" min="0" step="0.01" required class="mt-0.5 w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs" />
                            </div>
                            <div class="sm:col-span-4">
                                <label class="text-[11px] text-slate-500">Estimasi Part (Rp)</label>
                                <input v-model="diagForm.estimated_parts" type="number" min="0" step="0.01" required class="mt-0.5 w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs" />
                            </div>
                            <div class="flex items-end sm:col-span-4">
                                <button type="submit" :disabled="diagForm.processing" class="w-full rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white">
                                    + Catat Diagnosis
                                </button>
                            </div>
                        </form>

                        <div class="space-y-2 text-xs">
                            <div v-for="d in ticket.diagnoses" :key="d.id" class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="font-semibold text-slate-900">{{ d.diagnosis }}</div>
                                    <span v-if="d.customer_approved_at" class="rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                        Disetujui Pelanggan
                                    </span>
                                    <button
                                        v-else-if="canManage"
                                        type="button"
                                        class="rounded bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-indigo-700"
                                        @click="approveDiagnosis(d.id)"
                                    >
                                        Catat Persetujuan Pelanggan
                                    </button>
                                </div>
                                <div class="mt-1 font-mono text-slate-600">
                                    Jasa: Rp {{ formatMoney(d.estimated_labor) }} · Part: Rp {{ formatMoney(d.estimated_parts) }} · Total: Rp {{ formatMoney(d.total_estimate) }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Spareparts Usage -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
                        <h2 class="text-sm font-semibold text-slate-900">Pemakaian Sparepart (Potong Stok Saat Dikonfirmasi)</h2>
                        <form v-if="canManage && !['DELIVERED', 'CANCELLED'].includes(ticket.status)" class="grid grid-cols-1 gap-2 sm:grid-cols-12" @submit.prevent="submitPart">
                            <div class="sm:col-span-5">
                                <select v-model="partForm.product_variant_id" required class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                    <option v-for="v in sparepartVariants" :key="v.id" :value="v.id">{{ v.sku }} — {{ v.name }}</option>
                                </select>
                            </div>
                            <div class="sm:col-span-3">
                                <select v-model="partForm.warehouse_id" required class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                    <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.code }} — {{ w.name }}</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <input v-model="partForm.quantity" type="number" min="1" step="1" required placeholder="Qty" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs" />
                            </div>
                            <div class="sm:col-span-2">
                                <button type="submit" :disabled="partForm.processing" class="w-full rounded-lg bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white">
                                    + Rencana
                                </button>
                            </div>
                        </form>

                        <div class="space-y-2 text-xs">
                            <div v-for="p in ticket.parts" :key="p.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-3">
                                <div>
                                    <div class="font-semibold text-slate-900">{{ p.product_name }} ({{ p.variant_sku }})</div>
                                    <div class="text-slate-600">
                                        {{ p.warehouse }} · Qty {{ Number(p.quantity) }} · Harga Rp {{ formatMoney(p.line_total) }}
                                        <span v-if="p.stock_movement_number" class="font-mono text-indigo-700"> · {{ p.stock_movement_number }}</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="rounded bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-semibold">{{ p.issue_status }}</span>
                                    <button
                                        v-if="canManage && p.issue_status === 'PLANNED'"
                                        type="button"
                                        class="rounded bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-700"
                                        @click="issuePart(p.id)"
                                    >
                                        Konfirmasi Issue Stok
                                    </button>
                                    <button
                                        v-if="canManage && p.issue_status === 'ISSUED' && ticket.status !== 'DELIVERED'"
                                        type="button"
                                        class="rounded border border-amber-300 bg-amber-50 px-2 py-1 text-[11px] font-medium text-amber-900"
                                        @click="returnPart(p.id)"
                                    >
                                        Retur Part
                                    </button>
                                </div>
                            </div>
                            <div v-if="ticket.parts.length === 0" class="text-slate-400">Belum ada sparepart dicatat.</div>
                        </div>
                    </div>

                    <!-- Attachments / Photos -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                        <h2 class="text-sm font-semibold text-slate-900">Foto Kondisi & Lampiran</h2>
                        <form v-if="canManage" class="flex flex-wrap items-center gap-2" @submit.prevent="submitPhoto">
                            <select v-model="photoForm.category" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                                <option value="INTAKE_PHOTO">Foto Masuk</option>
                                <option value="QC_PHOTO">Foto QC</option>
                            </select>
                            <input type="file" accept="image/jpeg,image/png,image/webp" class="text-xs" @change="(e) => (photoForm.photo = e.target.files[0])" />
                            <button type="submit" :disabled="photoForm.processing || !photoForm.photo" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white disabled:opacity-40">
                                Unggah Foto
                            </button>
                        </form>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <a
                                v-for="a in ticket.attachments"
                                :key="a.id"
                                :href="a.url"
                                target="_blank"
                                class="block overflow-hidden rounded-lg border border-slate-200 bg-slate-50 p-2 text-xs hover:border-indigo-400"
                            >
                                <img :src="a.url" :alt="a.original_name" class="h-24 w-full rounded object-cover" />
                                <div class="mt-1 truncate font-medium text-slate-800">{{ a.original_name }}</div>
                                <div class="text-[10px] text-slate-500">{{ a.category }}</div>
                            </a>
                        </div>
                        <div v-if="ticket.attachments.length === 0" class="text-xs text-slate-400">Belum ada foto lampiran.</div>
                    </div>
                </div>

                <!-- Right Column: Workflow Controls, Payment, Warranty, History -->
                <div class="space-y-4 lg:col-span-5">
                    <!-- Status Transition -->
                    <div v-if="canManage && ticket.allowed_transitions.length > 0" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                        <h2 class="text-sm font-semibold text-slate-900">Perbarui Status Tiket</h2>
                        <form class="space-y-2.5" @submit.prevent="submitStatus">
                            <select v-model="statusForm.status" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                                <option v-for="tr in ticket.allowed_transitions" :key="tr.value" :value="tr.value">
                                    {{ tr.label }} ({{ tr.value }})
                                </option>
                            </select>
                            <input v-model="statusForm.notes" type="text" placeholder="Catatan progres / hasil QC..." class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs" />

                            <div v-if="statusForm.status === 'DELIVERED'" class="space-y-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs">
                                <div class="font-semibold text-emerald-900">Pengaturan Garansi Service</div>
                                <input v-model.number="statusForm.warranty_days" type="number" min="0" max="365" placeholder="Durasi garansi (hari)" class="w-full rounded border border-emerald-300 bg-white px-2.5 py-1.5 font-mono text-xs" />
                                <textarea v-model="statusForm.warranty_terms" rows="2" class="w-full rounded border border-emerald-300 bg-white px-2.5 py-1.5 text-xs" />
                            </div>

                            <button type="submit" :disabled="statusForm.processing" class="w-full rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">
                                Simpan Perubahan Status
                            </button>
                        </form>
                    </div>

                    <!-- Assign Technician -->
                    <div v-if="canManage && !['DELIVERED', 'CANCELLED'].includes(ticket.status)" class="rounded-xl border border-slate-200 bg-white p-5 space-y-2">
                        <h2 class="text-sm font-semibold text-slate-900">Penugasan Teknisi</h2>
                        <form class="flex gap-2" @submit.prevent="submitAssign">
                            <select v-model="assignForm.assigned_technician_id" required class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                <option value="">-- Pilih Teknisi --</option>
                                <option v-for="u in technicians" :key="u.id" :value="u.id">{{ u.name }}</option>
                            </select>
                            <button type="submit" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white">Assign</button>
                        </form>
                    </div>

                    <!-- Finance Payments -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                        <h2 class="text-sm font-semibold text-slate-900">Pembayaran Service (Terhubung Finance)</h2>
                        <form v-if="canManage && Number(ticket.remaining_balance) > 0 && ticket.status !== 'CANCELLED'" class="flex flex-wrap gap-2" @submit.prevent="submitPayment">
                            <select v-model="paymentForm.payment_method_id" class="w-28 rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                                <option v-for="m in paymentMethods" :key="m.id" :value="m.id">{{ m.name }}</option>
                            </select>
                            <input v-model="paymentForm.amount" type="number" min="0.01" step="0.01" required class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs" />
                            <button type="submit" :disabled="paymentForm.processing" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white">Bayar</button>
                        </form>
                        <div class="space-y-1.5 text-xs">
                            <div v-for="p in ticket.payments" :key="p.id" class="flex justify-between rounded bg-slate-50 px-3 py-2">
                                <div>
                                    <span class="font-mono font-semibold">{{ p.payment_number }}</span> · {{ p.method_name }}
                                </div>
                                <span class="font-mono font-semibold text-emerald-700">Rp {{ formatMoney(p.amount) }}</span>
                            </div>
                            <div v-if="ticket.payments.length === 0" class="text-slate-400">Belum ada pembayaran.</div>
                        </div>
                    </div>

                    <!-- Warranty Card -->
                    <div v-if="ticket.warranty" class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-xs space-y-1">
                        <div class="font-semibold text-emerald-900">Garansi Service ({{ ticket.warranty.status }})</div>
                        <div class="font-mono text-emerald-800">
                            Berlaku: {{ ticket.warranty.warranty_start }} s/d {{ ticket.warranty.warranty_end }} ({{ ticket.warranty.warranty_days }} hari)
                        </div>
                        <div class="text-emerald-800">{{ ticket.warranty.terms }}</div>
                    </div>

                    <!-- Status History -->
                    <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
                        <h2 class="text-sm font-semibold text-slate-900">Riwayat Status</h2>
                        <div class="space-y-2 text-xs">
                            <div v-for="h in ticket.status_histories" :key="h.id" class="border-l-2 border-indigo-400 pl-3">
                                <div class="font-semibold text-slate-900">
                                    {{ h.from_status ? `${h.from_status} → ` : '' }}{{ h.to_status }}
                                </div>
                                <div v-if="h.notes" class="text-slate-600">{{ h.notes }}</div>
                                <div class="text-[10px] text-slate-400">
                                    {{ h.changed_by }} · {{ h.created_at ? new Date(h.created_at).toLocaleString('id-ID') : '' }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
