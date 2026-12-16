# Technical Baseline — ERP Toko HP Multi-Cabang (`i2ndstore-system`)

Dokumen ini menyajikan hasil audit kondisi repository saat ini beserta perbandingannya terhadap arsitektur target pada `docs/prd/GEMINI.md`, `docs/prd/PRD-00-PRODUCT-BRIEF.md`, dan paket `PRD-01` s.d. `PRD-12`. Seluruh temuan bersumber langsung dari file, konfigurasi, dan pemeriksaan runtime pada workspace `/home/shn/workspace/i2ndstore-system` tanpa melakukan perubahan kode aplikasi.

---

## 1. Kondisi Repository Saat Ini

Repository **tidak kosong**, melainkan berisi **skeleton proyek Laravel 12 standar** yang baru diinisialisasi beserta paket dokumentasi PRD di `docs/prd/`. Belum ada implementasi fitur domain ERP, autentikasi, maupun stack frontend Vue 3 + Inertia.js.

### 1.1. Version Control & Lokasi Dokumen Panduan

- **Git repository:** Belum diinisialisasi (`git status` mengembalikan `fatal: not a git repository`).
- **Lokasi `GEMINI.md`:** File `GEMINI.md` **tidak ada di root repository**; file ditemukan di `docs/prd/GEMINI.md`. (Sebagai catatan, `docs/prd/README.md` baris 44–45 & 57 menyarankan `GEMINI.md` diletakkan di root repository.)
- **Dokumen PRD tersedia lengkap** di `docs/prd/`: `README.md`, `GEMINI.md`, `GEMINI_START_PROMPT.md`, dan `PRD-00` s.d. `PRD-12`.

### 1.2. Runtime Environment & Stack

| Komponen | Kondisi Saat Ini | Bukti |
| --- | --- | --- |
| PHP | `8.2.36` (CLI, OPcache, ionCube) | `php -v`, `composer.json` (`"php": "^8.2"`) |
| Composer | `2.9.5` | `composer --version` |
| Node.js / npm | Node `v20.20.2`, npm `10.8.2` | `node -v`, `npm -v` |
| Backend Framework | Laravel `v12.77.0` (`laravel/framework: ^12.0`) | `composer.json`, `composer.lock`, `php artisan about` |
| Frontend Build Tool | Vite `7.3.8` + `laravel-vite-plugin` `2.1.0` | `package.json`, `package-lock.json`, `vite.config.js` |
| CSS Framework | Tailwind CSS `4.3.5` + `@tailwindcss/vite` `4.3.5` | `package.json`, `resources/css/app.css`, `vite.config.js` |
| JS Framework / SPA | **Belum terpasang** (hanya vanilla JS + `axios` `1.22.0`) | `package.json`, `resources/js/app.js` |
| Ekstensi PHP DB & Media | `pdo_mysql`, `mysqli`, `pdo_pgsql`, `pgsql`, `pdo_sqlite`, `sqlite3`, `intl`, `gd`, `imagick`, `mbstring`, `openssl`, `sodium`, `zip` | `php -m` |
| Ekstensi PHP Tidak Terpasang | **`bcmath`** tidak terpasang; **`redis` (`phpredis`)** tidak terpasang | `php -m` |
| Binary Layanan Lokal | `mariadb` `10.11.14`, `mysql`, `psql` `16.16` tersedia; `redis-server` tidak ditemukan | `which` / `--version` |

### 1.3. Versi Dependency Terkunci

**PHP (`composer.json` & `composer.lock`):**
- Production (`require`):
  - `laravel/framework`: `^12.0` (terkunci `v12.77.0`)
  - `laravel/tinker`: `^2.10.1` (terkunci `v2.11.1`)
- Development (`require-dev`):
  - `pestphp/pest`: `^3.8` (terkunci `v3.8.7`)
  - `pestphp/pest-plugin-laravel`: `^3.2` (terkunci `v3.2.0`)
  - `phpunit/phpunit` (transitif): `11.5.56`
  - `laravel/pint`: `^1.24` (terkunci `v1.30.7`)
  - `laravel/pail`: `^1.2.2` (terkunci `v1.3.0`)
  - `laravel/sail`: `^1.41` (terkunci `v1.72.0`)
  - `fakerphp/faker`: `^1.23` (terkunci `v1.24.1`)
  - `mockery/mockery`: `^1.6` (terkunci `1.6.15`)
  - `nunomaduro/collision`: `^8.6` (terkunci `v8.9.6`)

