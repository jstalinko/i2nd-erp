# Tutorial Transfer Stok Antar Gudang / Cabang

> **Untuk:** Staff Gudang, Branch Manager
>
> **Tujuan:** Memahami cara melihat daftar transfer stok, memfilter status transfer, dan memulai pembuatan dokumen transfer stok baru.
>
> **Prasyarat:** Login dengan akun yang memiliki akses ke menu **Transfer Stok** (`/inventory/transfers`).
>
> **Route:** `/inventory/transfers`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Membuka Halaman Transfer Stok

Dari sidebar pada kelompok **INVENTORI & IMEI**, klik **Transfer Stok** (`/inventory/transfers`).

![Halaman Transfer Stok](../assets/stock-transfer/01-stock-transfers.png)

*Gambar 1. Halaman daftar Transfer Stok menampilkan kolom NO. TRANSFER, ASAL -> TUJUAN, PEMOHON, ITEM, STATUS, dan AKSI.*

## 2. Mencari dan Memfilter Dokumen Transfer

Gunakan kolom pencarian **Cari nomor transfer (TRF-...)...** dan filter status (**Semua Status**), lalu klik **Filter**.

## 3. Membuat Transfer Stok Baru

Klik tombol **+ Buat Transfer Stok** (`/inventory/transfers/create`) untuk membuat dokumen pemindahan barang dari gudang asal ke gudang tujuan.

**Hasil yang diharapkan:**

Pengguna dapat memantau seluruh dokumen transfer stok antar gudang/cabang beserta status pengirimannya.

---

## Troubleshooting

- Jika stok tidak bisa ditransfer, pastikan saldo **TERSEDIA** pada gudang asal mencukupi di menu **Saldo Stok** (`/inventory/balances`).
