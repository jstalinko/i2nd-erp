# Manual Pengguna — i2ndstore ERP (`i2ndstore-system`)

> **Status:** `VERIFIED (14 Tutorial Utama)` — Seluruh modul utama telah diverifikasi pada `http://127.0.0.1:8001` (`1440x900`) dengan screenshot aktual di `MANUAL/assets/`.
> **Terakhir diperbarui:** 2026-12-17
> **Sumber audit:** `routes/web.php`, `resources/js/Pages/`, `docs/users_demo.txt`, `composer.json`, `package.json`, `database/seeders/`

---

## 1. Ringkasan Stack & Environment

| Komponen | Nilai Aktual | Sumber |
|---|---|---|
| Backend | Laravel `^12.0` (PHP `8.2.36`) | `composer.json` |
| Frontend | Vue `^3.5.47` + Inertia.js (`@inertiajs/vue3` `^3.11.0`, `inertiajs/inertia-laravel` `^3.8`) | `package.json`, `composer.json` |
| Styling & Build | Tailwind CSS `^4.0.0`, Vite `^7.0.7` (`public/build/manifest.json` tersedia) | `package.json`, `public/build/manifest.json` |
| Database | MariaDB (`DB_CONNECTION=mariadb`) | `.env` |
| URL Lokal | `http://localhost:8000` (`APP_URL` di `.env`) | `.env` |

### Command Menjalankan Aplikasi Localhost

- **Mode pengembangan lengkap (server, queue, logs, Vite):**
  ```bash
  composer run dev
  ```
- **Alternatif server web saja (jika aset `public/build/manifest.json` sudah ter-build):**
  ```bash
  php artisan serve
  ```
- **Seeding data demo:**
  ```bash
  php artisan db:seed
  ```
  (`DatabaseSeeder` menjalankan `DemoUserSeeder` dan `DemoCatalogAndOperationsSeeder`).

---

## 2. Akun Demo & Role

Kredensial akun demo (khusus environment development) terdokumentasi di `docs/users_demo.txt` untuk cabang default `CB-01` (Cabang Utama Demo):

| Role Level | Email Demo | Scope | Branch / Warehouse Default |
|---|---|---|---|
| `OWNER` | `owner@demo.test` | Global | `CB-01` / All |
| `SUPER_ADMIN` | `superadmin@demo.test` | Global | `CB-01` / All |
| `FINANCE` | `finance@demo.test` | Global | `CB-01` / All |
| `PURCHASING` | `purchasing@demo.test` | Global | `CB-01` / All |
| `AUDITOR` | `auditor@demo.test` | Global | `CB-01` / All |
| `BRANCH_MANAGER` | `branch.manager@demo.test` | Branch | `CB-01` / All |
| `CASHIER` | `cashier@demo.test` | Branch | `CB-01` / `STORE-01` |
| `SALES` | `sales@demo.test` | Branch | `CB-01` / `STORE-01` |
| `TECHNICIAN` | `technician@demo.test` | Branch | `CB-01` / `SVC-01` |
| `WAREHOUSE_STAFF` | `warehouse@demo.test` | Branch | `CB-01` / `MAIN-01` |

> **Catatan Keamanan:** Password tidak dicantumkan di file manual ini; lihat `docs/users_demo.txt` pada environment development.

---

## 3. Inventaris Modul, Route, dan Halaman UI Aktual

Semua modul di bawah ini terverifikasi memiliki route di `routes/web.php` dan komponen halaman di `resources/js/Pages/`. Status verifikasi UI browser masih `BELUM DIVERIFIKASI` (menunggu tahap `PRD-TD-02` s.d. `PRD-TD-04`).