**JavaScript (`package.json` & `package-lock.json`):**
- `devDependencies`:
  - `tailwindcss`: `^4.0.0` (terkunci `4.3.5`)
  - `@tailwindcss/vite`: `^4.0.0` (terkunci `4.3.5`)
  - `vite`: `^7.0.7` (terkunci `7.3.8`)
  - `laravel-vite-plugin`: `^2.0.0` (terkunci `2.1.0`)
  - `axios`: `^1.11.0` (terkunci `1.22.0`)
  - `concurrently`: `^9.0.1` (terkunci `9.2.5`)

### 1.4. Struktur Folder Aplikasi

Struktur direktori saat ini masih murni default Laravel 12:
- `app/Http/Controllers/Controller.php` (abstract controller bawaan, belum ada controller fitur)
- `app/Models/User.php` (model `User` standar: `name`, `email`, `password`, `email_verified_at`)
- `app/Providers/AppServiceProvider.php` (kosong)
- `bootstrap/app.php` (routing `web`, `commands`, `health: '/up'`, middleware & exception kosong)
- `config/` (10 file config standar Laravel: `app.php`, `auth.php`, `cache.php`, `database.php`, `filesystems.php`, `logging.php`, `mail.php`, `queue.php`, `services.php`, `session.php`)
- `database/migrations/` (3 migration bawaan Laravel), `database/factories/UserFactory.php`, `database/seeders/DatabaseSeeder.php` (membuat 1 `Test User`)
- `resources/views/welcome.blade.php`, `resources/css/app.css`, `resources/js/app.js`, `resources/js/bootstrap.js`
- `public/build/manifest.json` (build aset awal Vite sudah pernah dijalankan)
- `routes/web.php`, `routes/console.php`
- `tests/Pest.php`, `tests/TestCase.php`, `tests/Unit/ExampleTest.php`, `tests/Feature/ExampleTest.php`

Belum ada direktori: `app/Domains` atau `app/Modules`, `app/Services`, `app/Actions`, `app/Policies`, `app/Http/Requests`, `app/Http/Resources`, `app/Http/Middleware`, `app/Enums`, `resources/js/Pages`, `resources/js/Components`, maupun `resources/js/Layouts`.

### 1.5. Database & Migrasi

- **Konfigurasi default `config/database.php`:** fallback `DB_CONNECTION` ke `sqlite`; mendukung koneksi `sqlite`, `mysql`, `mariadb`, `pgsql`, `sqlsrv`. `strict => true` aktif pada `mysql` dan `mariadb`.
- **Konfigurasi `.env` lokal:** `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=i2ndstore`.
- **Konfigurasi `.env.example`:** `DB_CONNECTION=mariadb`, `DB_DATABASE=i2ndstore_system` *(berbeda nama DB dengan `.env`)*.
- **Status migrasi (`php artisan migrate:status`):** Koneksi ke MariaDB berhasil, namun menampilkan `Migration table not found` — migrasi bawaan Laravel belum dijalankan pada database `i2ndstore`.
- **File migrasi saat ini (`database/migrations/`):**
  1. `0001_01_01_000000_create_users_table.php` (`users`, `password_reset_tokens`, `sessions`)
  2. `0001_01_01_000001_create_cache_table.php` (`cache`, `cache_locks`)
  3. `0001_01_01_000002_create_jobs_table.php` (`jobs`, `job_batches`, `failed_jobs`)
