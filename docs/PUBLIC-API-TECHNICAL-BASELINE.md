# Public API Technical Baseline — ERP Toko Handphone (`i2ndstore-system`)

**Phase:** PHASE 00 — Technical Discovery  
**Status:** Completed — Awaiting Review  
**Tanggal Audit:** 2026-12-17  
**Repository Root:** `/home/shn/workspace/i2ndstore-system`  
**Dokumen Acuan:** `PRD-PUBLIC-API-AND-WEBSITE.md`, `docs/prd/GEMINI.md`, `docs/DEPLOYMENT-AND-OPERATIONS-RUNBOOK.md`

> **Batasan Audit Phase 00:** Seluruh temuan pada dokumen ini bersumber langsung dari inspeksi kode, migration, konfigurasi, dan runtime ERP existing tanpa membuat endpoint API, tanpa menginisialisasi Nuxt di `./website`, tanpa mengubah skema database, dan tanpa memodifikasi fitur ERP yang sudah berjalan. Informasi yang belum ada pada codebase atau belum diputuskan ditandai eksplisit sebagai **`UNKNOWN`**.

---

## 1. Technical Stack

### 1.1. Runtime & Framework Versions (Verified)

| Komponen | Versi / Kondisi Aktual | Bukti |
| --- | --- | --- |
| PHP | `8.2.36` (CLI, OPcache, ionCube) | `php -v`, `composer.json` (`"php": "^8.2"`) |
| Backend Framework | Laravel `v12.77.0` (`laravel/framework: ^12.0`) | `composer.json`, `composer.lock`, `php artisan about` |
| ERP Frontend Stack | Inertia.js `v3.8.0` (`inertiajs/inertia-laravel`) + Vue `3.5.47` (`@inertiajs/vue3: ^3.11.0`) + Tailwind CSS `^4.0.0` + Vite `^7.0.7` | `composer.json`, `composer.lock`, `package.json` |
| Arbitrary-Precision Math | `brick/math` `0.14.8` (transitif via framework, dipakai langsung pada Model & Service ERP untuk `BigDecimal`) | `composer.lock`, `app/Models/StockBalance.php`, `app/Services/Inventory/StockLedgerService.php` |
| CORS Library | `fruitcake/php-cors` `v1.4.0` (bawaan Laravel 12; `config/cors.php` belum dipublish) | `composer.lock`, `config/` |
| Composer | `2.9.5` | `composer --version` |
| Node.js / npm | Node `v20.20.2` / npm `10.8.2` | `node -v`, `npm -v` |
| Database Driver Aktif | `mysql` (pada `.env` runtime via `php artisan about`); `.env.example` menyebut `mariadb` | `php artisan about`, `.env.example` |
| Cache / Queue / Session | `database` / `database` / `database` (Redis tidak aktif lokal) | `php artisan about` |
| Storage Link | `public/storage` berstatus **`NOT LINKED`**; `FILESYSTEM_DISK=local` (`storage/app/private`) | `php artisan about`, `config/filesystems.php` |
| Testing Framework | Pest `3.8.7` (`pestphp/pest`, `pestphp/pest-plugin-laravel`) di atas PHPUnit `11.5.56` | `composer.json`, `phpunit.xml`, `tests/Pest.php` |
| Code Formatter | Laravel Pint (`laravel/pint: ^1.24`) | `composer.json` |
| Website (`./website`) | Direktori ada namun **kosong** (belum ada aplikasi NuxtJS) | `ls -la website/` |

### 1.2. Cara Menjalankan Backend pada `http://localhost:8000`

- `APP_URL` lokal sudah mengarah ke `http://localhost:8000` (`php artisan about`).
- Menjalankan server backend saja (untuk konsumsi Public API oleh website Nuxt):
  ```bash
  php artisan serve --host=127.0.0.1 --port=8000
  ```
- Menjalankan full dev stack ERP (server port 8000 + queue listener + pail logs + Vite dev server):
  ```bash
  composer dev
  ```
- Status migrasi database lokal saat ini: seluruh **25 file migrasi** (3 bawaan Laravel + 22 migrasi domain ERP `2026_12_17_000001` s.d. `2026_12_17_000022`) berstatus **`Ran`** pada batch `[1]`.

---

## 2. Existing Architecture

ERP `i2ndstore-system` dibangun sebagai **Laravel 12 Modular Monolith** dengan pola arsitektur berlapis yang sangat rapi:

```text
routes/web.php (Inertia SPA + session auth)
   ├── app/Http/Controllers/{Domain}/   # Thin controllers (Catalog, Finance, Foundation, Governance, Identity, Inventory, Purchasing, Reports, Sales, Service, UsedPhone)
   ├── app/Http/Requests/{Domain}/      # Form Request validation
   ├── app/Http/Middleware/             # HandleInertiaRequests, EnsureUserIsActive
   ├── app/Services/{Domain}/           # Business logic, DB transactions, row locking, BigDecimal math
   ├── app/Policies/                    # Authorization policies per entitas
   ├── app/Models/                      # Eloquent models + scopes (forCompany, active, accessibleBy)
   ├── app/Enums/                       # PHP backed enums (ProductType, ProductCondition, SerialStatus, WarehouseType, dll.)
   └── config/erp.php                   # Business rules konfigurasi (POS, transfer, service, used_phone)
```

