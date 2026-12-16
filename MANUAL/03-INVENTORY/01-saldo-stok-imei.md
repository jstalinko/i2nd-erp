# Tutorial Saldo Stok Multi-Gudang & Pelacakan IMEI

> **Untuk:** Staff Gudang, Branch Manager, Purchasing, Auditor
>
> **Tujuan:** Memahami cara memantau saldo stok fisik/reservasi/tersedia per gudang, mengatur batas low-stock, serta melacak nomor IMEI/Serial unit.
>
> **Prasyarat:** Login dengan akun yang memiliki akses ke kelompok menu **INVENTORI & IMEI**.
>
> **Route:** `/inventory/balances`, `/inventory/serials`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Memantau Saldo Stok Multi-Gudang

Dari sidebar pada kelompok **INVENTORI & IMEI**, klik **Saldo Stok** (`/inventory/balances`).

![Halaman Saldo Stok Multi-Gudang](../assets/inventory/01-stock-balances.png)

*Gambar 1. Tabel saldo stok per cabang/gudang menampilkan kolom FISIK, RESERVASI, TERSEDIA, AVG COST, dan LOW-STOCK THRESHOLD.*

- Gunakan pencarian **Cari SKU atau nama produk/varian...**, filter **Semua Cabang**, **Semua Gudang**, atau centang **Low Stock Saja** untuk melihat stok menipis.
- Untuk mengubah ambang batas stok minimum pada baris tertentu, isi nilai threshold lalu klik **Set**.
- Klik **+ Catat Mutasi Stok** (`/inventory/movements/create`) jika perlu mencatat pergerakan stok.

## 2. Melacak IMEI & Serial Unit

Dari sidebar pada kelompok **INVENTORI & IMEI**, klik **IMEI & Serial** (`/inventory/serials`).

![Halaman Pelacakan IMEI dan Serial Unit](../assets/inventory/02-serials-imei.png)

*Gambar 2. Daftar pelacakan IMEI/Serial lengkap dengan lokasi aktif, status unit, dan unit cost.*

- Ketik atau scan pada kolom **Scan / ketik IMEI1, IMEI2, Serial Number, atau SKU...**, pilih filter **Semua Gudang** atau **Semua Status**, lalu klik **Cari**.
- Klik **Histori** pada baris unit untuk melihat riwayat perpindahan IMEI/Serial tersebut.

**Hasil yang diharapkan:**

Pengguna dapat mengetahui jumlah stok fisik vs tersedia di setiap gudang dan melacak posisi maupun status setiap unit ber-IMEI.

---

## Troubleshooting

- Jika stok fisik ada tetapi kolom **TERSEDIA** nol, periksa apakah stok sedang tertahan di menu **Reservasi Stok** (`/inventory/reservations`).
- Jika IMEI tidak muncul di gudang toko (`STORE-01`), periksa kolom **LOKASI AKTIF** untuk memastikan unit tidak masih berada di `MAIN-01` atau `TRN-01`.