- **Driver pendukung (`.env` & `php artisan about`):** `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `FILESYSTEM_DISK=local`, `REDIS_CLIENT=phpredis`. `public/storage` berstatus `NOT LINKED`.

### 1.6. Routing

Hasil `php artisan route:list` hanya menampilkan 4 route:
- `GET|HEAD /` → closure di `routes/web.php:5` mengembalikan `view('welcome')`
- `GET|HEAD /up` → health check bawaan Laravel di `bootstrap/app.php:11`
- `GET|HEAD storage/{path}` dan `PUT storage/{path}` → route `local` disk serving bawaan Laravel (`config/filesystems.php:36`)

Belum ada `routes/api.php`, route auth, maupun route modul bisnis.

### 1.7. Autentikasi & Otorisasi

- `config/auth.php` menggunakan guard `web` (`session`) dan provider `eloquent` (`App\Models\User`), dengan password hashing `'password' => 'hashed'` (`BCRYPT_ROUNDS=12`).
- `config/session.php` menggunakan `http_only => true`, `same_site => 'lax'`, `secure => env('SESSION_SECURE_COOKIE')` (belum diset di `.env`).
- **Belum ada** fitur login, logout, reset password, rate limiting login, middleware `is_active`, RBAC (`roles`, `permissions`, `user_branch_access`), policy, maupun tenant/branch scoping.
- Tabel `users` saat ini (`0001_01_01_000000_create_users_table.php`) belum memiliki kolom `phone`, `is_active`, dan `last_login_at` yang disyaratkan `PRD-02`.

### 1.8. UI

- Satu-satunya tampilan adalah `resources/views/welcome.blade.php` (halaman welcome standar Laravel).
- CSS menggunakan Tailwind CSS v4 (`resources/css/app.css`) yang baru memindai `*.blade.php` dan `*.js` (belum memindai `*.vue`).
- Belum ada Inertia.js (`inertiajs/inertia-laravel`, `@inertiajs/vue3`), Vue 3 (`vue`, `@vitejs/plugin-vue`), Ziggy/Wayfinder, layout aplikasi, navigasi responsif, branch/warehouse switcher, maupun komponen UI.

### 1.9. Testing & Quality Tooling

- **Test runner:** Pest 3 (`pestphp/pest` `v3.8.7`) di atas PHPUnit `11.5.56`.
- **Konfigurasi `phpunit.xml`:** Menggunakan `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`.
- **`tests/Pest.php`:** `RefreshDatabase` masih dikomentari (`// ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)`).
- **Eksekusi baseline (`php artisan test`):** **2 passed (2 assertions)** dalam `0.50s` (`Tests\Unit\ExampleTest` dan `Tests\Feature\ExampleTest`).
- **Formatter:** `laravel/pint` (`v1.30.7`) sudah terpasang.
- **Static analysis & frontend test/lint:** Belum terpasang (tidak ada PHPStan/Larastan, ESLint, Prettier, Vitest, maupun browser/E2E test).

---

## 2. Keputusan yang Sudah Sesuai Target PRD

| Aspek | Kondisi Repository | Kesesuaian dengan PRD |
| --- | --- | --- |
| Backend framework | Laravel `12.77.0` pada PHP `8.2.36` (`composer.json`) | Sesuai `docs/prd/GEMINI.md:20-21` (Laravel versi stabil kompatibel dengan environment). |
| CSS framework | Tailwind CSS `4.3.5` + Vite `7.3.8` (`package.json`, `vite.config.js`) | Sesuai `docs/prd/GEMINI.md:25` (UI: Tailwind CSS). |
| Test framework | Pest `3.8.7` + `pest-plugin-laravel` `3.2.0` (`composer.json`, `tests/Pest.php`) | Sesuai `docs/prd/GEMINI.md:26` (PHPUnit atau Pest sesuai konfigurasi repository). |
| Timezone penyimpanan | `config/app.php:68` memakai `'timezone' => 'UTC'` | Sesuai `docs/prd/GEMINI.md:53-54` (simpan waktu dalam UTC di database). |
| Health check endpoint | `bootstrap/app.php:11` mengaktifkan `health: '/up'` | Sesuai fondasi health check di `PRD-01:15` (tinggal diperluas bila perlu cek koneksi DB/queue). |
| Strict SQL mode | `config/database.php:60,80` menetapkan `'strict' => true` untuk MySQL/MariaDB | Mendukung integritas data sesuai prinsip domain. |
| Password hashing & session | `User.php:46` (`hashed`), `config/session.php:185,202` (`http_only`, `same_site: lax`) | Sesuai dasar keamanan autentikasi di `PRD-02:69-70`. |
| Code formatter | `laravel/pint` tersedia di `composer.json:19` | Mendukung kewajiban menjalankan formatter di `docs/prd/GEMINI.md:61`. |

---

## 3. Gap Terhadap Arsitektur Target PRD

### 3.1. Gap Infrastruktur, Stack & Konfigurasi

