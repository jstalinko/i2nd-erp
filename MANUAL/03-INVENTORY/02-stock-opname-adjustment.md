# Tutorial Stock Opname & Stock Adjustment

> **Untuk:** Staff Gudang, Branch Manager, Auditor
>
> **Tujuan:** Memahami cara memulai sesi Stock Opname per gudang dan membuat draft Stock Adjustment untuk penyesuaian selisih stok.
>
> **Prasyarat:** Login dengan akun yang memiliki akses ke **Stock Opname** dan **Adjustment** pada kelompok **INVENTORI & IMEI**.
>
> **Route:** `/inventory/opnames`, `/inventory/adjustments`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Memulai dan Memantau Stock Opname

Dari sidebar pada kelompok **INVENTORI & IMEI**, klik **Stock Opname** (`/inventory/opnames`).

![Halaman Stock Opname](../assets/inventory/03-stock-opnames.png)

*Gambar 1. Halaman Stock Opname dengan form pemilihan Gudang, Catatan, dan tabel daftar opname.*

- Pilih **Gudang** target (misalnya `CB-01 / MAIN-01 — Gudang Utama CB-01`).
- Isi **Catatan (Opsional)** jika diperlukan, lalu klik **+ Mulai Stock Opname**.
- Daftar opname yang dibuat akan tampil pada tabel (**NOMOR**, **GUDANG**, **ITEM**, **STATUS**, **ADJUSTMENT**, **AKSI**).

## 2. Membuat Draft Stock Adjustment

Dari sidebar pada kelompok **INVENTORI & IMEI**, klik **Adjustment** (`/inventory/adjustments`).

![Halaman Stock Adjustment](../assets/inventory/04-stock-adjustments.png)

*Gambar 2. Form pembuatan draft Stock Adjustment dan tabel riwayat dokumen adjustment.*

- Pilih **Gudang**, **Varian** produk, **Arah** (**IN (Tambah)** atau **OUT (Kurangi)**), **Quantity**, dan isi **Alasan Penyesuaian**.
- Klik **+ Buat Draft Adjustment** untuk menyimpan draft sebelum diajukan/disetujui.

**Hasil yang diharapkan:**

Setiap penghitungan stok fisik (opname) dan penyesuaian selisih stok (adjustment) tercatat rapi dengan status dan jejak dokumen yang jelas.

---

## Troubleshooting

- Pastikan memilih **Gudang** dan **Arah** (`IN` / `OUT`) yang sesuai sebelum menekan **+ Buat Draft Adjustment**.
- Jika dokumen adjustment memerlukan persetujuan atasan, pantau statusnya pada kolom **STATUS** atau menu **Approval Workflow** (`/governance/approvals`).
