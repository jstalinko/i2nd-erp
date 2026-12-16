# Tutorial Riwayat Penjualan & Retur Penjualan

> **Untuk:** Kasir, Sales, Branch Manager, Finance, Auditor
>
> **Tujuan:** Memahami cara melihat daftar invoice penjualan, membuka detail/struk transaksi, serta memantau dokumen retur penjualan.
>
> **Prasyarat:** Login dengan akun yang memiliki akses **Riwayat Penjualan** dan **Retur Penjualan**.
>
> **Route:** `/sales`, `/sales/returns`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Melihat Riwayat Penjualan

Dari sidebar pada kelompok **PENJUALAN & POS**, klik **Riwayat Penjualan** (`/sales`).

![Halaman Riwayat Penjualan](../assets/sales/02-sales-list.png)

*Gambar 1. Daftar invoice penjualan dengan kolom INVOICE, TANGGAL, CABANG / GUDANG, PELANGGAN, KASIR, GRAND TOTAL, STATUS, dan AKSI.*

- Gunakan kotak **Cari no. invoice / pelanggan...** dan filter **Semua Cabang**, lalu klik **Filter**.
- Klik **Detail** pada baris invoice untuk melihat rincian item atau mengajukan retur, atau klik **Struk** untuk mencetak ulang struk penjualan.
- Klik **+ Buka Kasir POS** untuk langsung menuju layar kasir (`/sales/pos`).

## 2. Memantau Retur Penjualan

Dari sidebar pada kelompok **PENJUALAN & POS**, klik **Retur Penjualan** (`/sales/returns`).

![Halaman Retur Penjualan](../assets/sales/03-sales-returns.png)

*Gambar 2. Halaman daftar Retur Penjualan menampilkan NO. RETUR, CABANG, INVOICE ASAL, ALASAN, NILAI REFUND, STATUS, dan AKSI.*

**Hasil yang diharapkan:**

Pengguna dapat menelusuri setiap invoice penjualan, mencetak struk, serta memantau status persetujuan dan posting dokumen retur penjualan.

---

## Troubleshooting

- Jika invoice belum muncul, periksa pilihan filter cabang atau kata kunci pencarian lalu klik **Filter**.
- Dokumen retur penjualan baru dibuat dari halaman **Detail** invoice asal (`/sales/{sale}`).