| Area | Target PRD | Kondisi Saat Ini | Gap |
| --- | --- | --- | --- |
| Frontend Stack | Vue 3 + Inertia.js (`GEMINI.md:22`), web responsif desktop/tablet/HP (`PRD-00:78`) | Blade + vanilla JS (`package.json`, `vite.config.js`) | Perlu instalasi `inertiajs/inertia-laravel`, `vue`, `@vitejs/plugin-vue`, `@inertiajs/vue3`, route helper (mis. Ziggy), middleware Inertia, root template, serta scan `*.vue` di `resources/css/app.css`. |
| Database Engine | **Konflik dokumen:** `GEMINI.md:23` = MySQL; `README.md:16` = PostgreSQL; `PRD-11` = `JSONB`; `PRD-04` = partial unique index | `.env` & `.env.example` = `mariadb` (`10.11.14`); `psql` `16.16` & `pdo_pgsql` juga tersedia | Engine DB final wajib diputuskan sebelum menulis migration `PRD-01` agar syntax index/JSON/constraint/locking konsisten. |
| Cache & Queue | Redis bila tersedia (`GEMINI.md:24`); queue worker untuk export besar (`PRD-12:72,114`) | `CACHE_STORE=database`, `QUEUE_CONNECTION=database`; `redis-server` & `phpredis` belum terpasang | Perlu keputusan apakah memakai database driver dulu di fase awal atau memasang Redis (`redis-server` + `phpredis`/`predis`). |
| Object Storage | File disimpan di object storage; DB hanya menyimpan metadata & object key (`GEMINI.md:104-105`), foto service/HP bekas (`PRD-08:42`, `PRD-09:27`) | `FILESYSTEM_DISK=local`, belum ada `league/flysystem-aws-s3-v3`, belum ada tabel `attachments` | Perlu abstraksi `AttachmentService` + konfigurasi disk S3/MinIO untuk staging/production. |
| Presisi Aritmatika Uang | Larangan `float`, wajib `DECIMAL` & representasi konsisten (`GEMINI.md:51-52`, `PRD-10:63`) | Ekstensi PHP `bcmath` tidak terpasang (`php -m`) | Perlu install `php8.2-bcmath` (dan/atau library seperti `brick/math`) agar perhitungan subtotal, diskon, pajak, moving weighted average, dan validasi balance jurnal di layer PHP bebas galat floating-point. |
| Static Analysis & CI | Formatter, static analysis, lint, test otomatis di CI (`GEMINI.md:61`, `PRD-12:111`) | Hanya `laravel/pint` dan Pest; belum ada Larastan/PHPStan, CI workflow, maupun Git repo | Perlu inisialisasi Git, pemasangan Larastan/PHPStan, serta konfigurasi CI. |
| Testing Database Parity | Test concurrency, row locking, constraint, dan migrasi (`GEMINI.md:44-47,60`, `PRD-04:85`, `PRD-06:71`) | `phpunit.xml` memakai `sqlite :memory:` | SQLite `:memory:` tidak mendukung `SELECT ... FOR UPDATE` seperti MySQL/MariaDB/PostgreSQL dan memiliki perilaku berbeda pada `DECIMAL`, `CHECK`, serta `NULL` di composite unique index. Perlu konfigurasi test DB yang setara target untuk test concurrency/integrasi. |
| Konvensi Lokasi `GEMINI.md` | `GEMINI.md` di root repo (`docs/prd/README.md:45,57`) | Hanya ada di `docs/prd/GEMINI.md` | Perlu disalin/dipindahkan ke root jika ingin terbaca otomatis oleh tool CLI. |

### 3.2. Gap Fungsional per PRD (`PRD-01` s.d. `PRD-12`)

Seluruh modul domain di bawah ini berstatus **0% terimplementasi**:

- **PRD-01 (Foundation):** Belum ada tabel `companies`, `branches`, `warehouses`, `document_sequences`; belum ada service penomoran atomik concurrent-safe; belum ada context cabang/gudang aktif & layout dasar.
- **PRD-02 (Identity & RBAC):** Belum ada alur login/logout/reset password, kolom tambahan `users` (`phone`, `is_active`, `last_login_at`), tabel `roles`, `permissions`, `role_permissions`, `user_branch_access`, policy authorization, maupun global/query branch scoping.
- **PRD-03 (Product Catalog):** Belum ada `categories`, `brands`, `units`, `products`, `product_variants`, `product_barcodes`, aturan tipe `SERIALIZED`/`QUANTITY`, dan fitur import dengan preview validasi.
- **PRD-04 (Inventory & IMEI):** Belum ada `product_serials`, `stock_balances`, `stock_movements`, `stock_movement_items`, `stock_movement_serials`, `stock_reservations`, `stock_opnames`, `stock_opname_items`, `stock_adjustments`, state machine status serial, maupun rekonsiliasi saldo vs ledger.
- **PRD-05 (Purchasing):** Belum ada `suppliers`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, `goods_receipt_items`, `goods_receipt_serials`, `purchase_returns`, penerimaan parsial, dan integrasi hutang supplier.
- **PRD-06 (Sales & POS):** Belum ada `customers`, `sales`, `sale_items`, `sale_item_serials`, `sale_returns`, `sale_return_items`, UI POS + barcode/IMEI scan, idempotency key, split payment, dan HPP snapshot.
- **PRD-07 (Stock Transfer):** Belum ada `stock_transfers`, `stock_transfer_items`, `stock_transfer_serials`, alur transit (`TRANSFER_OUT`/`TRANSFER_IN`), partial receipt, dan penanganan discrepancy.
- **PRD-08 (Service & Repair):** Belum ada `service_tickets`, `service_diagnoses`, `service_parts`, `service_status_histories`, `service_warranties`, integrasi attachments foto, dan pemisahan perangkat pelanggan dari inventory perusahaan.
- **PRD-09 (Used Phone Procurement):** Belum ada `used_phone_purchases`, `used_phone_inspections`, `used_phone_items`, inspeksi grade kondisi, dan alur QC sebelum `AVAILABLE`.
- **PRD-10 (Finance & Accounting):** Belum ada `accounts` (CoA), `financial_accounts`, `payment_methods`, `payments`, `payment_allocations`, `financial_transactions`, `financial_transaction_lines`, `supplier_invoices`, `customer_receivables`, `expenses`, `expense_categories`, double-entry engine, reversal, maupun period closing.
- **PRD-11 (Approval & Audit):** Belum ada `approval_policies`, `approval_requests`, `approval_steps`, `approval_histories`, `audit_logs` (append-only), maupun maker-checker enforcement.
- **PRD-12 (Reports, QA, Security, Deployment):** Belum ada dashboard konsolidasi/cabang, laporan operasional & keuangan, export queued (CSV/XLSX/PDF), skenario QA E2E, backup/restore drill, dan deployment runbook.

