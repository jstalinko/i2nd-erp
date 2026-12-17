const ROLE_SECTION_PRIORITY = {
    CASHIER: ['attendance', 'sales', 'inventory', 'catalog', 'operational', 'settings'],
    SALES: ['attendance', 'sales', 'inventory', 'catalog', 'operational', 'settings'],
    TECHNICIAN: ['attendance', 'service', 'inventory', 'catalog', 'operational', 'settings'],
    WAREHOUSE_STAFF: ['attendance', 'inventory', 'purchasing', 'catalog', 'operational', 'settings'],
    PURCHASING: ['attendance', 'purchasing', 'catalog', 'inventory', 'governance', 'operational', 'settings'],
    FINANCE: ['attendance', 'finance', 'governance', 'sales', 'purchasing', 'operational', 'settings'],
    AUDITOR: ['attendance', 'governance', 'finance', 'operational', 'sales', 'purchasing', 'inventory', 'service', 'catalog', 'settings'],
    BRANCH_MANAGER: ['attendance', 'operational', 'sales', 'inventory', 'service', 'purchasing', 'finance', 'governance', 'catalog', 'settings'],
    OWNER: ['operational', 'attendance', 'sales', 'inventory', 'purchasing', 'service', 'catalog', 'finance', 'governance', 'settings'],
    SUPER_ADMIN: ['operational', 'attendance', 'sales', 'inventory', 'purchasing', 'service', 'catalog', 'finance', 'governance', 'settings'],
    ADMIN: ['operational', 'attendance', 'sales', 'inventory', 'purchasing', 'service', 'catalog', 'finance', 'governance', 'settings'],
};

const DEFAULT_SECTION_ORDER = [
    'operational',
    'attendance',
    'sales',
    'inventory',
    'purchasing',
    'service',
    'catalog',
    'finance',
    'governance',
    'settings',
];

export const CATEGORY_STYLES = {
    operational: {
        dot: 'bg-indigo-500',
        iconBg: 'bg-indigo-50 text-indigo-600 group-hover:bg-indigo-600 group-hover:text-white',
        borderHover: 'hover:border-indigo-300',
    },
    attendance: {
        dot: 'bg-blue-600',
        iconBg: 'bg-blue-50 text-blue-600 group-hover:bg-blue-600 group-hover:text-white',
        borderHover: 'hover:border-blue-300',
    },
    sales: {
        dot: 'bg-emerald-500',
        iconBg: 'bg-emerald-50 text-emerald-600 group-hover:bg-emerald-600 group-hover:text-white',
        borderHover: 'hover:border-emerald-300',
    },
    inventory: {
        dot: 'bg-amber-500',
        iconBg: 'bg-amber-50 text-amber-600 group-hover:bg-amber-500 group-hover:text-white',
        borderHover: 'hover:border-amber-300',
    },
    purchasing: {
        dot: 'bg-sky-500',
        iconBg: 'bg-sky-50 text-sky-600 group-hover:bg-sky-600 group-hover:text-white',
        borderHover: 'hover:border-sky-300',
    },
    service: {
        dot: 'bg-violet-500',
        iconBg: 'bg-violet-50 text-violet-600 group-hover:bg-violet-600 group-hover:text-white',
        borderHover: 'hover:border-violet-300',
    },
    catalog: {
        dot: 'bg-teal-500',
        iconBg: 'bg-teal-50 text-teal-600 group-hover:bg-teal-600 group-hover:text-white',
        borderHover: 'hover:border-teal-300',
    },
    finance: {
        dot: 'bg-cyan-600',
        iconBg: 'bg-cyan-50 text-cyan-700 group-hover:bg-cyan-600 group-hover:text-white',
        borderHover: 'hover:border-cyan-300',
    },
    governance: {
        dot: 'bg-rose-500',
        iconBg: 'bg-rose-50 text-rose-600 group-hover:bg-rose-600 group-hover:text-white',
        borderHover: 'hover:border-rose-300',
    },
    settings: {
        dot: 'bg-slate-600',
        iconBg: 'bg-slate-100 text-slate-700 group-hover:bg-slate-800 group-hover:text-white',
        borderHover: 'hover:border-slate-400',
    },
};

