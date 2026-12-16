# Tutorial Manajemen Pengguna & Akses Cabang

> **Untuk:** Owner, Super Admin
>
> **Tujuan:** Memahami cara melihat daftar pengguna, mencari pengguna berdasarkan status, serta menambah atau mengubah akses pengguna dan cabang.
>
> **Prasyarat:** Login sebagai akun dengan hak akses manajemen pengguna (`/users`).
>
> **Route:** `/users`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Membuka Halaman Pengguna & Akses Cabang

Dari sidebar pada kelompok menu **PENGATURAN & AKSES**, klik **Pengguna** untuk membuka halaman **Pengguna & Akses Cabang**.

![Halaman Pengguna dan Akses Cabang](../assets/admin/01-users-list.png)

*Gambar 1. Daftar pengguna beserta role global, assignment cabang, dan status aktif.*

## 2. Mencari dan Memfilter Pengguna

Gunakan kotak pencarian **Cari nama, email, telepon...** serta filter status (**Semua Status**, **Aktif**, **Nonaktif**), lalu klik tombol **Filter**.

## 3. Menambah atau Mengubah Pengguna

- Klik tombol **+ Tambah Pengguna** (`/users/create`) untuk membuat akun pengguna baru dan menetapkan role global maupun cabang/gudang kerjanya.
- Klik tautan **Edit** pada baris pengguna di tabel (**PENGGUNA**, **ROLE GLOBAL**, **ASSIGNMENT CABANG**, **STATUS**, **AKSI**) untuk memperbarui data atau hak akses.

**Hasil yang diharapkan:**

Administrator dapat memantau seluruh akun pengguna, memfilter status aktif/nonaktif, dan mengelola penugasan cabang/gudang secara terpusat.

---

## Troubleshooting

- Jika pengguna baru tidak dapat login, pastikan **STATUS** pengguna aktif dan assignment cabang/gudangnya sudah ditetapkan.
- Untuk mengatur detail izin per role, buka menu **Role & Permission** (`/roles`).