Karakteristik penting arsitektur existing:
1. **Multi-company ready (single DB):** Hampir semua tabel master dan transaksional memiliki `company_id`. Pada database lokal saat ini terdapat **1 perusahaan aktif** (`I2ND` — `i2ndstore Retail`), **9 cabang**, **13 gudang**, **9 produk**, **10 varian**, **11 serial**, dan **10 baris `stock_balances`**.
2. **Primary Key:** Seluruh tabel menggunakan auto-increment `BIGINT UNSIGNED` (`id`), **bukan UUID**.
3. **Timezone:** Database & aplikasi menyimpan waktu dalam `UTC` (`config/app.php`), sedangkan perusahaan menyimpan display timezone di `companies.timezone` (default `'Asia/Jakarta'`).
4. **Presisi Keuangan & Kuantitas:** Menggunakan `DECIMAL(15,2)` untuk uang, `DECIMAL(15,4)` untuk kuantitas stok, dan `Brick\Math\BigDecimal` di PHP (tanpa `float`).
5. **Immutable Ledgers:** `stock_movements`, `financial_transactions`, dan `audit_logs` bersifat append-only; koreksi dilakukan melalui reversal.
6. **Belum ada layer API publik:** Belum ada `routes/api.php`, `app/Http/Resources/`, `config/cors.php`, maupun controller/service publik.

---

## 3. Product Data Model

Sumber kebenaran katalog produk berada pada migrasi `2026_12_17_000008_create_catalog_master_tables.php` dan `2026_12_17_000009_create_products_variants_and_barcodes_tables.php`.

### 3.1. Relasi Entitas Katalog

```text
Company (1) ──< Category (self-referencing parent_id) (1) ──< Product (1) ──< ProductVariant (1) ──< ProductBarcode
Company (1) ──< Brand (1) ──────────────────────────────────< Product               │
Company (1) ──< Unit (1) ───────────────────────────────────────────────────────────┘
```

### 3.2. Struktur Tabel Aktual

#### `products` (`App\Models\Product`)
| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | `bigint unsigned` PK | Auto-increment (bukan UUID) |
| `company_id` | `bigint unsigned` FK | Referensi `companies.id` |
| `category_id` | `bigint unsigned` FK | Referensi `categories.id` |
| `brand_id` | `bigint unsigned` FK nullable | Referensi `brands.id` |
| `sku` | `varchar(80)` | Unik per `company_id` |
| `name` | `varchar(255)` | Nama produk |
| `product_type` | `varchar(20)` | Enum `App\Enums\ProductType`: `SERIALIZED` \| `QUANTITY` |
| `description` | `text` nullable | Deskripsi produk |
| `is_active` | `boolean` default `true` | Status aktif produk |
| `created_at` / `updated_at` | `timestamp` | UTC |

#### `product_variants` (`App\Models\ProductVariant`)
| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | `bigint unsigned` PK | Unit transaksi, harga, dan stok di ERP |
| `product_id` | `bigint unsigned` FK | Referensi `products.id` |
| `sku` | `varchar(80)` | Unik per `product_id` |
| `variant_name` | `varchar(255)` | Mis. `256GB Natural Titanium` |
| `color` | `varchar(80)` nullable | Warna varian |
| `capacity` | `varchar(80)` nullable | Kapasitas / storage varian |
| `condition` | `varchar(20)` default `'NEW'` | Enum `App\Enums\ProductCondition`: `NEW` \| `USED` \| `REFURBISHED` |
| `unit_id` | `bigint unsigned` FK | Referensi `units.id` (`PCS`, `BOX`, dll., `precision` 0..4) |
| `default_selling_price` | `decimal(15,2)` nullable | Satu-satunya sumber harga jual di ERP (`>= 0`) |
| `is_active` | `boolean` default `true` | Status aktif varian |

#### `categories` (`App\Models\Category`) & `brands` (`App\Models\Brand`)
- `categories`: `id`, `company_id`, `parent_id` (hierarkis), `name` (150), `code` (50, unik per company), `is_active`, timestamps.
- `brands`: `id`, `company_id`, `name` (150), `code` (50, unik per company), `is_active`, timestamps.
- `product_barcodes`: `id`, `company_id`, `product_variant_id`, `barcode` (120, unik per company), `barcode_type` (`EAN13`/`EAN8`/`UPC`/`CODE128`/`QR`/`INTERNAL`), `is_primary`.

### 3.3. Temuan Kritis & Gap Katalog terhadap PRD Public API

1. **Granularitas Product vs Variant:** Semua harga (`default_selling_price`), atribut fisik (`color`, `capacity`, `condition`), dan seluruh persediaan (`stock_balances`, `product_serials`) berada pada level **`product_variants`**, bukan `products`. Satu `Product` dapat memiliki banyak `ProductVariant` (termasuk varian `NEW` dan `USED`, atau warna/kapasitas berbeda dengan harga berbeda).
2. **Tidak ada kolom `slug`:** Tabel `products`, `categories`, dan `brands` **tidak memiliki kolom `slug`** (hanya `sku` / `code`). Status: **`UNKNOWN`** (perlu diputuskan apakah menambah kolom `slug` pada migrasi baru atau memakai fallback slug berbasis `sku`/`code`).
3. **Tidak ada foto/gambar produk:** Tabel `attachments` (`2026_12_17_000018`) saat ini menyimpan lampiran privat (`disk = 'local'`, `storage/app/private`) untuk `ServiceTicket` dan `UsedPhonePurchase` saja — **belum ada tabel/kolom gambar produk publik** (`products.image` / `product_images`). Status: **`UNKNOWN`**.
4. **Tidak ada spesifikasi terstruktur:** Selain `products.description` dan kolom `color`, `capacity`, `condition` pada `product_variants`, tidak ada kolom/tabel spesifikasi teknis produk. Status: **`UNKNOWN`**.
5. **Tidak ada flag `is_public` / `is_featured`:** Belum ada penanda apakah produk tertentu boleh tampil di katalog publik (mis. produk kategori `SPAREPART` internal service vs produk retail) atau penanda produk populer/rekomendasi. Status: **`UNKNOWN`**.

---

## 4. Branch Data Model

Sumber kebenaran struktur organisasi & gudang berada pada migrasi `2026_12_17_000001_create_companies_table.php`, `2026_12_17_000002_create_branches_table.php`, dan `2026_12_17_000003_create_warehouses_table.php`.