### 3.3. Usulan Scaffold Tambahan (Belum Dibuat)

Karena repository baru berisi skeleton Laravel 12, berikut usulan struktur modular monolith yang disiapkan bertahap mulai `PRD-01` (tanpa dibuat saat ini):

```text
app/
├── Domains/                    # Modular monolith per domain (atau Services/Actions terstruktur)
│   ├── Foundation/             # Company, Branch, Warehouse, DocumentSequence, Settings
│   ├── Identity/               # User, Role, Permission, BranchScope
│   ├── Catalog/                # Category, Brand, Unit, Product, Variant, Barcode
│   ├── Inventory/              # StockBalance, StockMovement, ProductSerial, Reservation, Opname
│   ├── Purchasing/             # Supplier, PO, GoodsReceipt, PurchaseReturn
│   ├── Sales/                  # Customer, Sale, POS, SaleReturn
│   ├── Transfer/               # StockTransfer, Transit, Discrepancy
│   ├── Service/                # ServiceTicket, Diagnosis, PartIssue, Warranty
│   ├── UsedPhone/              # UsedPhonePurchase, Inspection
│   ├── Finance/                # CoA, Payment, Allocation, Journal, AP/AR, Expense
│   ├── Governance/             # ApprovalWorkflow, AuditLog, Attachments
│   └── Reporting/              # Dashboard & Reports queries + queued exports
├── Http/
│   ├── Controllers/            # Thin controllers per modul
│   ├── Middleware/             # HandleInertiaRequests, EnsureActiveUser, ResolveBranchContext
│   ├── Requests/               # Form Requests (server-side validation)
│   └── Resources/              # API/Inertia DTO resources
├── Policies/                   # Authorization policies per entitas
└── Support/                    # Money helper, Idempotency, Enums, Traits
resources/js/
├── app.js                      # Bootstrap Vue 3 + Inertia.js
├── Layouts/                    # AuthenticatedLayout (branch/warehouse context), GuestLayout
├── Components/                 # Reusable UI & barcode/IMEI scanner input
└── Pages/                      # Halaman Inertia per modul
```

---

## 4. Risiko Teknis

1. **Konflik Pemilihan Database Engine (Tinggi — Pemblokir PRD-01):**
   - `docs/prd/GEMINI.md:23` menetapkan **MySQL**, `docs/prd/README.md:16` menetapkan **PostgreSQL**, sementara `.env` & `.env.example` menggunakan **MariaDB** (`10.11.14`).
   - Dampak teknis langsung pada skema database:
     - `PRD-04:14-15` membutuhkan *partial unique index* untuk `imei2`/`serial_number` nullable dan validasi silang `imei1`/`imei2`; PostgreSQL mendukung `CREATE UNIQUE INDEX ... WHERE ...` secara native, sedangkan MySQL/MariaDB memerlukan trik kolom virtual/generated atau tabel lookup serial terpisah.
     - `PRD-01:38-39` membutuhkan unique key `document_sequences` dengan `branch_id nullable` — pada MariaDB/MySQL standar, dua baris dengan `branch_id = NULL` **tidak dianggap duplikat** oleh unique index biasa (berbeda dari `UNIQUE NULLS NOT DISTINCT` di PostgreSQL 15+), sehingga rawan menghasilkan sequence ganda bila tidak ditangani dengan kolom sentinel/generated column.
     - `PRD-11:12,24,28` menyebut `JSONB` (spesifik PostgreSQL; di MariaDB `JSON` adalah alias `LONGTEXT` dengan `json_valid()`).