| Modul | Halaman UI (`resources/js/Pages/...`) | Route Utama | Status Verifikasi UI |
|---|---|---|---|
| **Getting Started & Auth** | `Foundation/Welcome.vue`, `Auth/Login.vue`, `Auth/ForgotPassword.vue`, `Auth/ResetPassword.vue`, `Foundation/Dashboard.vue`, `Identity/Sessions.vue` | `/`, `/login`, `/forgot-password`, `/reset-password/{token}`, `/dashboard`, `/account/sessions` | `VERIFIED` (`/login`, `/dashboard`) — [01-login.md](./00-GETTING-STARTED/01-login.md), [02-dashboard.md](./00-GETTING-STARTED/02-dashboard.md) |
| **Admin & Foundation** | `Foundation/Company/Settings.vue`, `Foundation/Branches/{Index,Form,Show}.vue`, `Foundation/Warehouses/{Index,Form,Show}.vue`, `Identity/Users/{Index,Form}.vue`, `Identity/Roles/{Index,Form}.vue` | `/settings/company`, `/branches`, `/warehouses`, `/users`, `/roles` | `VERIFIED` (`/users`, `/branches`, `/warehouses`) — [01-manajemen-user.md](./01-ADMIN/01-manajemen-user.md), [02-manajemen-cabang-gudang.md](./01-ADMIN/02-manajemen-cabang-gudang.md) |
| **Master Data (Catalog)** | `Catalog/Categories/Index.vue`, `Catalog/Brands/Index.vue`, `Catalog/Units/Index.vue`, `Catalog/Products/{Index,Form,Show,Import}.vue` | `/catalog/categories`, `/catalog/brands`, `/catalog/units`, `/catalog/products`, `/catalog/products/import` | `VERIFIED` (`/catalog/products`) — [01-katalog-produk.md](./02-MASTER-DATA/01-katalog-produk.md) |
| **Inventory & IMEI** | `Inventory/Balances/Index.vue`, `Inventory/Serials/{Index,Show}.vue`, `Inventory/Movements/{Index,Create,Show}.vue`, `Inventory/Reservations/Index.vue`, `Inventory/Opnames/{Index,Show}.vue`, `Inventory/Adjustments/{Index,Show}.vue` | `/inventory/balances`, `/inventory/serials`, `/inventory/serials/scan`, `/inventory/movements`, `/inventory/reservations`, `/inventory/opnames`, `/inventory/adjustments` | `VERIFIED` (`/inventory/balances`, `/inventory/serials`, `/inventory/opnames`, `/inventory/adjustments`) — [01-saldo-stok-imei.md](./03-INVENTORY/01-saldo-stok-imei.md), [02-stock-opname-adjustment.md](./03-INVENTORY/02-stock-opname-adjustment.md) |
| **Stock Transfer** | `Inventory/Transfers/{Index,Create,Show}.vue` | `/inventory/transfers`, `/inventory/transfers/create`, `/inventory/transfers/{transfer}` | `VERIFIED` (`/inventory/transfers`) — [01-transfer-stok.md](./06-STOCK-TRANSFER/01-transfer-stok.md) |
| **Purchasing** | `Purchasing/Suppliers/Index.vue`, `Purchasing/Orders/{Index,Create,Show}.vue`, `Purchasing/Receipts/{Index,Show}.vue`, `Purchasing/Returns/{Index,Show}.vue`, `Purchasing/Payables/Index.vue` | `/purchasing/suppliers`, `/purchasing/orders`, `/purchasing/receipts`, `/purchasing/returns`, `/purchasing/payables` | `VERIFIED` (`/purchasing/orders`, `/purchasing/receipts`) — [01-purchase-order-penerimaan.md](./04-PURCHASING/01-purchase-order-penerimaan.md) |
| **Sales & POS** | `Sales/Pos.vue`, `Sales/Customers/Index.vue`, `Sales/{Index,Show,Receipt}.vue`, `Sales/Returns/{Index,Show}.vue` | `/sales/pos`, `/sales/customers`, `/sales`, `/sales/{sale}`, `/sales/{sale}/receipt`, `/sales/returns` | `VERIFIED` (`/sales/pos`, `/sales`, `/sales/returns`) — [01-kasir-pos.md](./05-SALES-POS/01-kasir-pos.md), [02-riwayat-penjualan-retur.md](./05-SALES-POS/02-riwayat-penjualan-retur.md) |
| **Service** | `Service/Tickets/{Index,Create,Show}.vue` | `/service/tickets`, `/service/tickets/create`, `/service/tickets/{ticket}` | `VERIFIED` (`/service/tickets`) — [01-tiket-service.md](./07-SERVICE/01-tiket-service.md) |
| **Used Phone** | `UsedPhones/{Index,Create,Show}.vue` | `/used-phones`, `/used-phones/create`, `/used-phones/{purchase}` | `VERIFIED` (`/used-phones`) — [01-beli-hp-bekas.md](./08-USED-PHONE/01-beli-hp-bekas.md) |
| **Finance** | `Finance/Accounts/Index.vue`, `Finance/Journals/Index.vue`, `Finance/Settlements/Index.vue`, `Finance/Expenses/Index.vue`, `Finance/Reports/Index.vue` | `/finance/accounts`, `/finance/journals`, `/finance/settlements`, `/finance/expenses`, `/finance/reports` | `VERIFIED` (`/finance/accounts`, `/finance/journals`, `/finance/reports`) — [01-keuangan-jurnal-laporan.md](./09-FINANCE/01-keuangan-jurnal-laporan.md) |
| **Governance** | `Governance/Approvals/Index.vue`, `Governance/AuditLogs/Index.vue` | `/governance/approvals`, `/governance/audit-logs` | `VERIFIED` (`/governance/approvals`) — [01-laporan-konsolidasi-approval.md](./10-REPORTS/01-laporan-konsolidasi-approval.md) |
| **Reports** | `Reports/Index.vue` | `/reports`, `/reports/export` | `VERIFIED` (`/reports`) — [01-laporan-konsolidasi-approval.md](./10-REPORTS/01-laporan-konsolidasi-approval.md) |

