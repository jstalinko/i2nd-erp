# Tutorial Dashboard Operasional & Owner

> **Untuk:** Owner, Admin, Branch Manager, dan seluruh pengguna yang memiliki akses dashboard
>
> **Tujuan:** Memahami informasi utama, filter periode/cabang, konteks aktif cabang & gudang, serta navigasi menu di halaman dashboard.
>
> **Prasyarat:** Sudah berhasil login ke aplikasi (lihat [Tutorial Login Aplikasi](./01-login.md)).
>
> **Route:** `/dashboard`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Melihat Halaman Dashboard

Setelah login, sistem otomatis mengarahkan Anda ke halaman **Dashboard Owner & Operasional**.

![Tampilan Dashboard Owner dan Operasional](../assets/getting-started/03-dashboard.png)

*Gambar 1. Tampilan utama Dashboard Owner & Operasional i2ndstore ERP.*

## 2. Memahami Konteks Aktif (Cabang & Gudang)

Pada bagian atas halaman terdapat banner **KONTEKS AKTIF** yang menampilkan cabang dan gudang yang sedang aktif (contoh: `CB-01 — Cabang Utama Demo / RTN-01 — Gudang Retur CB-01`).

- Gunakan dropdown **Pilih cabang aktif** untuk berpindah cabang.
- Gunakan dropdown **Pilih gudang aktif** untuk memilih gudang kerja yang diinginkan.

## 3. Menggunakan Filter Periode dan Cabang

Di bawah judul **Dashboard Owner & Operasional**, tersedia filter:
- Tanggal mulai dan tanggal akhir periode.
- Dropdown cabang (misalnya **Semua Cabang**).
- Klik tombol **Filter** untuk memperbarui data ringkasan sesuai rentang tanggal dan cabang yang dipilih.

## 4. Membaca Ringkasan KPI & Bagian Utama

Dashboard menampilkan empat kartu metrik utama (yang direkonsiliasi dari dokumen *posted*):
- **PENJUALAN PERIODE / HARI INI**
- **LABA KOTOR (GROSS PROFIT)**
- **NILAI PERSEDIAAN & STOK**
- **KAS NET & AP / AR**

Di bawah kartu KPI terdapat:
- **INDIKATOR BELUM FINAL** (PO Terbuka, Retur Pending, Transfer In-Transit).
- **Perbandingan Cabang (Periode Aktif)**.
- **Status Tiket Service & Fondasi**.
- **Daftar Cabang** beserta tautan **Lihat semua →** untuk membuka halaman manajemen cabang (`/branches`).

## 5. Navigasi Menu Sidebar & Keluar Aplikasi

Di sebelah kiri layar terdapat sidebar **i2ndstore ERP** dengan kotak pencarian **Cari menu** dan kelompok modul:
- **OPERASIONAL**, **KATALOG**, **INVENTORI & IMEI**, **PEMBELIAN**, **PENJUALAN & POS**, **SERVICE & PERBAIKAN**, **KEUANGAN & AKUNTANSI**, **LAPORAN, APPROVAL & AUDIT**, serta **PENGATURAN & AKSES**.
- Di bagian bawah sidebar tertera informasi pengguna aktif dan tombol **Keluar** untuk mengakhiri sesi.

**Hasil yang diharapkan:**

Pengguna dapat memantau ringkasan operasional toko, mengganti konteks cabang/gudang aktif, dan berpindah ke modul lain melalui sidebar.

---

## Troubleshooting

- Jika angka KPI terlihat kosong atau tidak sesuai periode yang diinginkan, periksa tanggal mulai, tanggal akhir, dan pilihan cabang lalu klik **Filter**.
- Jika menu tertentu tidak muncul di sidebar, periksa hak akses (*role & permission*) akun Anda melalui administrator.
