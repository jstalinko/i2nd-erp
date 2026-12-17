<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import NavIcon from '../Components/NavIcon.vue';

const page = usePage();
const mobileMenuOpen = ref(false);
const switchingContext = ref(false);
const menuSearch = ref('');
const searchInputRef = ref(null);
const floatingTooltip = ref(null);

const STORAGE_COLLAPSED_KEY = 'i2ndstore.sidebar.collapsed_sections';
const STORAGE_SIDEBAR_MINI_KEY = 'i2ndstore.sidebar.collapsed';

function loadSidebarCollapsed() {
    try {
        return window.localStorage.getItem(STORAGE_SIDEBAR_MINI_KEY) === 'true';
    } catch {
        return false;
    }
}

const sidebarCollapsed = ref(typeof window !== 'undefined' ? loadSidebarCollapsed() : false);

function setSidebarCollapsed(value) {
    sidebarCollapsed.value = value;
    floatingTooltip.value = null;

    if (value && menuSearch.value !== '') {
        menuSearch.value = '';
    }

    try {
        window.localStorage.setItem(STORAGE_SIDEBAR_MINI_KEY, value ? 'true' : 'false');
    } catch {
        // Ignore storage errors in restricted environments
    }
}

function toggleSidebarCollapsed() {
    setSidebarCollapsed(!sidebarCollapsed.value);
}

async function openSidebarSearch() {
    setSidebarCollapsed(false);
    await nextTick();
    searchInputRef.value?.focus();
}

function showTooltip(event, label) {
    if (!sidebarCollapsed.value || !label) {
        return;
    }

    const rect = event.currentTarget.getBoundingClientRect();
    floatingTooltip.value = {
        label,
        top: rect.top + rect.height / 2,
    };
}

function hideTooltip() {
    floatingTooltip.value = null;
}

