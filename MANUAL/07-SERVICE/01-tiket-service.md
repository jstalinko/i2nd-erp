# Tutorial Tiket Service & Perbaikan

> **Untuk:** Teknisi, Kasir/CS, Branch Manager
>
> **Tujuan:** Memahami cara melihat daftar tiket service, memfilter status perbaikan, menerima perangkat baru, dan mengelola detail tiket.
>
> **Prasyarat:** Login dengan akun yang memiliki akses ke kelompok menu **SERVICE & PERBAIKAN**.
>
> **Route:** `/service/tickets`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Membuka Daftar Tiket Service

Dari sidebar pada kelompok **SERVICE & PERBAIKAN**, klik **Tiket Service** (`/service/tickets`).

![Halaman Tiket Service dan Perbaikan](../assets/service/01-service-tickets.png)

*Gambar 1. Daftar tiket service menampilkan NO. TIKET, PELANGGAN, PERANGKAT, TEKNISI, BIAYA / SISA, STATUS, dan AKSI.*

## 2. Mencari dan Memfilter Tiket

- Gunakan kolom **Cari tiket, pelanggan, model HP, atau IMEI...** serta filter **Semua Cabang** dan **Semua Status** (`RECEIVED`, `CHECKING`, `WAITING_APPROVAL`, `WAITING_PART`, `IN_PROGRESS`, `QUALITY_CONTROL`, `COMPLETED`, `DELIVERED`, `CANCELLED`), lalu klik **Filter**.

## 3. Menerima Perangkat Baru & Mengelola Tiket

- Klik **+ Terima HP Service** (`/service/tickets/create`) untuk mencatat penerimaan perangkat service baru dari pelanggan.
- Klik **Kelola** pada baris tiket untuk menugaskan teknisi, mencatat diagnosa, menambahkan sparepart, memperbarui status, atau mencatat pembayaran service.

**Hasil yang diharapkan:**

Seluruh antrian perbaikan perangkat terpantau dari status diterima hingga selesai dan diserahkan ke pelanggan.

---

## Troubleshooting

- Pastikan sparepart yang akan dipakai pada tiket tersedia di gudang service (`SVC-01`) sebelum melakukan *issue part*.
