# Tutorial Kasir POS (Penjualan Toko)

> **Untuk:** Kasir, Sales, Branch Manager
>
> **Tujuan:** Memahami antarmuka Kasir POS, pemilihan gudang POS, scan barcode/IMEI, pengisian keranjang, hingga opsi pembayaran split payment.
>
> **Prasyarat:** Login dengan akun yang memiliki akses **Kasir POS** (`/sales/pos`).
>
> **Route:** `/sales/pos`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Membuka Halaman Kasir POS

Dari sidebar pada kelompok **PENJUALAN & POS**, klik **Kasir POS** (`/sales/pos`).

![Halaman Kasir POS](../assets/sales/01-pos-screen.png)

*Gambar 1. Tampilan layar Kasir POS dengan area scan, katalog stok gudang aktif, keranjang belanja, dan panel pembayaran.*

## 2. Memilih Gudang POS & Memindai Produk / IMEI

- Pada bagian **Pilih gudang POS**, pastikan gudang toko aktif sudah sesuai (misalnya `STORE-01`).
- Pada bagian **SCAN BARCODE / SKU / IMEI**, ketik atau scan kode pada kolom **Scan atau ketik IMEI / Barcode / SKU lalu tekan Enter...** lalu tekan Enter atau klik tombol **Scan**.
- Alternatifnya, cari dan pilih item langsung dari panel **Katalog Stok Gudang Aktif** menggunakan kolom **Cari produk, SKU, atau IMEI...**.

## 3. Mengatur Pelanggan & Pembayaran (Split Payment)

Pada panel kanan **Keranjang** dan **PEMBAYARAN (SPLIT PAYMENT)**:
- Pilih pelanggan pada dropdown **Pelanggan (Opsional)** (default: **Walk-in Customer**).
- Tambahkan **Catatan struk (opsional)...** bila perlu.
- Pilih metode pembayaran (**Tunai (Cash)**, **Transfer Bank**, atau **QRIS / Manual**) dan isi kolom **Nominal**.
- Gunakan tombol **Uang Pas** untuk mengisi nominal otomatis sesuai total tagihan, atau klik **+ Metode** jika pembayaran menggunakan lebih dari satu metode (*split payment*).
- Setelah keranjang terisi dan pembayaran sesuai, klik **Bayar & Posting Invoice**.

Untuk melihat transaksi sebelumnya, klik tautan **Riwayat Invoice** (`/sales`) di pojok kanan atas.

**Hasil yang diharapkan:**

Transaksi penjualan terposting, stok gudang/IMEI berkurang otomatis, dan struk invoice siap dicetak.

---

## Troubleshooting

- Jika tombol **Bayar & Posting Invoice** nonaktif, pastikan keranjang tidak kosong dan **Total Dibayar** sudah memenuhi **Grand Total**.
- Jika produk/IMEI tidak muncul di katalog POS, periksa apakah stok berada di gudang yang dipilih pada dropdown **Pilih gudang POS**.
