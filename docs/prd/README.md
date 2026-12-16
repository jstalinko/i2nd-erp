# PRD Pack --- ERP Toko HP Multi-Cabang

Paket PRD bertahap untuk membangun ERP toko HP menggunakan Gemini CLI.

## Konteks bisnis

-   1 perusahaan, awalnya 9 cabang di beberapa kota.
-   50--100 karyawan.
-   Semua cabang melayani penjualan, pembelian, dan service.
-   HP dilacak per unit menggunakan IMEI/serial number.
-   Aksesoris dan sparepart menggunakan stok quantity.
-   Setiap cabang dapat memiliki beberapa gudang.
-   Web responsif untuk PC dan HP.
-   Keuangan terintegrasi, approval transaksi, barcode scanner, audit
    log.
-   Target arsitektur: modular monolith, satu database PostgreSQL.

## Isi paket

1.  `GEMINI.md` --- aturan kerja tetap untuk Gemini CLI.
2.  `GEMINI_START_PROMPT.md` --- prompt awal untuk memulai proyek.
3.  `PRD-00-PRODUCT-BRIEF.md` --- visi, ruang lingkup, prinsip desain,
    istilah.
4.  `PRD-01-FOUNDATION.md` --- fondasi aplikasi dan organisasi.
5.  `PRD-02-IDENTITY-RBAC.md` --- pengguna, role, permission, scope
    cabang.
6.  `PRD-03-PRODUCT-CATALOG.md` --- kategori, produk, varian, barcode.
7.  `PRD-04-INVENTORY-IMEI.md` --- gudang, stok, IMEI, ledger, opname.
8.  `PRD-05-PURCHASING.md` --- supplier, PO, penerimaan, hutang.
9.  `PRD-06-SALES-POS.md` --- POS, pembayaran, penjualan, retur.
10. `PRD-07-STOCK-TRANSFER.md` --- transfer antargudang/cabang.
11. `PRD-08-SERVICE.md` --- tiket service dan sparepart.
12. `PRD-09-USED-PHONE.md` --- pembelian HP bekas.
13. `PRD-10-FINANCE-ACCOUNTING.md` --- kas/bank, pembayaran, jurnal,
    laporan.
14. `PRD-11-APPROVAL-AUDIT.md` --- approval dan audit trail.
15. `PRD-12-REPORTS-QA-DEPLOYMENT.md` --- laporan, testing, keamanan,
    deployment.

## Cara menggunakan dengan Gemini CLI

1.  Buat repository baru atau gunakan repository aplikasi yang sudah
    ada.
2.  Salin seluruh file PRD ke folder `docs/prd/` (atau letakkan
    `GEMINI.md` di root repository).
3.  Buka Gemini CLI dari root repository.
4.  Mulai dengan isi `GEMINI_START_PROMPT.md`.
5.  Minta Gemini membaca `GEMINI.md`, `PRD-00`, lalu hanya mengerjakan
    satu PRD pada satu waktu.
6.  Setelah satu PRD selesai, jalankan test, review diff, dan commit
    sebelum lanjut ke PRD berikutnya.

Contoh perintah:

``` bash
mkdir -p docs/prd
# salin file PRD ke docs/prd/ dan GEMINI.md ke root
gemini
```

Prompt untuk fase berikutnya:

``` text
Baca GEMINI.md dan PRD-00-PRODUCT-BRIEF.md.
Implementasikan hanya PRD-01-FOUNDATION.md.
Sebelum mengubah file, periksa struktur repository dan laporkan rencana.
Jangan mengerjakan PRD lain. Setelah implementasi, jalankan test dan laporkan file yang berubah, hasil test, serta keputusan yang masih membutuhkan konfirmasi.
```

## Aturan penting

-   Jangan meminta Gemini menghasilkan seluruh ERP dalam satu prompt.
-   Jangan membuat data produksi, kredensial, atau API key palsu.
-   Jangan mengubah dokumen transaksi yang sudah `POSTED`; gunakan
    reversal.
-   Semua mutasi stok dan jurnal harus atomik.
-   Semua endpoint wajib memeriksa otorisasi dan scope
    company/branch/warehouse.
-   Jangan menyimpan data kartu pembayaran atau rahasia pelanggan yang
    tidak diperlukan.
-   Nominal approval dan kebijakan bisnis yang belum dipastikan harus
    dibuat configurable atau ditandai `TODO — business decision`.