2. **Ketergantungan Silang Antar-PRD pada `payments`, `approval`, dan `audit_logs` (Tinggi):**
   - `PRD-06` (POS), `PRD-08` (Service), dan `PRD-09` (Used Phone) secara eksplisit melarang pembuatan tabel pembayaran duplikat dan mensyaratkan penggunaan `payments` & `payment_allocations` dari `PRD-10`.
   - `PRD-04`, `PRD-05`, `PRD-06`, `PRD-07`, dan `PRD-09` membutuhkan mekanisme approval dan audit trail dari `PRD-11`.
   - Jika dikerjakan murni linear tanpa merancang fondasi kontrak/tabel inti lebih awal, akan terjadi refactor besar pada `PRD-10` dan `PRD-11`.
3. **Ketiadaan `bcmath` dan Risiko Presisi Keuangan (Tinggi):**
   - Tanpa `bcmath` (atau library arbitrary-precision seperti `brick/math`), manipulasi nilai uang (`DECIMAL`) di PHP sangat rentan terkonversi implisit ke `float`, melanggar `GEMINI.md:51` dan berisiko membuat jurnal tidak seimbang (`debit != credit`) karena pembulatan.
4. **Kesenjangan Test Database (`sqlite :memory:` vs RDBMS Produksi) (Sedang–Tinggi):**
   - `phpunit.xml:26-27` menggunakan SQLite in-memory. Pengujian `SELECT ... FOR UPDATE` (concurrency checkout POS di `PRD-06:71`, sequence paralel di `PRD-01:69`, reservasi stok di `PRD-04:81`), `CHECK` constraint, dan perilaku `UNIQUE` pada kolom nullable tidak akan teruji akurat di SQLite.
5. **Ketiadaan Version Control (Git) & Static Analysis (Sedang):**
   - Belum ada `.git` membuat review diff, rollback aman per PRD, dan disiplin commit yang diminta `docs/prd/README.md:50` belum bisa dijalankan.
   - Belum ada PHPStan/Larastan membuat bug tipe data, relasi null, dan pelanggaran kontrak service lebih sulit dideteksi dini.
6. **Ketidaksinkronan Konfigurasi Environment (Sedang):**
   - `.env` memakai `DB_DATABASE=i2ndstore`, sedangkan `.env.example` memakai `DB_DATABASE=i2ndstore_system`.
   - `.env` memakai `REDIS_CLIENT=phpredis`, namun `phpredis` dan `redis-server` tidak terpasang; bila sewaktu-waktu `CACHE_STORE`/`QUEUE_CONNECTION` diubah ke `redis` tanpa instalasi, aplikasi akan langsung error.
7. **Ketiadaan Integrasi Object Storage & File Attachments (Sedang):**
   - Modul Service (`PRD-08`), Used Phone (`PRD-09`), dan Export (`PRD-12`) membutuhkan penyimpanan lampiran/foto yang aman dengan kontrol akses branch scope. `FILESYSTEM_DISK=local` dengan `'serve' => true` (`config/filesystems.php:36`) perlu dikaji agar tidak mengekspos file antar cabang tanpa authorization check.
8. **Skalabilitas Concurrency POS & Inventori Multi-Cabang (Sedang):**
   - 9+ cabang operasional bersamaan akan memicu contention pada `document_sequences`, `stock_balances`, dan `product_serials`. Urutan penguncian baris (*lock ordering*) yang konsisten wajib ditetapkan sejak `PRD-01`/`PRD-04` untuk mencegah deadlock.

---

## 5. Usulan Urutan Implementasi

Untuk menjaga ketertiban satu PRD per iterasi (`docs/prd/GEMINI.md:13,37,63`) sekaligus menghindari rework besar akibat ketergantungan lintas modul (`payments`, `approval`, `audit_logs`), berikut usulan urutan implementasi:

### Fase 0 — Penyelarasan Baseline & Keputusan Arsitektur *(sebelum PRD-01)*
1. Inisialisasi Git repository, tetapkan lokasi `GEMINI.md`, sinkronkan `.env.example` vs `.env`.
2. Konfirmasi keputusan **Database Engine** (PostgreSQL 16 vs MariaDB/MySQL) dan strategi test DB.
3. Pasang dependency fondasi yang belum ada: Vue 3 + Inertia.js, `php8.2-bcmath` (atau `brick/math`), Larastan/PHPStan, serta pastikan setup `RefreshDatabase` dan test DB untuk concurrency.