### 4.1. Struktur Tabel Aktual

#### `companies` (`App\Models\Company`)
- Kolom: `id`, `name`, `code` (unik), `legal_name`, `tax_number` (sensitif — **jangan diekspos publik**), `currency_code` (default `'IDR'`), `timezone` (default `'Asia/Jakarta'`), `locale` (default `'id_ID'`), `is_active`.
- **Gap terhadap `/api/v1/public-config`:** Belum ada kolom `logo`, `website_title`, `short_description`, `central_contact` (telepon/email/WhatsApp pusat), maupun `social_media`. Status: **`UNKNOWN`**.

#### `branches` (`App\Models\Branch`)
| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | `bigint unsigned` PK | Auto-increment |
| `company_id` | `bigint unsigned` FK | Referensi `companies.id` |
| `code` | `varchar(50)` | Unik per `company_id` (mis. `JPR`, `KDS`, `DMK`, `PTI`) |
| `name` | `varchar(255)` | Nama cabang |
| `address` | `text` | Alamat lengkap cabang |
| `city` | `varchar(100)` | Kota / Kabupaten |
| `province` | `varchar(100)` | Provinsi |
| `postal_code` | `varchar(20)` nullable | Kode pos |
| `phone` | `varchar(30)` nullable | Telepon cabang (di seeder berbentuk telepon kabel, mis. `0291-591001`) |
| `is_active` | `boolean` default `true` | Status aktif cabang |

#### `warehouses` (`App\Models\Warehouse`)
| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | `bigint unsigned` PK | Auto-increment |
| `branch_id` | `bigint unsigned` FK | Setiap gudang terikat tepat ke 1 cabang |
| `code` | `varchar(50)` | Unik per `branch_id` |
| `name` | `varchar(255)` | Nama gudang |
| `type` | `varchar(30)` | Enum `App\Enums\WarehouseType`: `STORE` \| `MAIN` \| `SERVICE` \| `TRANSIT` \| `RETURN` |
| `address` | `text` nullable | Alamat gudang |
| `is_active` | `boolean` default `true` | Status aktif gudang |

### 4.2. Gap Data Cabang terhadap PRD Public API

Field berikut yang dibutuhkan PRD **belum ada** pada tabel `branches`:
- `slug` — **`UNKNOWN`** (hanya tersedia `branches.code`)
- `whatsapp` — **`UNKNOWN`** (lihat Bagian 8)
- `latitude` & `longitude` — **`UNKNOWN`** (opsional di PRD untuk tautan Google Maps)
- `opening_hours` — **`UNKNOWN`** (opsional di PRD)
- `is_public` — **`UNKNOWN`** (saat ini hanya ada `is_active`)

---

## 5. Inventory Data Model

Sumber kebenaran inventory berada pada migrasi `000010` s.d. `000012` dan `000017` s.d. `000019`, dikelola oleh `App\Services\Inventory\StockLedgerService`, `StockReservationService`, `StockTransferService`, `StockAdjustmentService`, `StockOpnameService`, `PosSaleService`, `SaleReturnService`, dan `UsedPhonePurchaseService`.

### 5.1. Tabel Inventory Utama

1. **`stock_balances` (`App\Models\StockBalance`)** — Proyeksi saldo per `(warehouse_id, product_variant_id)` (unique):
   - `quantity` (`decimal(15,4)`, `>= 0`) — saldo fisik terproyeksi sesuai ledger `POSTED`
   - `reserved_quantity` (`decimal(15,4)`, `0 <= reserved_quantity <= quantity`) — jumlah yang sedang direservasi aktif
   - `avg_unit_cost` (`decimal(15,2)`) — **INTERNAL ONLY / SENSITIF** (Moving Weighted Average untuk `QUANTITY`, last cost untuk `SERIALIZED`)
   - `low_stock_threshold` (`decimal(15,4)` nullable, `>= 0`) — batas peringatan stok rendah per gudang & varian
2. **`product_serials` (`App\Models\ProductSerial`)** — Pelacakan per unit untuk produk `SERIALIZED`:
   - `company_id`, `product_variant_id`, `warehouse_id` (nullable saat `SOLD`/`UNDER_SERVICE`/`WRITTEN_OFF`)
   - `imei1` (unique), `imei2` (nullable unique), `serial_number` (nullable unique) — **SENSITIF / DILARANG DIEKSPOS PUBLIK**
   - `status` (`App\Enums\SerialStatus`):
     - `RECEIVED` — baru diterima / menunggu QC (mis. HP bekas dari `UsedPhonePurchaseService` saat `erp.used_phone.require_qc_before_available = true`)
     - `AVAILABLE` — **satu-satunya status yang boleh dijual**
     - `RESERVED` — sedang direservasi (`StockReservationService::reserve()`)
     - `IN_TRANSIT` — sedang dikirim antar gudang/cabang (`StockTransferService::ship()`)
     - `SOLD` — sudah terjual (`warehouse_id = null`)
     - `RETURNED` — barang retur penjualan menunggu inspeksi (`SaleReturnService::post()`)
     - `UNDER_SERVICE` — sedang dipakai/diproses service (`warehouse_id = null`)
     - `DEFECTIVE` — rusak / cacat
     - `WRITTEN_OFF` — dihapusbukukan (`warehouse_id = null`)
   - `condition` (`NEW`/`USED`/`REFURBISHED`), `unit_cost` (**SENSITIF**), `received_at`, `sold_at`
