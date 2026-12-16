# Tutorial Login Aplikasi

> **Untuk:** Semua pengguna
>
> **Tujuan:** Memahami cara masuk (login) ke aplikasi i2ndstore ERP.
>
> **Prasyarat:** Memiliki akun (email dan password) yang sudah dibuat oleh administrator.
>
> **Route:** `/login`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Membuka Halaman Login

Buka browser dan akses alamat halaman login aplikasi (`http://127.0.0.1:8001/login` pada environment lokal). Halaman akan menampilkan judul **Masuk ke i2ndstore ERP**.

![Halaman Login i2ndstore ERP](../assets/getting-started/01-login-page.png)

*Gambar 1. Tampilan awal halaman login i2ndstore ERP.*

## 2. Mengisi Email dan Password

Masukkan kredensial akun Anda pada kolom **Email** dan **Password**. Jika ingin sesi tetap tersimpan, centang opsi **Ingat sesi saya**.

![Form Login Terisi](../assets/getting-started/02-login-form.png)

*Gambar 2. Pengisian kolom Email dan Password pada form login.*

## 3. Klik Tombol Masuk

Klik tombol **Masuk** untuk mengirim kredensial dan masuk ke sistem.

**Hasil yang diharapkan:**

Pengguna berhasil masuk dan diarahkan ke halaman **Dashboard Owner & Operasional** (`/dashboard`).

![Halaman Dashboard Setelah Login](../assets/getting-started/03-dashboard.png)

*Gambar 3. Halaman dashboard yang tampil setelah login berhasil.*

---

## Troubleshooting

Jika login gagal:
- Periksa kembali penulisan **Email** dan **Password**.
- Jika lupa password, klik tautan **Lupa password?** di bawah form untuk masuk ke halaman reset password (`/forgot-password`).
- Hubungi administrator apabila akun belum aktif atau terkunci.