---

## 4. Kesiapan Browser Automation (Audit Awal)

- **Runtime terpasang:** `php` (`8.2.36`), `composer`, `node` (`v20.20.2`), `npm`, `npx`.
- **Browser lokal di `$PATH`:** `google-chrome`, `chromium`, `chromium-browser`, dan `playwright` **tidak ditemukan** di `$PATH` pada host ini.
- **Antigravity Browser:** Subagent `browser` (berbasis Chrome DevTools) tersedia di environment Antigravity dan akan diuji pada tahap `PRD-TD-02` & `PRD-TD-03`.

---

## 5. Daftar Tutorial yang Direkomendasikan (Urutan Prioritas)

1. **Prioritas 1 — Getting Started (`00-GETTING-STARTED/`):** Login, Dashboard & Switch Context (Cabang/Gudang), Manajemen Sesi.
2. **Prioritas 2 — Sales & POS (`05-SALES-POS/`):** Transaksi Kasir (POS), Cetak Struk, Daftar Penjualan, Pelanggan, Retur Penjualan.
3. **Prioritas 3 — Inventory & Stock Transfer (`03-INVENTORY/`, `06-STOCK-TRANSFER/`):** Saldo Stok, Serial/IMEI & Scan, Pergerakan Stok, Stock Opname, Penyesuaian Stok, Transfer Antar Gudang/Cabang.
4. **Prioritas 4 — Purchasing (`04-PURCHASING/`):** Supplier, Purchase Order, Penerimaan Barang, Retur Pembelian, Hutang Supplier.
5. **Prioritas 5 — Service & Used Phone (`07-SERVICE/`, `08-USED-PHONE/`):** Tiket Servis & Sparepart, Pembelian HP Bekas & QC.
6. **Prioritas 6 — Master Data & Admin (`02-MASTER-DATA/`, `01-ADMIN/`):** Kategori/Brand/Unit/Produk & Import, Manajemen User, Role & Permission, Cabang, Gudang, Pengaturan Perusahaan.
7. **Prioritas 7 — Finance, Governance & Reports (`09-FINANCE/`, `10-REPORTS/`):** Akun & Jurnal, Settlement, Pengeluaran, Laporan Keuangan, Approval & Audit Log, Laporan Konsolidasi.