### Fase 1 — Fondasi Organisasi, Keamanan & Governance Inti
1. **`PRD-01` — Foundation, Company, Branch & Warehouse:** `companies`, `branches`, `warehouses`, `document_sequences` (concurrent-safe), layout dasar Inertia + Vue 3, branch/warehouse context switcher, health check.
2. **`PRD-02` — Identity, Roles, Permissions & Branch Scope:** autentikasi aman, RBAC, `user_branch_access`, middleware/policy authorization & global branch scoping.
3. ***(Rekomendasi arsitektural — perlu persetujuan)* Pondasi `PRD-11` (Audit Log + Approval Engine inti)** lebih awal — atau minimal tabel & service `audit_logs` + `approval_policies/requests/steps` sebelum modul transaksional — agar `PRD-04` s.d. `PRD-09` langsung terintegrasi tanpa refactor ulang. Jika ingin ketat urut nomor, siapkan minimal interface `AuditLogger` & `ApprovalGateway` di fase awal lalu implementasi penuh di `PRD-11`.

### Fase 2 — Master Produk & Inti Inventory
4. **`PRD-03` — Product Catalog, Variant & Barcode:** kategori bertingkat, brand, unit, produk (`SERIALIZED`/`QUANTITY`), varian, barcode, import dengan validasi preview.
5. **`PRD-04` — Inventory, IMEI, Stock Ledger & Stock Opname:** `product_serials` (global unique IMEI + validasi silang `imei1`/`imei2`), `stock_balances`, `stock_movements` (immutable ledger), reservasi, stock opname, adjustment, dan concurrency lock test.

### Fase 3 — Fondasi Keuangan Inti & Transaksi Operasional
6. ***(Rekomendasi arsitektural — perlu persetujuan)* Pondasi `PRD-10` (CoA, `financial_accounts`, `payment_methods`, `payments`, `payment_allocations`, Journal Engine)** sebelum atau tepat setelah `PRD-05`, karena `PRD-05` (AP), `PRD-06` (POS payment + HPP journal), `PRD-08` (service payment), dan `PRD-09` (used phone payment) bergantung pada tabel `payments` & jurnal tunggal.
   - *Alternatif jika tetap ketat urutan numerik PRD:* kerjakan `PRD-05` → `PRD-06` → `PRD-07` → `PRD-08` → `PRD-09` → `PRD-10` → `PRD-11`, dengan catatan tabel `payments`/`payment_allocations` dari spesifikasi `PRD-10` tetap dibuat lebih awal saat `PRD-06` (bukan tabel sementara) agar tidak melanggar larangan duplikasi di `PRD-06:29-30` & `PRD-08:28-29`.
7. **`PRD-05` — Supplier, Purchase Order & Goods Receipt:** supplier, PO, partial receipt, scan IMEI masuk, retur pembelian, hutang supplier.
8. **`PRD-06` — Sales, POS, Payment & Sales Return:** POS responsif, scan barcode/IMEI, split payment, idempotency key, concurrency checkout, HPP snapshot, retur penjualan.
9. **`PRD-07` — Inter-Warehouse & Inter-Branch Transfer:** transfer antar gudang/cabang via gudang transit, partial receipt, discrepancy.
10. **`PRD-08` — Service & Repair Management:** tiket service semua cabang, diagnosis, approval customer, pemakaian sparepart, QC, garansi, foto attachments.
11. **`PRD-09` — Used Phone Procurement:** pembelian HP bekas, inspeksi kondisi & grade, validasi IMEI, alur QC sebelum `AVAILABLE`.

### Fase 4 — Penyempurnaan Finance, Governance & Production Readiness
12. **`PRD-10` (Penuh) — Finance, Payments & Double-Entry Accounting:** AP/AR penuh, operational expenses, period closing, reversal jurnal, dan seluruh laporan akuntansi.
13. **`PRD-11` (Penuh) — Approval Workflow & Audit Trail:** UI manajemen policy multi-level, maker-checker penuh, viewer & filter audit log.
14. **`PRD-12` — Reports, QA, Security & Deployment:** dashboard owner/branch, laporan lintas modul, queued export CSV/XLSX/PDF, 15 skenario QA end-to-end, security hardening, CI/CD, backup & restore drill.

---

## 6. Pertanyaan Bisnis & Keputusan Teknis yang Belum Terjawab

Sebelum memasuki implementasi `PRD-01`, keputusan berikut perlu dikonfirmasi (dirangkum dari `PRD-00` s.d. `PRD-12` dan hasil audit):

