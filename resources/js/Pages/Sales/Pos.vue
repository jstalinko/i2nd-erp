<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    warehouses: { type: Array, required: true },
    selectedWarehouseId: { type: Number, default: null },
    selectedBranchId: { type: Number, default: null },
    customers: { type: Array, required: true },
    paymentMethods: { type: Array, required: true },
    financialAccounts: { type: Array, required: true },
    catalogItems: { type: Array, required: true },
    posConfig: { type: Object, required: true },
    canApproveDiscount: { type: Boolean, default: false },
    canPost: { type: Boolean, default: false },
});

function generateIdempotencyKey() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return `pos-${crypto.randomUUID()}`;
    }
    return `pos-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

const warehouseId = ref(props.selectedWarehouseId ?? '');
const scanCode = ref('');
const scanLoading = ref(false);
const scanFeedback = ref(null);
const scanError = ref(null);
const catalogSearch = ref('');

const cart = ref([]);
const customerId = ref('');
const allowCredit = ref(false);
const notes = ref('');
const idempotencyKey = ref(generateIdempotencyKey());

const payments = ref(
    props.paymentMethods.length > 0
        ? [{ payment_method_id: props.paymentMethods[0].id, financial_account_id: '', amount: '' }]
        : []
);

const checkoutForm = useForm({
    branch_id: props.selectedBranchId,
    warehouse_id: props.selectedWarehouseId,
    customer_id: null,
    idempotency_key: idempotencyKey.value,
    allow_credit: false,
    notes: '',
    items: [],
    payments: [],
});

watch(
    () => props.selectedWarehouseId,
    (newVal) => {
        warehouseId.value = newVal ?? '';
        cart.value = [];
        idempotencyKey.value = generateIdempotencyKey();
    }
);

const selectedWarehouseObj = computed(() =>
    props.warehouses.find((w) => Number(w.id) === Number(warehouseId.value)) ?? null
);

function changeWarehouse() {
    if (!warehouseId.value) return;
    router.get('/sales/pos', { warehouse_id: warehouseId.value }, { preserveState: false });
}

const filteredCatalog = computed(() => {
    const q = catalogSearch.value.trim().toLowerCase();
    if (!q) return props.catalogItems;
    return props.catalogItems.filter(
        (item) =>
            item.product_name.toLowerCase().includes(q) ||
            item.sku.toLowerCase().includes(q) ||
            (item.variant_name && item.variant_name.toLowerCase().includes(q)) ||
            item.available_serials.some((s) => s.imei1.toLowerCase().includes(q))
    );
});

function formatMoney(val) {
    const num = Number(val || 0);
    return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(num);
}

function addQuantityItem(variant) {
    const existing = cart.value.find((row) => row.product_variant_id === variant.id && row.tracking_type !== 'SERIALIZED');
    if (existing) {
        existing.quantity = String(Number(existing.quantity || 0) + 1);
    } else {
        cart.value.push({
            key: `v-${variant.id}-${Date.now()}`,
            product_variant_id: variant.id,
            sku: variant.sku,
            product_name: variant.product_name,
            variant_name: variant.variant_name,
            tracking_type: variant.tracking_type,
            quantity: '1',
            unit_price: String(variant.default_selling_price || '0.00'),
            discount_amount: '0',
            tax_amount: '0',
            serials: [],
        });
    }
}

function addSerializedUnit(variant, serial) {
    const alreadyInCart = cart.value.some((row) => row.serials.some((s) => s.id === serial.id));
    if (alreadyInCart) {
        scanError.value = `IMEI ${serial.imei1} sudah ada di keranjang.`;
        return;
    }

    const existing = cart.value.find((row) => row.product_variant_id === variant.id && row.tracking_type === 'SERIALIZED');
    if (existing) {
        existing.serials.push(serial);
        existing.quantity = String(existing.serials.length);
    } else {
        cart.value.push({
            key: `s-${variant.id}-${Date.now()}`,
            product_variant_id: variant.id,
            sku: variant.sku,
            product_name: variant.product_name,
            variant_name: variant.variant_name,
            tracking_type: 'SERIALIZED',
            quantity: '1',
            unit_price: String(variant.default_selling_price || '0.00'),
            discount_amount: '0',
            tax_amount: '0',
            serials: [serial],
        });
    }
}

function removeSerialFromRow(row, serialId) {
    row.serials = row.serials.filter((s) => s.id !== serialId);
    row.quantity = String(row.serials.length);
    if (row.serials.length === 0) {
        cart.value = cart.value.filter((r) => r.key !== row.key);
    }
}

function removeCartRow(key) {
    cart.value = cart.value.filter((r) => r.key !== key);
}

async function handleScan() {
    const code = scanCode.value.trim();
    if (!code || !warehouseId.value) return;

    scanLoading.value = true;
    scanError.value = null;
    scanFeedback.value = null;

    try {
        const res = await fetch(`/sales/pos/scan?warehouse_id=${encodeURIComponent(warehouseId.value)}&code=${encodeURIComponent(code)}`, {
            headers: { Accept: 'application/json' },
        });
        const data = await res.json();

        if (!res.ok) {
            scanError.value = data.errors?.code?.[0] || data.message || 'Item tidak ditemukan atau tidak tersedia.';
            return;
        }

        if (data.kind === 'serial') {
            addSerializedUnit(data.variant, data.serial);
            scanFeedback.value = `Ditambahkan: ${data.variant.product_name} (IMEI: ${data.serial.imei1})`;
            scanCode.value = '';
        } else if (data.kind === 'variant') {
            addQuantityItem(data.variant);
            scanFeedback.value = `Ditambahkan: ${data.variant.product_name} (${data.variant.sku}) — stok tersedia: ${Number(data.available_quantity)}`;
            scanCode.value = '';
        } else if (data.kind === 'serialized_variant') {
            catalogSearch.value = data.variant.sku;
            scanFeedback.value = `Produk serial ${data.variant.product_name} ditemukan. Silakan pilih IMEI spesifik di daftar katalog.`;
            scanCode.value = '';
        }
    } catch {
        scanError.value = 'Gagal menghubungi server scan.';
    } finally {
        scanLoading.value = false;
    }
}

function rowLineTotal(row) {
    const qty = Number(row.quantity || 0);
    const price = Number(row.unit_price || 0);
    const disc = Number(row.discount_amount || 0);
    const tax = Number(row.tax_amount || 0);
    return Math.max(0, qty * price - disc + tax);
}

const subtotal = computed(() =>
    cart.value.reduce((acc, row) => acc + Number(row.quantity || 0) * Number(row.unit_price || 0), 0)
);
const discountTotal = computed(() =>
    cart.value.reduce((acc, row) => acc + Number(row.discount_amount || 0), 0)
);
const taxTotal = computed(() =>
    cart.value.reduce((acc, row) => acc + Number(row.tax_amount || 0), 0)
);
const grandTotal = computed(() => Math.max(0, subtotal.value - discountTotal.value + taxTotal.value));

const discountPercent = computed(() => {
    if (subtotal.value <= 0) return 0;
    return (discountTotal.value / subtotal.value) * 100;
});

const discountExceedsLimit = computed(
    () => discountPercent.value > Number(props.posConfig.max_discount_percent_without_approval || 10) && !props.canApproveDiscount
);

const totalPaid = computed(() => payments.value.reduce((acc, p) => acc + Number(p.amount || 0), 0));
const remainingDue = computed(() => Math.max(0, grandTotal.value - totalPaid.value));
const changeTotal = computed(() => Math.max(0, totalPaid.value - grandTotal.value));

function addPaymentRow() {
    const defaultMethod = props.paymentMethods[payments.value.length % props.paymentMethods.length] ?? props.paymentMethods[0];
    payments.value.push({
        payment_method_id: defaultMethod ? defaultMethod.id : '',
        financial_account_id: '',
        amount: remainingDue.value > 0 ? remainingDue.value.toFixed(2) : '',
    });
}

function removePaymentRow(index) {
    payments.value.splice(index, 1);
}

function fillExactPayment() {
    if (payments.value.length === 0 && props.paymentMethods.length > 0) {
        payments.value.push({ payment_method_id: props.paymentMethods[0].id, financial_account_id: '', amount: '' });
    }
    if (payments.value.length > 0) {
        const otherPaid = payments.value.slice(0, -1).reduce((acc, p) => acc + Number(p.amount || 0), 0);
        const rem = Math.max(0, grandTotal.value - otherPaid);
        payments.value[payments.value.length - 1].amount = rem.toFixed(2);
    }
}

function submitCheckout() {
    if (!selectedWarehouseObj.value || cart.value.length === 0) return;

    checkoutForm.branch_id = selectedWarehouseObj.value.branch_id;
    checkoutForm.warehouse_id = selectedWarehouseObj.value.id;
    checkoutForm.customer_id = customerId.value ? Number(customerId.value) : null;
    checkoutForm.idempotency_key = idempotencyKey.value;
    checkoutForm.allow_credit = Boolean(allowCredit.value && props.posConfig.allow_credit_sales);
    checkoutForm.notes = notes.value;
    checkoutForm.items = cart.value.map((row) => ({
        product_variant_id: row.product_variant_id,
        quantity: String(row.quantity),
        unit_price: Number(row.unit_price || 0).toFixed(2),
        discount_amount: Number(row.discount_amount || 0).toFixed(2),
        tax_amount: Number(row.tax_amount || 0).toFixed(2),
        ...(row.tracking_type === 'SERIALIZED' ? { serial_ids: row.serials.map((s) => s.id) } : {}),
    }));
    checkoutForm.payments = payments.value
        .filter((p) => Number(p.amount || 0) > 0 && p.payment_method_id)
        .map((p) => ({
            payment_method_id: Number(p.payment_method_id),
            financial_account_id: p.financial_account_id ? Number(p.financial_account_id) : null,
            amount: Number(p.amount).toFixed(2),
        }));

    checkoutForm.post('/sales/pos/checkout', {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Kasir POS" />

    <AppLayout>
        <div class="space-y-4">
            <!-- Header bar -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Kasir POS</h1>
                    <p class="mt-0.5 text-sm text-slate-600">
                        Scan barcode/IMEI, split payment, dan cetak struk instan.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <select
                        v-model="warehouseId"
                        aria-label="Pilih gudang POS"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-800"
                        @change="changeWarehouse"
                    >
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">
                            {{ w.branch_code }} / {{ w.code }} — {{ w.name }}
                        </option>
                    </select>
                    <Link
                        href="/sales"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Riwayat Invoice
                    </Link>
                </div>
            </div>

            <!-- Main 2-column POS grid -->
            <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                <!-- Left: Scanner + Quick Catalog -->
                <div class="space-y-4 lg:col-span-7">
                    <!-- Barcode / IMEI scanner -->
                    <form
                        class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs"
                        @submit.prevent="handleScan"
                    >
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Scan Barcode / SKU / IMEI
                        </label>
                        <div class="mt-2 flex gap-2">
                            <input
                                v-model="scanCode"
                                type="text"
                                autofocus
                                placeholder="Scan atau ketik IMEI / Barcode / SKU lalu tekan Enter..."
                                class="flex-1 rounded-lg border border-slate-300 px-3 py-2.5 font-mono text-sm focus:border-indigo-500 focus:outline-none"
                            />
                            <button
                                type="submit"
                                :disabled="scanLoading || !warehouseId"
                                class="rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                            >
                                {{ scanLoading ? 'Mencari...' : 'Scan' }}
                            </button>
                        </div>
                        <p v-if="scanFeedback" class="mt-2 text-xs font-medium text-emerald-700">{{ scanFeedback }}</p>
                        <p v-if="scanError" class="mt-2 text-xs font-medium text-rose-600">{{ scanError }}</p>
                    </form>

                    <!-- Catalog Picker -->
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-sm font-semibold text-slate-900">Katalog Stok Gudang Aktif</h2>
                            <input
                                v-model="catalogSearch"
                                type="text"
                                placeholder="Cari produk, SKU, atau IMEI..."
                                class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs sm:w-64"
                            />
                        </div>

                        <div class="mt-3 max-h-[520px] space-y-2 overflow-y-auto pr-1">
                            <div
                                v-for="item in filteredCatalog"
                                :key="item.id"
                                class="rounded-lg border border-slate-200 p-3 hover:border-slate-300"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <div class="font-medium text-slate-900">
                                            {{ item.product_name }}
                                            <span v-if="item.variant_name" class="text-slate-500">({{ item.variant_name }})</span>
                                        </div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                            <span class="font-mono">{{ item.sku }}</span>
                                            <span
                                                :class="[
                                                    'rounded px-1.5 py-0.5 text-[10px] font-semibold',
                                                    item.tracking_type === 'SERIALIZED'
                                                        ? 'bg-indigo-100 text-indigo-800'
                                                        : 'bg-slate-100 text-slate-700',
                                                ]"
                                            >
                                                {{ item.tracking_type }}
                                            </span>
                                            <span>
                                                Stok: <strong class="text-slate-800">{{ Number(item.available_quantity) }} {{ item.unit_code }}</strong>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono text-sm font-semibold text-slate-900">
                                            Rp {{ formatMoney(item.default_selling_price) }}
                                        </span>
                                        <button
                                            v-if="item.tracking_type !== 'SERIALIZED'"
                                            type="button"
                                            :disabled="Number(item.available_quantity) <= 0"
                                            class="rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-slate-800 disabled:opacity-40"
                                            @click="addQuantityItem(item)"
                                        >
                                            + Keranjang
                                        </button>
                                    </div>
                                </div>

                                <!-- Serialized unit picker -->
                                <div
                                    v-if="item.tracking_type === 'SERIALIZED'"
                                    class="mt-2 border-t border-slate-100 pt-2"
                                >
                                    <div v-if="item.available_serials.length > 0" class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="serial in item.available_serials"
                                            :key="serial.id"
                                            type="button"
                                            class="rounded border border-indigo-200 bg-indigo-50 px-2 py-1 font-mono text-[11px] text-indigo-800 hover:bg-indigo-100"
                                            @click="addSerializedUnit(item, serial)"
                                        >
                                            + {{ serial.imei1 }}
                                        </button>
                                    </div>
                                    <p v-else class="text-xs text-slate-400">Tidak ada unit IMEI AVAILABLE di gudang ini.</p>
                                </div>
                            </div>

                            <div v-if="filteredCatalog.length === 0" class="py-8 text-center text-sm text-slate-500">
                                Tidak ada produk ditemukan.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Cart & Split Payment -->
                <div class="space-y-4 lg:col-span-5">
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                            <h2 class="text-base font-semibold text-slate-900">
                                Keranjang ({{ cart.length }} item)
                            </h2>
                            <button
                                v-if="cart.length > 0"
                                type="button"
                                class="text-xs font-medium text-rose-600 hover:underline"
                                @click="cart = []; idempotencyKey = generateIdempotencyKey()"
                            >
                                Kosongkan
                            </button>
                        </div>

                        <!-- Server Validation Errors -->
                        <div
                            v-if="Object.keys(checkoutForm.errors).length > 0"
                            class="mt-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800"
                        >
                            <div v-for="(msg, field) in checkoutForm.errors" :key="field">{{ msg }}</div>
                        </div>

                        <!-- Cart Rows -->
                        <div class="mt-3 max-h-72 space-y-3 overflow-y-auto pr-1">
                            <div
                                v-for="row in cart"
                                :key="row.key"
                                class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 text-xs"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <div class="font-semibold text-slate-900">{{ row.product_name }}</div>
                                        <div class="font-mono text-[11px] text-slate-500">{{ row.sku }}</div>
                                    </div>
                                    <button
                                        type="button"
                                        class="text-rose-600 hover:underline"
                                        @click="removeCartRow(row.key)"
                                    >
                                        Hapus
                                    </button>
                                </div>

                                <div v-if="row.serials.length > 0" class="mt-2 flex flex-wrap gap-1">
                                    <span
                                        v-for="s in row.serials"
                                        :key="s.id"
                                        class="inline-flex items-center gap-1 rounded bg-indigo-100 px-1.5 py-0.5 font-mono text-[10px] text-indigo-800"
                                    >
                                        {{ s.imei1 }}
                                        <button type="button" class="font-bold text-indigo-600 hover:text-rose-600" @click="removeSerialFromRow(row, s.id)">×</button>
                                    </span>
                                </div>

                                <div class="mt-2 grid grid-cols-3 gap-2">
                                    <div>
                                        <label class="text-[10px] text-slate-500">Qty</label>
                                        <input
                                            v-model="row.quantity"
                                            type="number"
                                            min="1"
                                            step="1"
                                            :disabled="row.tracking_type === 'SERIALIZED'"
                                            class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono text-xs disabled:bg-slate-100"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-[10px] text-slate-500">Harga</label>
                                        <input
                                            v-model="row.unit_price"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono text-xs"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-[10px] text-slate-500">Diskon (Rp)</label>
                                        <input
                                            v-model="row.discount_amount"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            class="mt-0.5 w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono text-xs"
                                        />
                                    </div>
                                </div>
                                <div class="mt-2 text-right font-mono font-semibold text-slate-900">
                                    Subtotal: Rp {{ formatMoney(rowLineTotal(row)) }}
                                </div>
                            </div>

                            <div v-if="cart.length === 0" class="py-8 text-center text-sm text-slate-400">
                                Scan barang atau pilih produk dari katalog untuk memulai transaksi.
                            </div>
                        </div>

                        <!-- Customer & Notes -->
                        <div class="mt-4 grid grid-cols-1 gap-2 border-t border-slate-100 pt-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-700">Pelanggan (Opsional)</label>
                                <select
                                    v-model="customerId"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-xs"
                                >
                                    <option value="">Walk-in Customer</option>
                                    <option v-for="c in customers" :key="c.id" :value="c.id">
                                        {{ c.name }} {{ c.phone ? `(${c.phone})` : '' }}
                                    </option>
                                </select>
                            </div>
                            <input
                                v-model="notes"
                                type="text"
                                placeholder="Catatan struk (opsional)..."
                                class="block w-full rounded-lg border border-slate-300 px-3 py-1.5 text-xs"
                            />
                        </div>

                        <!-- Totals -->
                        <div class="mt-4 space-y-1.5 border-t border-slate-200 pt-3 text-sm">
                            <div class="flex justify-between text-slate-600">
                                <span>Subtotal</span>
                                <span class="font-mono">Rp {{ formatMoney(subtotal) }}</span>
                            </div>
                            <div class="flex justify-between text-slate-600">
                                <span>Diskon ({{ discountPercent.toFixed(1) }}%)</span>
                                <span class="font-mono text-rose-600">- Rp {{ formatMoney(discountTotal) }}</span>
                            </div>
                            <div v-if="taxTotal > 0" class="flex justify-between text-slate-600">
                                <span>Pajak</span>
                                <span class="font-mono">Rp {{ formatMoney(taxTotal) }}</span>
                            </div>
                            <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-bold text-slate-900">
                                <span>Grand Total</span>
                                <span class="font-mono">Rp {{ formatMoney(grandTotal) }}</span>
                            </div>
                            <div
                                v-if="discountExceedsLimit"
                                class="rounded-md bg-amber-50 px-2.5 py-1.5 text-xs font-medium text-amber-800"
                            >
                                Diskon melebihi batas kasir ({{ posConfig.max_discount_percent_without_approval }}%) — perlu approval manager.
                            </div>
                        </div>

                        <!-- Split Payment Builder -->
                        <div class="mt-4 space-y-2 border-t border-slate-200 pt-3">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wide text-slate-600">
                                    Pembayaran (Split Payment)
                                </span>
                                <div class="flex gap-2">
                                    <button
                                        type="button"
                                        class="text-xs font-medium text-indigo-600 hover:underline"
                                        @click="fillExactPayment"
                                    >
                                        Uang Pas
                                    </button>
                                    <button
                                        type="button"
                                        class="text-xs font-medium text-slate-700 hover:underline"
                                        @click="addPaymentRow"
                                    >
                                        + Metode
                                    </button>
                                </div>
                            </div>

                            <div v-for="(p, idx) in payments" :key="idx" class="flex items-center gap-2">
                                <select
                                    v-model="p.payment_method_id"
                                    class="w-32 rounded-lg border border-slate-300 px-2 py-1.5 text-xs"
                                >
                                    <option v-for="m in paymentMethods" :key="m.id" :value="m.id">
                                        {{ m.name }}
                                    </option>
                                </select>
                                <input
                                    v-model="p.amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    placeholder="Nominal"
                                    class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5 font-mono text-xs"
                                />
                                <button
                                    v-if="payments.length > 1"
                                    type="button"
                                    class="text-xs text-rose-600 hover:underline"
                                    @click="removePaymentRow(idx)"
                                >
                                    ×
                                </button>
                            </div>

                            <label
                                v-if="posConfig.allow_credit_sales"
                                class="flex items-center gap-2 pt-1 text-xs text-slate-700"
                            >
                                <input v-model="allowCredit" type="checkbox" class="rounded border-slate-300" />
                                <span>Izinkan Penjualan Kredit / Piutang Pelanggan</span>
                            </label>

                            <div class="space-y-1 rounded-lg bg-slate-50 p-2.5 text-xs">
                                <div class="flex justify-between">
                                    <span class="text-slate-600">Total Dibayar</span>
                                    <span class="font-mono font-semibold text-slate-900">Rp {{ formatMoney(totalPaid) }}</span>
                                </div>
                                <div v-if="remainingDue > 0" class="flex justify-between text-rose-700">
                                    <span>Kurang Bayar</span>
                                    <span class="font-mono font-semibold">Rp {{ formatMoney(remainingDue) }}</span>
                                </div>
                                <div v-if="changeTotal > 0" class="flex justify-between text-emerald-700">
                                    <span>Kembalian</span>
                                    <span class="font-mono font-semibold">Rp {{ formatMoney(changeTotal) }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Submit Checkout -->
                        <button
                            type="button"
                            :disabled="!canPost || cart.length === 0 || checkoutForm.processing"
                            class="mt-4 w-full rounded-lg bg-indigo-600 px-4 py-3 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                            @click="submitCheckout"
                        >
                            {{ checkoutForm.processing ? 'Memproses Checkout...' : `Bayar & Posting Invoice (Rp ${formatMoney(grandTotal)})` }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
