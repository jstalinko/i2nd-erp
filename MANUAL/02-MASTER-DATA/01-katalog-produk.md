# Tutorial Katalog Produk

> **Untuk:** Admin, Purchasing, Staff Gudang, Kasir
>
> **Tujuan:** Memahami cara mencari produk berdasarkan SKU/barcode/kategori/brand, melihat varian, serta menambah atau mengimpor produk.
>
> **Prasyarat:** Login dengan akun yang memiliki akses ke kelompok menu **KATALOG**.
>
> **Route:** `/catalog/products`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Membuka Halaman Katalog Produk

Dari sidebar pada kelompok **KATALOG**, klik **Katalog Produk** (`/catalog/products`).

![Halaman Katalog Produk](../assets/master-data/01-products-list.png)

*Gambar 1. Daftar katalog produk beserta SKU, tipe, kategori/brand, jumlah varian, dan status.*

## 2. Mencari dan Memfilter Produk

- Masukkan kata kunci pada kolom **Cari SKU, nama produk/varian, atau barcode...**.
- Pilih filter **Semua Kategori**, **Semua Brand**, **Semua Tipe**, atau **Semua** (status), lalu klik **Cari**.

## 3. Menambah, Mengimpor, dan Melihat Detail Varian

- Klik **+ Tambah Produk** (`/catalog/products/create`) untuk menambahkan produk baru secara manual.
- Klik **Import CSV** (`/catalog/products/import`) untuk mengimpor produk secara massal.
- Klik **Detail & Varian** pada baris produk untuk mengelola varian produk dan barcode.

**Hasil yang diharapkan:**

Daftar produk tampil dengan informasi SKU, tipe (unit/aksesoris/sparepart), kategori, brand, dan jumlah varian yang siap digunakan di modul inventori, pembelian, dan POS.

---

## Troubleshooting

- Jika produk tidak ditemukan saat transaksi POS atau PO, periksa apakah status produk aktif dan varian sudah dibuat di halaman **Detail & Varian**.
- Untuk mengelola master kategori, brand, dan unit satuan, gunakan menu **Kategori**, **Brand**, dan **Unit** di kelompok **KATALOG**.