3. **`serial_identifiers`** — Tabel lookup unik global lintas `IMEI1`/`IMEI2`/`SERIAL` (**INTERNAL ONLY**).
4. **`stock_movements`, `stock_movement_items`, `stock_movement_serials`** — Ledger mutasi immutable (`RECEIPT`, `SALE`, `SALE_RETURN`, `TRANSFER_OUT`, `TRANSFER_IN`, `SERVICE_ISSUE`, `SERVICE_RETURN`, `USED_PURCHASE`, `ADJUSTMENT`, `REVERSAL`) (**INTERNAL ONLY**).
5. **`stock_reservations` (`App\Models\StockReservation`)** — Reservasi aktif (`ACTIVE`, `RELEASED`, `FULFILLED`, `EXPIRED`) yang dapat merujuk ke `product_variant_id` (untuk `QUANTITY`) dan opsional `product_serial_id` (untuk `SERIALIZED`), memiliki kolom `expires_at`.
6. **`stock_transfers` (+ items, serials, discrepancies)** — Transfer antar gudang via gudang bertipe `TRANSIT` (`TRANSFER_OUT` memindahkan stok dari gudang asal ke gudang `TRANSIT` + status serial `IN_TRANSIT`; `TRANSFER_IN` memindahkan dari `TRANSIT` ke gudang tujuan + status serial `AVAILABLE`).

### 5.2. Data Internal Sensitif yang WAJIB Dikecualikan dari Public API

- `product_serials`: `imei1`, `imei2`, `serial_number`, `unit_cost`, `received_at`, `sold_at`
- `serial_identifiers`: seluruh tabel
- `stock_balances`: `avg_unit_cost`
- `stock_movements` / `stock_movement_items` / `stock_opnames` / `stock_adjustments` / `stock_transfers`: seluruh detail internal
- `companies`: `tax_number`, `legal_name` (kecuali disetujui untuk halaman Tentang Kami)
- `suppliers`, `purchase_orders`, `goods_receipts`, `supplier_invoices`, `used_phone_purchases` (`offered_price`, `agreed_price`, data penjual)
- `customers`, `sales`, `payments`, `financial_transactions`, `expenses`, `service_tickets`
- `users`, `roles`, `permissions`, `audit_logs`, `approval_requests`
- `attachments` pada disk `local` (`storage/app/private`)

---

## 6. Available Stock Calculation

Ini adalah temuan paling krusial pada audit Phase 00 agar stok yang tampil di website **100% akurat dan konsisten dengan perilaku POS ERP**.

### 6.1. Temuan Kritis: Perbedaan Sumber Kebenaran untuk `SERIALIZED` vs `QUANTITY`

Pada codebase ERP aktual (terbukti di `app/Http/Controllers/Sales/PosController.php:84-119`, `app/Services/Sales/PosSaleService.php:198-222`, `app/Services/UsedPhone/UsedPhonePurchaseService.php:392-415`, dan `app/Services/Sales/SaleReturnService.php:292-300`):

1. **Produk `SERIALIZED` (HP Baru & HP Bekas):**
   - **JANGAN gunakan `stock_balances.quantity - stock_balances.reserved_quantity`!**
   - **Alasan:** `StockLedgerService` menaikkan `stock_balances.quantity` saat:
     - Pembelian HP bekas masuk dengan status serial `RECEIVED` (menunggu QC, **belum boleh dijual**).
     - Retur penjualan masuk dengan status serial `RETURNED` (menunggu inspeksi, **belum boleh dijual**).
     - Unit di gudang berstatus `DEFECTIVE` (rusak, **tidak boleh dijual** — `SerialStatus::isInActiveWarehouseStock()` mencakup `RECEIVED`, `AVAILABLE`, `RESERVED`, `RETURNED`, `DEFECTIVE`).
   - **Formula Akurat (sama persis dengan `PosController::index()` baris 89–94 & 116–118):**
     ```sql
     -- Available stock produk SERIALIZED per cabang & varian
     SELECT COUNT(*)
     FROM product_serials ps
     INNER JOIN warehouses w ON w.id = ps.warehouse_id
     INNER JOIN branches b ON b.id = w.branch_id
     WHERE ps.product_variant_id = :variant_id
       AND ps.status = 'AVAILABLE'
       AND w.is_active = 1
       AND w.type IN (:sellable_warehouse_types)
       AND b.is_active = 1
       AND b.company_id = :company_id
     ```
   - Dengan kondisi `ps.status = 'AVAILABLE'`, seluruh unit `RESERVED`, `RECEIVED` (QC), `IN_TRANSIT`, `RETURNED`, `UNDER_SERVICE`, `DEFECTIVE`, `SOLD`, dan `WRITTEN_OFF` **otomatis terkecualikan** tanpa mengekspos IMEI/serial sedikit pun.

2. **Produk `QUANTITY` (Aksesoris & Barang Non-Serial):**
   - **Formula Akurat (mengikuti `StockBalance::availableQuantity()` dan `PosController::index()` baris 118):**
     ```text
     warehouse_available = MAX(0, stock_balances.quantity - stock_balances.reserved_quantity)
     branch_available    = SUM(warehouse_available) untuk semua warehouse aktif bertipe sellable pada cabang aktif tersebut
     ```
   - Constraint database `stock_balances_qty_check` (`quantity >= 0 AND reserved_quantity >= 0 AND reserved_quantity <= quantity`) sudah menjamin saldo tidak negatif di MySQL/MariaDB/PostgreSQL; tetap terapkan guard `MAX(0, ...)` di query/service sebagai *defense-in-depth*.
   - Perhatikan bahwa `stock_balances.quantity` bertipe `DECIMAL(15,4)` (mendukung `units.precision` 0..4). Untuk respons publik, format angka harus menggunakan `BigDecimal` / integer saat `precision = 0` tanpa galat floating-point.

### 6.2. Filter Tipe Gudang (`WarehouseType`) yang Sangat Penting