function loadCollapsedSections() {
    try {
        const raw = window.localStorage.getItem(STORAGE_COLLAPSED_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

// Default: empty array -> ALL sections OPEN by default
const collapsedSections = ref(typeof window !== 'undefined' ? loadCollapsedSections() : []);

function isSectionOpen(sectionKey) {
    if (menuSearch.value.trim() !== '') {
        return true;
    }
    return !collapsedSections.value.includes(sectionKey);
}

function toggleSection(sectionKey) {
    if (collapsedSections.value.includes(sectionKey)) {
        collapsedSections.value = collapsedSections.value.filter((k) => k !== sectionKey);
    } else {
        collapsedSections.value = [...collapsedSections.value, sectionKey];
    }

    try {
        window.localStorage.setItem(STORAGE_COLLAPSED_KEY, JSON.stringify(collapsedSections.value));
    } catch {
        // Ignore storage errors in restricted environments
    }
}

const user = computed(() => page.props.auth?.user ?? null);
const userInitials = computed(() => {
    const name = user.value?.name?.trim() ?? '';
    if (!name) {
        return '?';
    }
    const parts = name.split(/\s+/).filter(Boolean);
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }
    return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
});
const permissions = computed(() => page.props.auth?.permissions ?? []);
const activeContext = computed(() => page.props.activeContext ?? null);
const flashSuccess = computed(() => page.props.flash?.success ?? null);
const flashError = computed(() => page.props.flash?.error ?? null);
const currentYear = new Date().getFullYear();

function hasPermission(code) {
    return permissions.value.includes('*') || permissions.value.includes(code);
}

const selectedBranchId = ref(activeContext.value?.branch?.id ?? '');
const selectedWarehouseId = ref(activeContext.value?.warehouse?.id ?? '');

watch(
    () => activeContext.value,
    (ctx) => {
        selectedBranchId.value = ctx?.branch?.id ?? '';
        selectedWarehouseId.value = ctx?.warehouse?.id ?? '';
    },
    { deep: true }
);

const accessibleBranches = computed(() => activeContext.value?.accessible_branches ?? []);
const activeSelectableBranches = computed(() =>
    accessibleBranches.value.filter((branch) => branch.is_active)
);

const selectedBranchObj = computed(() =>
    accessibleBranches.value.find((branch) => Number(branch.id) === Number(selectedBranchId.value)) ?? null
);

const warehousesForSelectedBranch = computed(() =>
    (selectedBranchObj.value?.warehouses ?? []).filter((wh) => wh.is_active)
);

function handleBranchChange() {
    const firstActiveWarehouse = warehousesForSelectedBranch.value[0] ?? null;
    selectedWarehouseId.value = firstActiveWarehouse ? firstActiveWarehouse.id : '';
    submitContextSwitch();
}

function submitContextSwitch() {
    if (!selectedBranchId.value) {
        return;
    }

    switchingContext.value = true;
    router.post(
        '/context/switch',
        {
            branch_id: Number(selectedBranchId.value),
            warehouse_id: selectedWarehouseId.value ? Number(selectedWarehouseId.value) : null,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                switchingContext.value = false;
            },
        }
    );
}

function logout() {
    router.post('/logout');
}

const navSections = computed(() => {
    const sections = [
        {
            key: 'operational',
            title: 'Operasional',
            items: [
                { label: 'Portal Menu', href: '/', match: '/', exact: true, icon: 'portal', keywords: 'portal beranda home launcher menu utama' },
                { label: 'Dashboard', href: '/dashboard', match: '/dashboard', icon: 'dashboard', keywords: 'beranda ringkasan kpi' },
                { label: 'Cabang', href: '/branches', match: '/branches', icon: 'branch', keywords: 'branch toko outlet' },
                { label: 'Gudang', href: '/warehouses', match: '/warehouses', icon: 'warehouse', keywords: 'warehouse transit store main' },
            ],
        },
        {
            key: 'attendance',
            title: 'Absensi',
            items: [
                { label: 'Absensi', href: '/attendances', match: '/attendances', icon: 'attendance', keywords: 'absensi kehadiran clock in clock out masuk keluar pulang selfie gps radius karyawan' },
            ],
        },
    ];

    if (hasPermission('catalog.view') || hasPermission('catalog.manage')) {
        sections.push({
            key: 'catalog',
            title: 'Katalog',
            items: [
                { label: 'Katalog Produk', href: '/catalog/products', match: '/catalog/products', icon: 'product', keywords: 'product sku varian barcode import' },
                { label: 'Kategori', href: '/catalog/categories', match: '/catalog/categories', icon: 'category', keywords: 'category' },
                { label: 'Brand', href: '/catalog/brands', match: '/catalog/brands', icon: 'brand', keywords: 'merek merk' },
                { label: 'Unit', href: '/catalog/units', match: '/catalog/units', icon: 'unit', keywords: 'satuan pcs' },
            ],
        });
    }

    if (hasPermission('inventory.view') || hasPermission('inventory.adjust') || hasPermission('transfer.create') || hasPermission('transfer.approve')) {
        sections.push({
            key: 'inventory',
            title: 'Inventori & IMEI',
            items: [
                { label: 'Saldo Stok', href: '/inventory/balances', match: '/inventory/balances', icon: 'boxes', keywords: 'stock balance threshold low stock' },
                { label: 'IMEI & Serial', href: '/inventory/serials', match: '/inventory/serials', icon: 'barcode', keywords: 'serial number scan hp' },
                { label: 'Kartu Stok', href: '/inventory/movements', match: '/inventory/movements', icon: 'movements', keywords: 'movement ledger mutasi reversal' },
                { label: 'Transfer Stok', href: '/inventory/transfers', match: '/inventory/transfers', icon: 'transfer', keywords: 'transfer antar gudang cabang transit pengiriman' },
                { label: 'Reservasi Stok', href: '/inventory/reservations', match: '/inventory/reservations', icon: 'reservation', keywords: 'reservation hold booking' },
                { label: 'Stock Opname', href: '/inventory/opnames', match: '/inventory/opnames', icon: 'opname', keywords: 'so hitung fisik selisih' },
                { label: 'Adjustment', href: '/inventory/adjustments', match: '/inventory/adjustments', icon: 'adjustment', keywords: 'penyesuaian approval' },
            ],
        });
    }

    if (hasPermission('purchases.view') || hasPermission('purchases.create')) {
        sections.push({
            key: 'purchasing',
            title: 'Pembelian',
            items: [
                { label: 'Supplier', href: '/purchasing/suppliers', match: '/purchasing/suppliers', icon: 'supplier', keywords: 'vendor pemasok' },
                { label: 'Purchase Order', href: '/purchasing/orders', match: '/purchasing/orders', icon: 'order', keywords: 'po beli pengadaan' },
                { label: 'Goods Receipt', href: '/purchasing/receipts', match: '/purchasing/receipts', icon: 'receipt', keywords: 'gr penerimaan barang imei' },
                { label: 'Beli HP Bekas', href: '/used-phones', match: '/used-phones', icon: 'product', keywords: 'used phone trade in bekas second beli hp inspeksi imei' },
                { label: 'Retur Pembelian', href: '/purchasing/returns', match: '/purchasing/returns', icon: 'return', keywords: 'purchase return supplier' },
                { label: 'Hutang Supplier', href: '/purchasing/payables', match: '/purchasing/payables', icon: 'payable', keywords: 'ap invoice payable hutang' },
            ],
        });
    }

    if (hasPermission('sales.view') || hasPermission('sales.create') || hasPermission('sales.return')) {
        const salesItems = [];

        if (hasPermission('sales.create')) {
            salesItems.push({
                label: 'Kasir POS',
                href: '/sales/pos',
                match: '/sales/pos',
                icon: 'pos',
                keywords: 'pos kasir checkout penjualan barcode imei split payment',
            });
        }

        if (hasPermission('sales.view') || hasPermission('sales.create')) {
            salesItems.push({
                label: 'Riwayat Penjualan',
                href: '/sales',
                match: '/sales',
                exclude: ['/sales/pos', '/sales/returns', '/sales/customers'],
                icon: 'invoice',
                keywords: 'invoice nota struk transaksi penjualan',
            });
        }

        if (hasPermission('sales.view') || hasPermission('sales.return')) {
            salesItems.push({
                label: 'Retur Penjualan',
                href: '/sales/returns',
                match: '/sales/returns',
                icon: 'return',
                keywords: 'sale return refund pengembalian approval',
            });
        }

        if (hasPermission('sales.view') || hasPermission('sales.create')) {
            salesItems.push({
                label: 'Pelanggan',
                href: '/sales/customers',
                match: '/sales/customers',
                icon: 'customers',
                keywords: 'customer pembeli member',
            });
        }

        if (salesItems.length > 0) {
            sections.push({
                key: 'sales',
                title: 'Penjualan & POS',
                items: salesItems,
            });
        }
    }

    if (hasPermission('service.manage') || hasPermission('audit.view')) {
        sections.push({
            key: 'service',
            title: 'Service & Perbaikan',
            items: [
                {
                    label: 'Tiket Service',
                    href: '/service/tickets',
                    match: '/service/tickets',
                    icon: 'wrench',
                    keywords: 'service perbaikan reparasi hp teknisi qc garansi sparepart',
                },
            ],
        });
    }

    if (hasPermission('finance.view') || hasPermission('finance.post') || hasPermission('audit.view')) {
        sections.push({
            key: 'finance',
            title: 'Keuangan & Akuntansi',
            items: [
                { label: 'Laporan Keuangan', href: '/finance/reports', match: '/finance/reports', icon: 'chart', keywords: 'laba rugi neraca trial balance general ledger cash flow aging gross profit' },
                { label: 'Jurnal & Periode', href: '/finance/journals', match: '/finance/journals', icon: 'book', keywords: 'journal entry double entry reversal closing periode' },
                { label: 'Pembayaran AP & AR', href: '/finance/settlements', match: '/finance/settlements', icon: 'payable', keywords: 'hutang piutang pelunasan split alokasi rekonsiliasi' },
                { label: 'Biaya Operasional', href: '/finance/expenses', match: '/finance/expenses', icon: 'wallet', keywords: 'expense biaya pengeluaran approval' },
                { label: 'Akun & Kas/Bank', href: '/finance/accounts', match: '/finance/accounts', icon: 'company', keywords: 'coa chart of accounts kas bank qris' },
            ],
        });
    }

    sections.push({
        key: 'governance',
        title: 'Laporan, Approval & Audit',
        items: [
            { label: 'Laporan Konsolidasi', href: '/reports', match: '/reports', icon: 'chart', keywords: 'report export csv imei sales inventory service purchasing' },
            { label: 'Approval Workflow', href: '/governance/approvals', match: '/governance/approvals', icon: 'roles', keywords: 'approval policy maker checker antrian persetujuan' },
            ...(hasPermission('audit.view')
                ? [{ label: 'Audit Trail', href: '/governance/audit-logs', match: '/governance/audit-logs', icon: 'security', keywords: 'audit log histori aktivitas keamanan' }]
                : []),
        ],
    });

    const adminItems = [
        { label: 'Perusahaan', href: '/settings/company', match: '/settings/company', icon: 'company', keywords: 'company settings timezone currency' },
        { label: 'Website & Profil Publik', href: '/settings/public-website', match: '/settings/public-website', icon: 'store', keywords: 'website public api katalog profil cabang whatsapp slug' },
    ];

    if (hasPermission('users.manage')) {
        adminItems.push({ label: 'Pengguna', href: '/users', match: '/users', icon: 'users', keywords: 'user staff karyawan akses' });
    }

    if (hasPermission('roles.manage')) {
        adminItems.push({ label: 'Role & Permission', href: '/roles', match: '/roles', icon: 'roles', keywords: 'rbac hak akses' });
    }

    adminItems.push({
        label: 'Akun & Keamanan',
        href: '/account/sessions',
        match: '/account/sessions',
        icon: 'security',
        keywords: 'account profile username password session login perangkat keamanan',
    });

    sections.push({
        key: 'settings',
        title: 'Pengaturan & Akses',
        items: adminItems,
    });

    return sections;
});

const filteredNavSections = computed(() => {
    const query = menuSearch.value.trim().toLowerCase();
    if (query === '') {
        return navSections.value;
    }

    return navSections.value
        .map((section) => {
            const sectionMatches = section.title.toLowerCase().includes(query);
            const matchedItems = sectionMatches
                ? section.items
                : section.items.filter(
                      (item) =>
                          item.label.toLowerCase().includes(query) ||
                          (item.keywords && item.keywords.toLowerCase().includes(query))
                  );

            return {
                ...section,
                items: matchedItems,
            };
        })
        .filter((section) => section.items.length > 0);
});

function isActiveNav(item) {
    const match = typeof item === 'string' ? item : item.match;
    const exact = typeof item === 'object' && Boolean(item.exact);
    const excludes = typeof item === 'object' && Array.isArray(item.exclude) ? item.exclude : [];

    if (exact) {
        return page.url === match || page.url.startsWith(`${match}?`);
    }

    if (excludes.some((ex) => page.url === ex || page.url.startsWith(`${ex}/`) || page.url.startsWith(`${ex}?`))) {
        return false;
    }

    return page.url === match || page.url.startsWith(`${match}/`) || page.url.startsWith(`${match}?`);
}
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-900">
        <!-- Mobile menu backdrop -->
        <div
            v-if="mobileMenuOpen"
            class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden"
            @click="mobileMenuOpen = false"
        />

        <!-- Sidebar -->
        <aside
            :class="[
                'fixed inset-y-0 left-0 z-50 flex w-64 transform flex-col bg-slate-900 text-slate-100 transition-all duration-200 lg:translate-x-0',
                mobileMenuOpen ? 'translate-x-0' : '-translate-x-full',
                sidebarCollapsed ? 'lg:w-20' : 'lg:w-64',
            ]"
        >
            <div
                :class="[
                    'flex h-16 shrink-0 items-center justify-between border-b border-slate-800 px-5',
                    sidebarCollapsed ? 'lg:justify-center lg:px-0' : '',
                ]"
            >
                <Link
                    href="/"
                    :aria-label="sidebarCollapsed ? 'i2ndstore ERP' : undefined"
                    class="flex items-center gap-2.5 text-base font-bold tracking-tight text-white"
                    @mouseenter="showTooltip($event, 'i2ndstore ERP')"
                    @mouseleave="hideTooltip"
                >
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-500/20 text-indigo-400">
                        <NavIcon name="logo" size-class="h-5 w-5" />
                    </span>
                    <span :class="['truncate', sidebarCollapsed ? 'lg:hidden' : '']">i2ndstore ERP</span>
                </Link>
                <button
                    type="button"
                    class="rounded-md p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden"
                    @click="mobileMenuOpen = false"
                >
                    <span class="sr-only">Tutup menu</span>
                    <NavIcon name="close" size-class="h-5 w-5" />
                </button>
            </div>

            <div
                v-if="activeContext?.company"
                :class="[
                    'shrink-0 border-b border-slate-800 px-5 py-3 text-xs',
                    sidebarCollapsed ? 'lg:hidden' : '',
                ]"
            >
                <div class="font-semibold text-slate-200">{{ activeContext.company.name }}</div>
                <div class="mt-0.5 text-slate-400">
                    {{ activeContext.company.currency_code }} · {{ activeContext.company.timezone }}
                </div>
            </div>

            <!-- Sidebar menu search -->
            <div
                :class="[
                    'shrink-0 border-b border-slate-800 px-3 py-2.5',
                    sidebarCollapsed ? 'lg:px-2.5' : '',
                ]"
            >
                <div :class="['relative', sidebarCollapsed ? 'lg:hidden' : '']">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-slate-400">
                        <NavIcon name="search" size-class="h-3.5 w-3.5" />
                    </span>
                    <input
                        ref="searchInputRef"
                        v-model="menuSearch"
                        type="text"
                        aria-label="Cari menu"
                        placeholder="Cari menu..."
                        class="w-full rounded-lg border border-slate-700/80 bg-slate-800/80 py-1.5 pl-8 pr-7 text-xs text-slate-100 placeholder-slate-400 focus:border-indigo-400 focus:outline-none"
                    />
                    <button
                        v-if="menuSearch"
                        type="button"
                        class="absolute inset-y-0 right-0 flex items-center pr-2 text-slate-400 hover:text-white"
                        @click="menuSearch = ''"
                    >
                        <span class="sr-only">Hapus pencarian</span>
                        <NavIcon name="close" size-class="h-3.5 w-3.5" />
                    </button>
                </div>

                <button
                    v-if="sidebarCollapsed"
                    type="button"
                    aria-label="Cari menu"
                    class="hidden w-full items-center justify-center rounded-lg p-2 text-slate-400 transition-colors hover:bg-slate-800 hover:text-white lg:flex"
                    @click="openSidebarSearch"
                    @mouseenter="showTooltip($event, 'Cari menu')"
                    @mouseleave="hideTooltip"
                >
                    <NavIcon name="search" size-class="h-4 w-4" />
                </button>
            </div>

            <nav
                :class="[
                    'flex-1 space-y-4 overflow-y-auto px-3 py-3',
                    sidebarCollapsed ? 'lg:space-y-2 lg:px-2.5' : '',
                ]"
                @scroll="hideTooltip"
            >
                <div v-for="(section, sectionIndex) in filteredNavSections" :key="section.key" class="space-y-1">
                    <div
                        v-if="sidebarCollapsed && sectionIndex > 0"
                        class="mx-2 my-1.5 hidden border-t border-slate-800 lg:block"
                    />

                    <button
                        type="button"
                        :class="[
                            'flex w-full items-center justify-between rounded-md px-2.5 py-1.5 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-400 transition-colors hover:bg-slate-800/50 hover:text-slate-200',
                            sidebarCollapsed ? 'lg:hidden' : '',
                        ]"
                        :aria-expanded="isSectionOpen(section.key)"
                        @click="toggleSection(section.key)"
                    >
                        <span>{{ section.title }}</span>
                        <NavIcon
                            name="chevron"
                            :size-class="[
                                'h-3.5 w-3.5 text-slate-500 transition-transform duration-150',
                                isSectionOpen(section.key) ? 'rotate-0' : '-rotate-90',
                            ].join(' ')"
                        />
                    </button>

                    <div
                        :class="[
                            'space-y-0.5 pl-0.5',
                            isSectionOpen(section.key) ? 'block' : 'hidden',
                            sidebarCollapsed ? 'lg:block lg:pl-0' : '',
                        ]"
                    >
                        <Link
                            v-for="item in section.items"
                            :key="item.href"
                            :href="item.href"
                            :aria-label="sidebarCollapsed ? item.label : undefined"
                            :class="[
                                'group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                                sidebarCollapsed ? 'lg:justify-center lg:gap-0 lg:px-0 lg:py-2.5' : '',
                                isActiveNav(item)
                                    ? 'bg-slate-800 text-white shadow-xs'
                                    : 'text-slate-300 hover:bg-slate-800/60 hover:text-white',
                            ]"
                            @click="mobileMenuOpen = false; hideTooltip()"
                            @mouseenter="showTooltip($event, item.label)"
                            @mouseleave="hideTooltip"
                        >
                            <NavIcon
                                :name="item.icon"
                                :size-class="[
                                    'shrink-0 transition-colors',
                                    sidebarCollapsed ? 'h-4 w-4 lg:h-5 lg:w-5' : 'h-4 w-4',
                                    isActiveNav(item)
                                        ? 'text-indigo-400'
                                        : 'text-slate-400 group-hover:text-slate-200',
                                ].join(' ')"
                            />
                            <span :class="['truncate', sidebarCollapsed ? 'lg:hidden' : '']">{{ item.label }}</span>
                        </Link>
                    </div>
                </div>

                <div
                    v-if="filteredNavSections.length === 0"
                    :class="[
                        'rounded-lg border border-slate-800 bg-slate-800/40 px-3 py-4 text-center text-xs text-slate-400',
                        sidebarCollapsed ? 'lg:hidden' : '',
                    ]"
                >
                    Menu "{{ menuSearch }}" tidak ditemukan.
                </div>
            </nav>

            <div
                :class="[
                    'shrink-0 border-t border-slate-800 p-4',
                    sidebarCollapsed ? 'lg:px-2.5 lg:py-3' : '',
                ]"
            >
                <Link
                    v-if="user"
                    href="/account/sessions"
                    :aria-label="sidebarCollapsed ? `${user.name}${user.role_name ? ` (${user.role_name})` : ''}` : undefined"
                    :class="[
                        'mb-3 block rounded-lg p-1.5 -mx-1.5 text-xs transition-colors hover:bg-slate-800/70',
                        sidebarCollapsed ? 'lg:mx-0 lg:flex lg:justify-center lg:p-1' : '',
                    ]"
                    @click="mobileMenuOpen = false; hideTooltip()"
                    @mouseenter="showTooltip($event, `${user.name}${user.role_name ? ` (${user.role_name})` : ''}`)"
                    @mouseleave="hideTooltip"
                >
                    <div :class="sidebarCollapsed ? 'lg:hidden' : ''">
                        <div class="font-medium text-white">{{ user.name }}</div>
                        <div v-if="user.username" class="truncate font-medium text-indigo-300">@{{ user.username }}</div>
                        <div class="truncate text-slate-400">{{ user.email }}</div>
                        <span
                            v-if="user.role_name"
                            class="mt-1 inline-block rounded bg-emerald-500/20 px-2 py-0.5 text-[11px] font-medium text-emerald-300"
                        >
                            {{ user.role_name }}
                        </span>
                    </div>
                    <span
                        v-if="sidebarCollapsed"
                        class="hidden h-9 w-9 items-center justify-center rounded-lg bg-indigo-500/20 text-xs font-semibold text-indigo-300 lg:flex"
                    >
                        {{ userInitials }}
                    </span>
                </Link>
                <button
                    type="button"
                    :aria-label="sidebarCollapsed ? 'Keluar' : undefined"
                    :class="[
                        'flex w-full items-center justify-center gap-2 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-200 transition-colors hover:bg-slate-800',
                        sidebarCollapsed ? 'lg:px-0 lg:py-2' : '',
                    ]"
                    @click="logout"
                    @mouseenter="showTooltip($event, 'Keluar')"
                    @mouseleave="hideTooltip"
                >
                    <NavIcon
                        name="logout"
                        :size-class="sidebarCollapsed ? 'h-3.5 w-3.5 lg:h-4 lg:w-4' : 'h-3.5 w-3.5'"
                    />
                    <span :class="sidebarCollapsed ? 'lg:hidden' : ''">Keluar</span>
                </button>
            </div>
        </aside>

        <!-- Floating tooltip for desktop collapsed sidebar -->
        <div
            v-if="sidebarCollapsed && floatingTooltip"
            :style="{ top: `${floatingTooltip.top}px` }"
            class="pointer-events-none fixed left-[88px] z-50 hidden -translate-y-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-white shadow-lg ring-1 ring-slate-700/80 lg:block"
        >
            {{ floatingTooltip.label }}
        </div>

        <!-- Main content -->
        <div
            :class="[
                'transition-all duration-200',
                sidebarCollapsed ? 'lg:pl-20' : 'lg:pl-64',
            ]"
        >
            <!-- Header + Active Branch/Warehouse Context Bar -->
            <header class="sticky top-0 z-30 border-b border-slate-200 bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-slate-200 p-2 text-slate-600 hover:bg-slate-100 lg:hidden"
                            @click="mobileMenuOpen = true"
                        >
                            <span class="sr-only">Buka menu</span>
                            <NavIcon name="menu" size-class="h-5 w-5" />
                        </button>
                        <button
                            type="button"
                            class="hidden rounded-md border border-slate-200 p-2 text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 lg:inline-flex"
                            :title="sidebarCollapsed ? 'Perluas sidebar' : 'Perkecil sidebar'"
                            :aria-label="sidebarCollapsed ? 'Perluas sidebar' : 'Perkecil sidebar'"
                            :aria-expanded="!sidebarCollapsed"
                            @click="toggleSidebarCollapsed"
                        >
                            <NavIcon
                                :name="sidebarCollapsed ? 'sidebar-expand' : 'sidebar-collapse'"
                                size-class="h-5 w-5"
                            />
                        </button>
                        <div>
                            <div class="text-xs font-medium uppercase tracking-wider text-slate-500">
                                Konteks Aktif
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-900">
                                <span>
                                    {{ activeContext?.branch ? `${activeContext.branch.code} — ${activeContext.branch.name}` : 'Belum ada cabang aktif' }}
                                </span>
                                <span class="text-slate-300">/</span>
                                <span class="text-slate-700">
                                    {{ activeContext?.warehouse ? `${activeContext.warehouse.code} — ${activeContext.warehouse.name}` : 'Belum ada gudang aktif' }}
                                </span>
                                <span
                                    v-if="activeContext?.branch && !activeContext.branch.is_active"
                                    class="rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                                >
                                    Cabang Nonaktif (Read-Only)
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Multi-branch & warehouse switcher -->
                    <div
                        v-if="activeSelectableBranches.length > 0"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <select
                            v-model="selectedBranchId"
                            :disabled="switchingContext"
                            aria-label="Pilih cabang aktif"
                            class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-800 focus:border-slate-500 focus:outline-none"
                            @change="handleBranchChange"
                        >
                            <option
                                v-for="branch in activeSelectableBranches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.code }} — {{ branch.name }}
                            </option>
                        </select>

                        <select
                            v-if="warehousesForSelectedBranch.length > 0"
                            v-model="selectedWarehouseId"
                            :disabled="switchingContext"
                            aria-label="Pilih gudang aktif"
                            class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-800 focus:border-slate-500 focus:outline-none"
                            @change="submitContextSwitch"
                        >
                            <option
                                v-for="wh in warehousesForSelectedBranch"
                                :key="wh.id"
                                :value="wh.id"
                            >
                                {{ wh.code }} — {{ wh.name }} ({{ wh.type }})
                            </option>
                        </select>
                    </div>
                </div>
            </header>

            <!-- Flash alerts -->
            <div class="mx-auto max-w-7xl px-4 pt-4 sm:px-6">
                <div
                    v-if="flashSuccess"
                    class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
                >
                    {{ flashSuccess }}
                </div>
                <div
                    v-if="flashError"
                    class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
                >
                    {{ flashError }}
                </div>
            </div>

            <!-- Page body -->
            <main class="mx-auto max-w-7xl px-4 py-4 sm:px-6 lg:py-6">
                <slot />
            </main>

            <!-- Footer -->
            <footer class="border-t border-slate-200 bg-white px-4 py-4 sm:px-6">
                <p class="text-center text-xs text-slate-500">
                    COPYRIGHT (C) {{ currentYear }} I2ND STORE // PROVIDED BY : PT JEPARA SOLUSI TEKNOLOGI, ALL RIGHT RESERVED. // VERSION : 1.12.2026
                </p>
            </footer>
        </div>
    </div>
</template>
