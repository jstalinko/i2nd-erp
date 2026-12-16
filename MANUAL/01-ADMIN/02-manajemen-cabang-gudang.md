# Tutorial Manajemen Cabang & Gudang

> **Untuk:** Owner, Super Admin, Branch Manager
>
> **Tujuan:** Memahami cara melihat daftar cabang dan gudang, memfilter data, mengekspor CSV, serta menambah cabang atau gudang baru.
>
> **Prasyarat:** Login sebagai akun dengan hak akses **OPERASIONAL** (`Cabang` dan `Gudang`).
>
> **Route:** `/branches`, `/warehouses`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Mengelola Daftar Cabang

Dari sidebar pada kelompok **OPERASIONAL**, klik **Cabang** untuk membuka halaman **Cabang** (`/branches`).

![Halaman Daftar Cabang](../assets/admin/02-branches-list.png)

*Gambar 1. Daftar cabang dengan kolom KODE, NAMA CABANG, KOTA / PROVINSI, TELEPON, GUDANG, STATUS, dan AKSI.*

- Gunakan pencarian **Cari kode, nama, kota, provinsi...** dan filter **Semua Status** / **Aktif** / **Nonaktif**, lalu klik **Filter**.
- Klik **Export CSV** untuk mengunduh data cabang.
- Klik **+ Tambah Cabang** (`/branches/create`) untuk membuat cabang baru, atau klik **Detail** pada baris cabang untuk melihat detailnya.

## 2. Mengelola Daftar Gudang

Dari sidebar pada kelompok **OPERASIONAL**, klik **Gudang** untuk membuka halaman **Gudang** (`/warehouses`).

![Halaman Daftar Gudang](../assets/admin/03-warehouses-list.png)

*Gambar 2. Daftar gudang (MAIN, STORE, SERVICE, TRANSIT, RETURN) beserta cabang terkait.*

- Gunakan pencarian **Cari kode atau nama gudang...** serta filter **Semua Cabang**, **Semua Tipe**, dan **Semua Status**, lalu klik **Filter**.
- Klik **Export CSV** untuk mengunduh daftar gudang.
- Klik **+ Tambah Gudang** (`/warehouses/create`) untuk menambah gudang baru, atau klik **Detail** pada baris gudang.

**Hasil yang diharapkan:**

Pengguna dapat memantau struktur cabang dan tipe gudang operasional (seperti `MAIN-01`, `STORE-01`, `SVC-01`, `TRN-01`, `RTN-01`) dengan jelas.

---

## Troubleshooting

- Jika gudang tidak muncul di pilihan kasir POS atau transfer stok, pastikan status gudang **Aktif** dan terhubung ke cabang yang benar.