`warehouses.type` memiliki 5 nilai: `STORE`, `MAIN`, `SERVICE`, `TRANSIT`, `RETURN`.
- **`TRANSIT`:** WAJIB dikecualikan — berisi stok dalam perjalanan transfer antar cabang (`StockTransferService::ship()`). Memasukkannya akan melanggar aturan PRD (barang in-transit tidak boleh dihitung tersedia).
- **`RETURN`:** WAJIB dikecualikan — gudang default penerimaan retur penjualan (`SaleReturnService::create()`).
- **`SERVICE`:** Secara default disarankan **dikecualikan** dari stok retail publik (berisi sparepart operasional service di `DemoCatalogAndOperationsSeeder`), namun sebaiknya **configurable** jika perusahaan menjual sparepart ke publik.
- **`STORE` & `MAIN`:** Pada database lokal saat ini, **8 dari 9 cabang hanya memiliki gudang bertipe `MAIN`** (`WarehouseSeeder.php` membuat `MAIN` untuk semua cabang), dan hanya 1 cabang yang memiliki `STORE`. Oleh karena itu, default sellable warehouse types yang paling kompatibel dengan data ERP aktual adalah **`['STORE', 'MAIN']`** (dibuat configurable di config). **Keputusan bisnis tetap perlu dikonfirmasi (`UNKNOWN`).**

### 6.3. Reservasi Stok & Kedaluwarsa (`stock_reservations`)

- `StockReservationService::reserve()` secara atomik menambahkan `stock_balances.reserved_quantity` (dan mengubah `product_serials.status = RESERVED` untuk produk serialized).
- **Temuan Gap:** Kolom `stock_reservations.expires_at` tersedia, namun **`routes/console.php` belum memiliki scheduled job** untuk melepaskan reservasi yang sudah melewati `expires_at`. Artinya, reservasi yang kedaluwarsa tetap mengurangi stok tersedia sampai dilepas manual melalui `StockReservationService::release()`. Ini perlu dicatat sebagai risiko akurasi stok publik.

### 6.4. Status Stok Publik (`available` / `low_stock` / `out_of_stock` / `unknown`)

- ERP sudah memiliki `stock_balances.low_stock_threshold` (`nullable`) dan helper `StockBalance::isLowStock()` (`available <= low_stock_threshold`).
- Karena `low_stock_threshold` bersifat opsional (bisa `null`) dan berada di level per-gudang, perlu konfigurasi fallback global (mis. `PUBLIC_API_LOW_STOCK_THRESHOLD`, default mis. `3`) agar status `low_stock` konsisten di level cabang/produk.

---

## 7. Public Pricing Source

- **Satu-satunya sumber harga jual di ERP:** `product_variants.default_selling_price` (`DECIMAL(15,2)`, nullable, constraint `>= 0`).
- **Mata uang:** `companies.currency_code` (saat ini `'IDR'`).
- **Yang TIDAK ada di ERP saat ini:**
  - Tidak ada kolom harga di tabel `products` (harga hanya ada di `product_variants`).
  - Tidak ada kolom `public_price` terpisah, harga promo website, maupun daftar harga per cabang (`branch_prices`). Status: **`UNKNOWN`**.
  - Tidak ada flag `is_price_public` pada produk/varian atau perusahaan. Status: **`UNKNOWN`**.
  - `config/erp.php` memiliki `pos.default_tax_percent` (`'0.00'`), sehingga belum dikonfirmasi apakah `default_selling_price` sudah final (*tax-inclusive*) untuk tampilan publik. Status: **`UNKNOWN`**.
- **Aturan Keamanan Harga:**
  - Jika `default_selling_price` bernilai `null` atau kebijakan publik menyembunyikan harga, API wajib mengembalikan `price: null` (website menampilkan "Hubungi admin").
  - **Dilarang keras** menggunakan `stock_balances.avg_unit_cost`, `product_serials.unit_cost`, `purchase_order_items.unit_price`, atau `used_phone_items.agreed_price` sebagai fallback harga.
- **Implikasi Multi-Variant pada Listing Produk:** Karena 1 `Product` bisa memiliki banyak `ProductVariant` dengan harga berbeda (mis. 128GB vs 256GB, atau `NEW` vs `USED`), API listing produk perlu menyepakati apakah menampilkan rentang harga (`min_price`–`max_price`) / harga mulai dari (`starting_price`) atau juga menyertakan daftar varian aktifnya.

---

## 8. Branch WhatsApp Source

- **Status saat ini: `UNKNOWN` / BELUM ADA DI SKEMA ERP.**
- Tabel `branches` saat ini hanya memiliki kolom `phone` (`varchar(30)`, nullable). Pada `database/seeders/BranchSeeder.php`, kolom `phone` diisi nomor telepon tetap/kantor cabang (contoh: `0291-591001`, `0291-437002`), **bukan** nomor WhatsApp format internasional `628xxxxxxxxxx`.
- Tabel `users` memiliki kolom `phone`, namun sesuai PRD Bagian 7.5 **dilarang keras** mengekspos nomor telepon pribadi karyawan sebagai kontak WhatsApp cabang.
- **Kebutuhan sebelum/pada Phase 03:**
  - Menambahkan field publik khusus cabang (minimal `whatsapp`, serta opsional `slug`, `latitude`, `longitude`, `opening_hours`, `is_public`), baik melalui migrasi kolom nullable baru pada `branches` (disertai input opsional di form edit Cabang ERP) **atau** tabel terpisah `branch_public_profiles` (1-to-1 ke `branches`) jika ingin sama sekali tidak menyentuh tabel `branches` existing.
  - Menerapkan normalisasi & validasi format internasional E.164 tanpa `+`/spasi/tanda baca (mis. `628xxxxxxxxxx`) di backend sebelum disimpan dan dikembalikan oleh Public API.

---

## 9. Existing API Infrastructure