### 6.1. Keputusan Teknis (Pemblokir Fase Awal)
1. **Database Engine Final:** Apakah proyek akan menggunakan **PostgreSQL 16** (sesuai `docs/prd/README.md`, mendukung native `JSONB`, `partial unique index`, dan `NULLS NOT DISTINCT`) atau **MariaDB 10.11 / MySQL** (sesuai `docs/prd/GEMINI.md` dan `.env` saat ini)?
2. **Urutan PRD untuk Ketergantungan Silang:** Apakah Anda menyetujui pengangkatan fondasi `payments`/`journal` (`PRD-10`) dan `audit_logs`/`approval` (`PRD-11`) lebih awal, atau tetap ketat `PRD-01` → `PRD-12` secara berurutan?
3. **Cache, Queue & Object Storage:** Untuk fase development & staging, apakah tetap memakai `database` driver untuk cache/queue dan `local` disk, atau langsung menggunakan Redis dan S3/MinIO?
4. **Inisialisasi Git & Lokasi `GEMINI.md`:** Apakah `git init` dan penyalinan `docs/prd/GEMINI.md` ke root akan dilakukan pada awal fase berikutnya?

### 6.2. Pertanyaan Bisnis (Harus Dikonfirmasi atau Dibuat Configurable)
1. **Kebijakan Pajak (PPN / Non-PPN):** Apakah perusahaan berstatus PKP? Apakah harga jual/beli *tax-inclusive* atau *tax-exclusive*? Bagaimana perlakuan pajak untuk HP baru, aksesoris, jasa service, dan HP bekas (`PRD-00:44`, `PRD-10:74-75`)?
2. **Metode Valuasi Inventory:** Konfirmasi apakah **Moving Weighted Average** disetujui untuk produk `QUANTITY` dan **Specific Identification (Actual Unit Cost)** untuk produk `SERIALIZED` (`PRD-00:46-47`, `PRD-10:71-73`).
3. **Pengakuan Hutang Supplier (AP):** Apakah hutang supplier diakui saat **Goods Receipt Posted** atau saat **Supplier Invoice** dicatat/diverifikasi (`PRD-05:48-49`)?
4. **Kebijakan Penjualan Kredit & Piutang (AR):** Apakah penjualan kredit/cicilan internal diizinkan? Jika ya, apakah berlaku untuk semua cabang/customer atau hanya customer B2B/terdaftar, serta apakah ada limit kredit (`PRD-00:48`, `PRD-06:46`)?
5. **Batas Approval & Maker-Checker:** Nominal/persentase threshold dan level approver untuk:
   - Diskon kasir di POS (`PRD-06:55`);
   - Retur penjualan & refund (`PRD-06:51`);
   - Purchase Order & over-receipt (`PRD-05:42,45-46`);
   - Stock opname variance & stock adjustment (`PRD-04:72,82-83`);
   - Stock transfer lintas cabang (`PRD-07:38,43`);
   - Pembelian HP bekas melewati batas harga/margin (`PRD-09:31`);
   - Biaya operasional / expense (`PRD-10:55`).
6. **Kebijakan Retur & Status Barang Retur:** Batas hari retur, syarat kondisi, mekanisme refund (tunai/transfer/store credit), dan workflow inspeksi dari status `RETURNED` menjadi `AVAILABLE`/`DEFECTIVE`/`WRITTEN_OFF` (`PRD-00:44`, `PRD-06:51-53`).
7. **Aturan Garansi Service & Penjualan:** Durasi garansi default service, cakupan garansi (jasa vs sparepart), serta apakah garansi toko untuk HP baru/bekas perlu dicatat di sistem (`PRD-00:44-45`, `PRD-08:51`).
8. **Kebijakan Stok Negatif & Gudang Pusat:** Apakah stok negatif dilarang mutlak untuk semua item (`PRD-04:20-21`), dan apakah ada rencana gudang pusat (*central warehouse*) di luar branch (`GEMINI.md:70-71`)?
9. **Struktur Barcode & SKU:** Apakah barcode unik secara global per company atau boleh dipakai lintas varian, serta apakah format penomoran dokumen (prefix, reset bulanan/tahunan, per cabang vs per company) sudah memiliki standar perusahaan (`PRD-01:37-39`, `PRD-03:36-37`)?
10. **Pembelian HP Bekas (Trade-in & Identitas Penjual):** Apakah pembelian HP bekas dapat digabung langsung dengan transaksi penjualan (tukar tambah / *trade-in*), dan dokumen identitas penjual apa saja yang diwajibkan secara hukum namun tetap minimal demi privasi (`PRD-09:27,36-37`)?
11. **Chart of Accounts (CoA) & Period Closing:** Apakah perusahaan sudah memiliki daftar CoA standar dan kebijakan tutup buku bulanan/tahunan (`PRD-10:10-13,76-77`)?