export function buildPortalSections({ permissions = [], user = null }) {
    const can = (code) => permissions.includes('*') || permissions.includes(code);
    const canAny = (codes) => codes.some((code) => can(code));
    const roleCode = user?.role_code ?? null;
    const isFullAccess =
        Boolean(user?.is_admin) ||
        permissions.includes('*') ||
        roleCode === 'OWNER' ||
        roleCode === 'SUPER_ADMIN';

    const sectionsByKey = {};

    // Operasional
    const operationalItems = [
        {
            label: 'Dashboard KPI',
            subtitle: 'Ringkasan omzet & cabang',
            href: '/dashboard',
            icon: 'dashboard',
            keywords: 'dashboard beranda ringkasan kpi grafik omzet',
        },
    ];

    if (isFullAccess || canAny(['branches.manage', 'branches.view'])) {
        operationalItems.push({
            label: 'Cabang',
            subtitle: 'Daftar toko & outlet',
            href: '/branches',
            icon: 'branch',
            keywords: 'branch toko outlet lokasi',
        });
    }

    if (isFullAccess || canAny(['warehouses.manage', 'warehouses.view'])) {
        operationalItems.push({
            label: 'Gudang',
            subtitle: 'Gudang utama, toko & transit',
            href: '/warehouses',
            icon: 'warehouse',
            keywords: 'warehouse gudang transit store main',
        });
    }

    sectionsByKey.operational = {
        key: 'operational',
        title: 'Operasional',
        description: 'Ringkasan performa serta data cabang dan gudang',
        items: operationalItems,
    };

    // Absensi Karyawan (tersedia untuk seluruh karyawan aktif)
    sectionsByKey.attendance = {
        key: 'attendance',
        title: 'Absensi',
        description: 'Absen masuk & keluar dengan foto selfie dan validasi radius 100 m dari cabang',
        items: [
            {
                label: 'Absensi Karyawan',
                subtitle: 'Jam masuk, jam keluar & selfie GPS',
                href: '/attendances',
                icon: 'attendance',
                keywords: 'absensi kehadiran clock in clock out masuk keluar pulang selfie gps radius karyawan',
            },
        ],
    };

    // Penjualan & POS
    if (isFullAccess || canAny(['sales.view', 'sales.create', 'sales.return'])) {
        const salesItems = [];

        if (isFullAccess || can('sales.create')) {
            salesItems.push({
                label: 'Kasir POS',
                subtitle: 'Transaksi cepat & cetak struk',
                href: '/sales/pos',
                icon: 'pos',
                keywords: 'pos kasir checkout penjualan barcode imei split payment transaksi',
            });
        }

        if (isFullAccess || canAny(['sales.view', 'sales.create'])) {
            salesItems.push({
                label: 'Riwayat Penjualan',
                subtitle: 'Daftar invoice & nota',
                href: '/sales',
                icon: 'invoice',
                keywords: 'invoice nota struk transaksi penjualan riwayat',
            });
            salesItems.push({
                label: 'Pelanggan',
                subtitle: 'Database pembeli & kontak',
                href: '/sales/customers',
                icon: 'customers',
                keywords: 'customer pembeli member pelanggan',
            });
        }

        if (isFullAccess || can('sales.return') || roleCode === 'AUDITOR') {
            salesItems.push({
                label: 'Retur Penjualan',
                subtitle: 'Pengembalian & refund',
                href: '/sales/returns',
                icon: 'return',
                keywords: 'sale return refund pengembalian approval retur',
            });
        }

        if (salesItems.length > 0) {
            sectionsByKey.sales = {
                key: 'sales',
                title: 'Penjualan & POS',
                description: 'Kasir harian, nota penjualan, retur, dan pelanggan',
                items: salesItems,
            };
        }
    }

    // Inventori & IMEI
    if (isFullAccess || canAny(['inventory.view', 'inventory.adjust', 'transfer.create', 'transfer.approve'])) {
        const inventoryItems = [];

        if (isFullAccess || can('inventory.view')) {
            inventoryItems.push({
                label: 'Saldo Stok',
                subtitle: 'Stok tersedia & minimum',
                href: '/inventory/balances',
                icon: 'boxes',
                keywords: 'stock balance saldo stok threshold low stock',
            });
            inventoryItems.push({
                label: 'IMEI & Serial',
                subtitle: 'Lacak & scan nomor IMEI',
                href: '/inventory/serials',
                icon: 'barcode',
                keywords: 'serial number scan imei hp tracking',
            });
            inventoryItems.push({
                label: 'Kartu Stok',
                subtitle: 'Riwayat mutasi barang',
                href: '/inventory/movements',
                icon: 'movements',
                keywords: 'movement ledger kartu stok mutasi reversal',
            });
        }

        if (isFullAccess || canAny(['transfer.create', 'transfer.approve'])) {
            inventoryItems.push({
                label: 'Transfer Stok',
                subtitle: 'Kirim antar gudang/cabang',
                href: '/inventory/transfers',
                icon: 'transfer',
                keywords: 'transfer antar gudang cabang transit pengiriman',
            });
        }

        if (isFullAccess || canAny(['inventory.adjust', 'sales.create', 'transfer.create'])) {
            inventoryItems.push({
                label: 'Reservasi Stok',
                subtitle: 'Hold & booking unit',
                href: '/inventory/reservations',
                icon: 'reservation',
                keywords: 'reservation hold booking reservasi',
            });
        }

        if (isFullAccess || canAny(['inventory.adjust', 'inventory.approve'])) {
            inventoryItems.push({
                label: 'Stock Opname',
                subtitle: 'Hitung fisik & selisih',
                href: '/inventory/opnames',
                icon: 'opname',
                keywords: 'so opname hitung fisik selisih',
            });
            inventoryItems.push({
                label: 'Adjustment',
                subtitle: 'Penyesuaian saldo stok',
                href: '/inventory/adjustments',
                icon: 'adjustment',
                keywords: 'adjustment penyesuaian approval koreksi',
            });
        }

        if (inventoryItems.length > 0) {
            sectionsByKey.inventory = {
                key: 'inventory',
                title: 'Inventori & IMEI',
                description: 'Stok gudang, pelacakan IMEI, mutasi, transfer, dan opname',
                items: inventoryItems,
            };
        }
    }

    // Pembelian
    if (isFullAccess || canAny(['purchases.view', 'purchases.create', 'purchases.approve'])) {
        const purchasingItems = [
            {
                label: 'Purchase Order',
                subtitle: 'Buat & kelola PO supplier',
                href: '/purchasing/orders',
                icon: 'order',
                keywords: 'po beli pengadaan purchase order',
            },
            {
                label: 'Goods Receipt',
                subtitle: 'Penerimaan barang & IMEI',
                href: '/purchasing/receipts',
                icon: 'receipt',
                keywords: 'gr penerimaan barang imei goods receipt',
            },
        ];

        if (isFullAccess || canAny(['purchases.create', 'purchases.approve']) || roleCode === 'AUDITOR') {
            purchasingItems.unshift({
                label: 'Supplier',
                subtitle: 'Master vendor pemasok',
                href: '/purchasing/suppliers',
                icon: 'supplier',
                keywords: 'vendor pemasok supplier',
            });
            purchasingItems.push({
                label: 'Beli HP Bekas',
                subtitle: 'Trade-in & inspeksi QC',
                href: '/used-phones',
                icon: 'product',
                keywords: 'used phone trade in bekas second beli hp inspeksi imei',
            });
            purchasingItems.push({
                label: 'Retur Pembelian',
                subtitle: 'Retur barang ke supplier',
                href: '/purchasing/returns',
                icon: 'return',
                keywords: 'purchase return supplier retur pembelian',
            });
        }

        if (isFullAccess || canAny(['purchases.view', 'finance.view'])) {
            purchasingItems.push({
                label: 'Hutang Supplier',
                subtitle: 'Tagihan AP & jatuh tempo',
                href: '/purchasing/payables',
                icon: 'payable',
                keywords: 'ap invoice payable hutang supplier',
            });
        }

        sectionsByKey.purchasing = {
            key: 'purchasing',
            title: 'Pembelian & Pengadaan',
            description: 'Supplier, PO, penerimaan barang, beli HP bekas, dan hutang',
            items: purchasingItems,
        };
    }

    // Service & Perbaikan
    if (isFullAccess || canAny(['service.manage', 'audit.view'])) {
        sectionsByKey.service = {
            key: 'service',
            title: 'Service & Perbaikan',
            description: 'Penerimaan unit, diagnosa teknisi, sparepart, QC, dan garansi',
            items: [
                {
                    label: 'Tiket Service',
                    subtitle: 'Kelola antrian & perbaikan',
                    href: '/service/tickets',
                    icon: 'wrench',
                    keywords: 'service perbaikan reparasi hp teknisi qc garansi sparepart tiket',
                },
            ],
        };
    }

    // Katalog
    if (isFullAccess || canAny(['catalog.view', 'catalog.manage'])) {
        const catalogItems = [
            {
                label: 'Katalog Produk',
                subtitle: 'Daftar SKU, varian & harga',
                href: '/catalog/products',
                icon: 'product',
                keywords: 'product produk sku varian barcode import katalog',
            },
        ];

        if (isFullAccess || can('catalog.manage') || roleCode === 'AUDITOR') {
            catalogItems.push(
                {
                    label: 'Kategori',
                    subtitle: 'Struktur kategori produk',
                    href: '/catalog/categories',
                    icon: 'category',
                    keywords: 'category kategori produk',
                },
                {
                    label: 'Brand',
                    subtitle: 'Daftar merek perangkat',
                    href: '/catalog/brands',
                    icon: 'brand',
                    keywords: 'merek merk brand',
                },
                {
                    label: 'Unit',
                    subtitle: 'Satuan hitung barang',
                    href: '/catalog/units',
                    icon: 'unit',
                    keywords: 'satuan pcs unit',
                }
            );
        }

        sectionsByKey.catalog = {
            key: 'catalog',
            title: 'Katalog Produk',
            description: 'Master produk, varian, barcode, kategori, dan brand',
            items: catalogItems,
        };
    }

    // Keuangan & Akuntansi
    if (isFullAccess || canAny(['finance.view', 'finance.post', 'audit.view'])) {
        sectionsByKey.finance = {
            key: 'finance',
            title: 'Keuangan & Akuntansi',
            description: 'Laporan keuangan, jurnal, pelunasan AP/AR, biaya, dan kas/bank',
            items: [
                {
                    label: 'Laporan Keuangan',
                    subtitle: 'Laba rugi, neraca & arus kas',
                    href: '/finance/reports',
                    icon: 'chart',
                    keywords: 'laba rugi neraca trial balance general ledger cash flow aging gross profit keuangan',
                },
                {
                    label: 'Jurnal & Periode',
                    subtitle: 'Entri double-entry & tutup buku',
                    href: '/finance/journals',
                    icon: 'book',
                    keywords: 'journal entry double entry reversal closing periode akuntansi',
                },
                {
                    label: 'Pembayaran AP & AR',
                    subtitle: 'Pelunasan hutang & piutang',
                    href: '/finance/settlements',
                    icon: 'payable',
                    keywords: 'hutang piutang pelunasan split alokasi rekonsiliasi pembayaran',
                },
                {
                    label: 'Biaya Operasional',
                    subtitle: 'Catat & setujui pengeluaran',
                    href: '/finance/expenses',
                    icon: 'wallet',
                    keywords: 'expense biaya pengeluaran operasional approval',
                },
                {
                    label: 'Akun & Kas/Bank',
                    subtitle: 'Chart of accounts & rekening',
                    href: '/finance/accounts',
                    icon: 'company',
                    keywords: 'coa chart of accounts kas bank qris rekening',
                },
            ],
        };
    }

    // Laporan, Approval & Audit
    const governanceItems = [];
    if (isFullAccess || canAny(['reports.export', 'finance.view', 'audit.view'])) {
        governanceItems.push({
            label: 'Laporan Konsolidasi',
            subtitle: 'Analitik & ekspor CSV',
            href: '/reports',
            icon: 'chart',
            keywords: 'report laporan konsolidasi export csv imei sales inventory service purchasing',
        });
    }

    if (
        isFullAccess ||
        canAny([
            'purchases.approve',
            'inventory.approve',
            'transfer.approve',
            'sales.return',
            'finance.post',
            'audit.view',
            'users.manage',
            'roles.manage',
        ])
    ) {
        governanceItems.push({
            label: 'Approval Workflow',
            subtitle: 'Antrian persetujuan dokumen',
            href: '/governance/approvals',
            icon: 'roles',
            keywords: 'approval policy maker checker antrian persetujuan',
        });
    }

    if (isFullAccess || can('audit.view')) {
        governanceItems.push({
            label: 'Audit Trail',
            subtitle: 'Histori aktivitas sistem',
            href: '/governance/audit-logs',
            icon: 'security',
            keywords: 'audit log histori aktivitas keamanan kepatuhan',
        });
    }

    if (governanceItems.length > 0) {
        sectionsByKey.governance = {
            key: 'governance',
            title: 'Laporan, Approval & Audit',
            description: 'Konsolidasi laporan, persetujuan berjenjang, dan jejak audit',
            items: governanceItems,
        };
    }

    // Pengaturan & Akses
    const settingsItems = [];
    if (isFullAccess || canAny(['company.view', 'company.manage'])) {
        settingsItems.push({
            label: 'Perusahaan',
            subtitle: 'Profil, mata uang & zona waktu',
            href: '/settings/company',
            icon: 'company',
            keywords: 'company perusahaan settings timezone currency',
        });
    }

    if (isFullAccess || can('users.manage')) {
        settingsItems.push({
            label: 'Pengguna',
            subtitle: 'Akun staff & akses cabang',
            href: '/users',
            icon: 'users',
            keywords: 'user pengguna staff karyawan akses username',
        });
    }

    if (isFullAccess || can('roles.manage')) {
        settingsItems.push({
            label: 'Role & Permission',
            subtitle: 'Atur hak akses tiap posisi',
            href: '/roles',
            icon: 'roles',
            keywords: 'rbac role permission hak akses',
        });
    }

    settingsItems.push({
        label: 'Akun & Keamanan',
        subtitle: 'Username, password & sesi',
        href: '/account/sessions',
        icon: 'security',
        keywords: 'account akun profile username password ganti sandi session login perangkat keamanan',
    });

    sectionsByKey.settings = {
        key: 'settings',
        title: 'Pengaturan & Akun',
        description: 'Pengaturan profil, password, sesi aktif, dan administrasi akses',
        items: settingsItems,
    };

    const order = ROLE_SECTION_PRIORITY[roleCode] ?? DEFAULT_SECTION_ORDER;
    const orderedKeys = [
        ...order,
        ...Object.keys(sectionsByKey).filter((key) => !order.includes(key)),
    ];

    return orderedKeys
        .map((key) => sectionsByKey[key])
        .filter((section) => section && section.items.length > 0);
}