| Aspek | Kondisi Saat Ini | Lokasi / Bukti |
| --- | --- | --- |
| Routing API | **Belum ada `routes/api.php`**. `bootstrap/app.php` hanya mendaftarkan `web`, `commands`, dan `health: '/up'`. | `bootstrap/app.php:10-14`, `routes/` |
| Health Check | Ada 2 endpoint internal: `/up` (bawaan Laravel) dan `GET /health` (`HealthCheckController` mengecek `SELECT 1` DB dan mengembalikan JSON `{status, checks, timestamp_utc}`). Belum ada `/api/v1/health`. | `routes/web.php:50`, `app/Http/Controllers/HealthCheckController.php` |
| Autentikasi & Middleware | Guard `web` berbasis session cookie (`config/auth.php`). Middleware global web menambahkan `HandleInertiaRequests`; route operasional memakai `['auth', 'active']` (`EnsureUserIsActive`) + `Gate::authorize('permission', ...)` dan Policies. **Tidak ada** Sanctum/Passport (dan tidak dibutuhkan untuk katalog publik read-only). | `bootstrap/app.php:15-22`, `routes/web.php:64`, `app/Providers/AppServiceProvider.php:30` |
| Response JSON Existing | Beberapa controller web (`ProductController`, `BranchController`, `StockBalanceController`, `PosController::scan`) mengembalikan JSON bila `$request->expectsJson() && !$request->header('X-Inertia')`, namun tetap terlindungi session `auth` dan tidak memiliki envelope standar maupun Eloquent API Resource (`app/Http/Resources/` belum ada). | `app/Http/Controllers/Catalog/ProductController.php:80` |
| CORS | `fruitcake/php-cors` `v1.4.0` sudah terpasang (built-in `HandleCors` di Laravel 12), namun **`config/cors.php` belum dipublish** sehingga origin `http://localhost:3000` belum diizinkan. | `config/`, `composer.lock` |
| Rate Limiting | `RateLimiter` baru dipakai manual di `AuthSessionController` (5x/60 detik untuk login) memakai `CACHE_STORE=database`. Belum ada named limiter API di `AppServiceProvider`. | `app/Http/Controllers/Foundation/AuthSessionController.php:47` |
| Exception Handling | `bootstrap/app.php:23-25` (`withExceptions`) masih kosong (perilaku default Laravel). Perlu custom JSON error renderer khusus path `api/v1/*` agar konsisten dengan kontrak error PRD tanpa memengaruhi halaman web/Inertia ERP. | `bootstrap/app.php:23` |
| Automated Testing | **71 test lulus (879 assertions) dalam 15.85s** via `php artisan test --compact`. Konfigurasi `phpunit.xml` memakai `sqlite :memory:`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`. | `phpunit.xml`, `tests/Feature/*` |

---

## 10. Recommended Implementation Approach

Strategi berikut dirancang agar **100% kompatibel dengan ERP existing**, tidak menduplikasi tabel stok, tidak memutus fitur ERP berjalan, dan siap di-deploy terpisah dari `./website`:

### 10.1. Isolasi Layer Public API di Root Laravel 12
- Aktifkan `api: __DIR__.'/../routes/api.php'` di `bootstrap/app.php` (stateless middleware group `api` — tanpa session cookie, tanpa CSRF, tanpa `HandleInertiaRequests`, tanpa `auth`).
- Kelompokkan seluruh endpoint di bawah prefix `/api/v1` dengan named rate limiter configurable (`throttle:public-api`, dan limiter lebih ketat untuk `/search` & `/availability`).
- Struktur folder baru yang terisolasi dari modul internal ERP:
  - `config/public_api.php` & `config/cors.php`
  - `routes/api.php` (atau `routes/api_v1.php` yang dimuat dari `routes/api.php`)
  - `app/Http/Controllers/Api/V1/*` (thin read-only controllers)
  - `app/Http/Requests/Api/V1/*` (validasi ketat query `q`, `page`, `per_page`, `sort`, `branch_id`, `category_id`, `brand`, `city`, `available_only`, `slug`)
  - `app/Http/Resources/Api/V1/*` (allowlist field publik — mencegah kebocoran kolom internal secara struktural)
  - `app/Services/PublicApi/*`:
    - `PublicCompanyResolver` (menentukan perusahaan publik aktif via `config('public_api.company_code')` / active company)
    - `PublicStockAvailabilityService` (**single source of truth** stok publik: `product_serials.status = 'AVAILABLE'` untuk `SERIALIZED`, dan `SUM(stock_balances.quantity - stock_balances.reserved_quantity)` untuk `QUANTITY`, hanya pada `warehouses.is_active = true` + `type IN config('public_api.sellable_warehouse_types')` + `branches.is_active = true`)
    - `PublicCatalogService` & `PublicBranchService`
  - `app/Support/ApiResponse.php` untuk format envelope `{success, message, data, meta}` dan `{success, message, errors, data}` + exception renderer khusus `$request->is('api/*')`.

### 10.2. Strategi Schema Tambahan yang Non-Breaking (Perlu Persetujuan sebelum Phase 02–03)
Karena beberapa field PRD belum ada di database ERP, diperlukan keputusan antara 2 pendekatan **additive-only** (tidak mengubah atau menghapus kolom existing):
- **Opsi A (Direkomendasikan — Kolom Additive Nullable + Backfill):**
  - Menambah kolom nullable `slug` (unique per company) pada `products`, `categories`, `brands`, `branches` (di-generate otomatis dari `name`/`code` saat simpan dan di-backfill lewat migrasi untuk data existing).
  - Menambah kolom nullable publik pada `branches`: `whatsapp`, `latitude`, `longitude`, `opening_hours` (JSON), `is_public` (default `true`).
  - Menambah tabel `product_images` (`product_id`, `product_variant_id` nullable, `disk`, `path`, `alt_text`, `sort_order`, `is_primary`) memakai disk `public` / S3 (bukan disk `local` privat milik `attachments`).
  - Menyimpan konfigurasi publik perusahaan (`website_title`, `short_description`, `logo_url`, `central_whatsapp`, `social_links`) di `config/public_api.php` terlebih dahulu pada fase 1 (atau kolom tambahan/tabel `company_public_settings` bila ingin diedit dari UI ERP).
- **Opsi B (Zero-Alter pada Tabel ERP Existing):**
  - Menyimpan metadata publik (`slug`, `whatsapp`, `latitude`, `longitude`, `opening_hours`, `is_public`) pada tabel ekstensi 1-to-1 terpisah (`branch_public_profiles`, `product_public_profiles`, `product_images`) sehingga definisi tabel ERP inti tetap 100% tidak berubah.

### 10.3. Penanganan Model `Product` vs `ProductVariant` di Public API
- Karena harga dan stok ERP berada di `product_variants`:
  - **`GET /api/v1/products` & `GET /api/v1/search`:** Mengembalikan item per `Product` aktif (yang punya minimal 1 `ProductVariant` aktif), dengan agregasi `availability` (`total_available`, `available_branches`) lintas varian aktif, `price` berupa objek rentang/mulai dari (`amount` = harga varian aktif termurah, opsional `min_amount`/`max_amount`), serta ringkasan jumlah varian atau daftar varian ringkas.
  - **`GET /api/v1/products/{slug}`:** Mengembalikan detail `Product` beserta array `variants[]` (masing-masing membawa `id`, `sku`, `variant_name`, `color`, `capacity`, `condition`, `price`, `availability`) agar pelanggan tahu persis perbedaan kapasitas/warna/kondisi (`NEW` vs `USED`).
  - **`GET /api/v1/products/{slug}/availability`:** Mendukung filter opsional `?variant_id=...` agar pelanggan dapat mengecek stok cabang baik secara agregat produk maupun per varian spesifik, lengkap dengan `meta.stock_as_of` (ISO-8601 timezone perusahaan) dan informasi kontak/WhatsApp cabang.

### 10.4. Keamanan, CORS, Caching & Deploy Terpisah
- **CORS:** Publish `config/cors.php` untuk path `['api/v1/*']`, `allowed_origins` dari `env('PUBLIC_API_ALLOWED_ORIGINS', 'http://localhost:3000')`, `allowed_methods => ['GET', 'OPTIONS']`, `supports_credentials => false`.
- **HTTP Caching:** Tambahkan header `Cache-Control` terukur:
  - `/branches`, `/categories`, `/brands`, `/public-config`: `public, max-age=300` (5 menit)
  - `/products`, `/products/{slug}`, `/search`: `public, max-age=30` (30 detik)
  - `/products/{slug}/availability`, `/stock-summary`: `no-store` atau `public, max-age=10` + `meta.stock_as_of` agar tidak menyajikan stok basi terlalu lama.
- **No Secret Leakage:** Pastikan `APP_DEBUG=false` di production dan custom exception handler tidak mengembalikan trace/SQL error pada `/api/v1/*`.

---

## 11. Risks and Blockers

### 11.1. Technical Risks & Blockers

| Prioritas | Risiko / Blocker | Dampak | Mitigasi / Keputusan yang Dibutuhkan |
| --- | --- | --- | --- |
| **Tinggi (Blocker Phase 03 & 07)** | **Tidak ada nomor WhatsApp cabang (`branches.whatsapp`)** — hanya ada `branches.phone` (telepon kabel). | Tombol CTA WhatsApp tidak dapat dibuat secara valid tanpa data nomor WhatsApp publik cabang. | Konfirmasi penambahan field `whatsapp` (Opsi A atau B) & format E.164 (`628...`). |
| **Tinggi (Blocker Phase 02 & 03)** | **Tidak ada kolom `slug`** pada `products`, `branches`, `categories`, `brands`, dan PK berupa integer (`id`), bukan UUID. | Endpoint PRD `/api/v1/products/{slug}` dan `/api/v1/branches/{slug}` serta SEO URL Nuxt membutuhkan slug unik yang stabil. | Konfirmasi migrasi penambahan `slug` (atau pemakaian `code`/`sku` sementara). |
| **Tinggi (Akurasi Stok)** | **`stock_balances` tidak mencerminkan stok sellable untuk produk `SERIALIZED`** (memasukkan unit `RECEIVED`/QC, `RETURNED`, dan `DEFECTIVE`). | Jika query hanya membaca `stock_balances`, website akan menampilkan unit rusak/belum QC sebagai "Tersedia". | Wajib gunakan `product_serials.status = 'AVAILABLE'` untuk `SERIALIZED` dan `stock_balances (quantity - reserved_quantity)` untuk `QUANTITY`. |
| **Tinggi (Akurasi Stok)** | **Definisi `WarehouseType` sellable belum dikonfirmasi** (`STORE`, `MAIN`, `SERVICE`, `TRANSIT`, `RETURN`). 8 dari 9 cabang di DB saat ini hanya memiliki gudang `MAIN`. | Jika hanya memakai `STORE`, 8 cabang akan selalu tampil stok 0; jika memasukkan `TRANSIT`/`RETURN`, stok jadi tidak valid. | Konfirmasi default `['STORE', 'MAIN']` dan apakah gudang `SERVICE` / kategori `SPAREPART` diekspos publik. |
| **Sedang–Tinggi (Desain API)** | **Hierarki `Product` vs `ProductVariant`** (harga, warna, kapasitas, kondisi `NEW`/`USED`, dan stok semuanya di level varian). | Kontrak JSON contoh di PRD hanya menampilkan 1 level `Product`; perlu penyesuaian agar harga & stok varian (`NEW` vs `USED`, 128GB vs 256GB) tidak membingungkan pelanggan. | Sepakati apakah listing produk agregat per `Product` dengan `variants[]` di detail, atau listing per `ProductVariant`. |
| **Sedang (Blocker Media)** | **Tidak ada tabel/storage gambar produk publik** dan `public/storage` berstatus `NOT LINKED`. | Website tidak memiliki gambar produk dari API (hanya placeholder). | Konfirmasi penambahan `product_images` (disk `public`/S3) atau `image: null` (placeholder) pada fase awal. |
| **Sedang (Akurasi Reservasi)** | **`stock_reservations.expires_at` tidak memiliki scheduled expiry job** di `routes/console.php`. | Reservasi yang sudah kedaluwarsa tetap menahan stok sehingga website menampilkan stok lebih rendah dari realitas. | Evaluasi penambahan scheduler release reservasi expired (di luar scope Phase 00; perlu persetujuan sebelum mengubah perilaku ERP). |
| **Sedang (Skalabilitas)** | **Rate limiter & cache masih memakai `CACHE_STORE=database`** (Redis belum terpasang di lingkungan lokal). | Traffic tinggi pada `/api/v1/search` dan `/availability` dapat menambah beban tulis tabel `cache` pada database operasional ERP. | Di lokal cukup `database`; untuk production sangat disarankan Redis agar rate limiting & cache tidak membebani DB ERP. |
| **Rendah–Sedang (Multi-Company)** | **ERP mendukung multi-company (`company_id`),** sedangkan Public API tidak memiliki login/konteks user. | Jika suatu saat ada >1 company aktif di database, query publik harus tahu company mana yang dilayani. | Konfigurasi eksplisit `PUBLIC_API_COMPANY_CODE` (default company aktif pertama jika hanya 1). |

### 11.2. Business Decisions Needed Before Phase 01–04 (Merujuk PRD Bagian 19)

Sebelum implementasi endpoint dimulai, mohon konfirmasi keputusan berikut:
1. **Tampilan Harga Publik:** Apakah `product_variants.default_selling_price` boleh ditampilkan langsung ke publik? Jika ya, apakah berlaku untuk semua kategori (termasuk `USED-PHONE` dan `SPAREPART`) atau hanya kategori tertentu?
2. **Tampilan Jumlah Stok:** Apakah angka pasti (`available_stock: 3`) boleh ditampilkan ke publik, atau hanya status (`available` / `low_stock` / `out_of_stock`)?
3. **Gudang & Kategori Publik:** Apakah stok publik dihitung dari gudang bertipe **`STORE` + `MAIN`** (mengecualikan `SERVICE`, `TRANSIT`, `RETURN`)? Apakah kategori `SPAREPART` ikut tampil di website publik?
4. **Granularitas Katalog (`Product` vs `ProductVariant`):** Apakah `/api/v1/products` dikelompokkan per `Product` (dengan `variants[]` dan rentang harga) atau ditampilkan per `ProductVariant`?
5. **Strategi Penambahan Field Publik (`slug`, `whatsapp`, `latitude`, `longitude`, `opening_hours`, `is_public`, `product_images`):** Apakah disetujui menggunakan **Opsi A** (kolom additive nullable pada tabel existing + tabel `product_images`) atau **Opsi B** (tabel profil publik terpisah)?
6. **Public Config (`/api/v1/public-config`):** Apakah metadata website (logo, judul, deskripsi, kontak pusat, sosial media) cukup dikelola via environment/config (`config/public_api.php`) pada fase 1, atau perlu halaman pengaturan di UI ERP?
7. **Visibilitas Cabang:** Apakah seluruh cabang dengan `is_active = true` langsung tampil di publik, atau perlu flag eksplisit `is_public`?


---

## 12. Confirmed Decisions (Locked — 2026-12-17)

Keputusan bisnis & arsitektur berikut telah dikonfirmasi oleh stakeholder dan menjadi acuan wajib untuk **PHASE 01 s.d. PHASE 10**:

| No | Area Keputusan | Keputusan Terkunci | Implikasi Teknis |
| --- | --- | --- | --- |
| 1 | Strategi Metadata Publik Toko/Cabang | **Tabel profil toko/cabang terpisah** (**Opsi B**) | Tidak mengubah struktur tabel `branches` / `products` inti ERP; metadata publik (`slug`, `whatsapp`, `latitude`, `longitude`, `opening_hours`, `is_public`, dll.) disimpan pada tabel profil publik terpisah (1-to-1) yang berelasi ke tabel inti ERP. |
| 2 | Tampilan Harga & Status Stok | **Tampilkan harga publik** (`product_variants.default_selling_price`) + **cukup label status ketersediaan** (mis. `"Tersedia"` / `"Stok Terbatas"` / `"Tidak Tersedia"`). | `price` ditampilkan (atau `null` → `"Hubungi admin"` jika belum diset); `stock_status` & label status ditampilkan per produk/varian/cabang. |
| 3 | Visibilitas Angka Stok | **Tidak perlu menampilkan hitungan angka stok** | Public API **tidak mengekspos** jumlah unit numerik (`available_stock` / `total_available` tidak ditampilkan ke publik); hanya mengembalikan status ketersediaan (`available` / `low_stock` / `out_of_stock`) dan penanda boolean `in_stock`. Perhitungan internal tetap 100% mengikuti formula akurat ERP (`product_serials.status = 'AVAILABLE'` untuk `SERIALIZED`, `stock_balances.quantity - reserved_quantity` untuk `QUANTITY` pada gudang aktif `STORE`/`MAIN`). |
| 4 | Granularitas Produk | **Kelompokkan per `Product` dengan array `variants[]`** | Listing produk menampilkan ringkasan produk + rentang/harga mulai + status ketersediaan; detail produk & availability menyertakan `variants[]` (warna, kapasitas, kondisi `NEW`/`USED`/`REFURBISHED`, harga, dan status ketersediaan per cabang). |
| 5 | Pengelolaan Konfigurasi & Profil Publik | **Tersedia UI di Pengaturan ERP** | Pengaturan website publik (`/api/v1/public-config`), profil publik cabang (WhatsApp, jam buka, peta, slug, status publik), dan profil/gambar publik produk dikelola langsung melalui modul Pengaturan pada ERP (dengan proteksi RBAC existing). |
