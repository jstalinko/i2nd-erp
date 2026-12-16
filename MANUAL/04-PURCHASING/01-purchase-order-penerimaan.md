# Tutorial Purchase Order & Penerimaan Barang (Goods Receipt)

> **Untuk:** Purchasing, Staff Gudang, Branch Manager
>
> **Tujuan:** Memahami cara memantau daftar Purchase Order (PO), membuat PO baru, serta melihat daftar penerimaan barang (Goods Receipt).
>
> **Prasyarat:** Login dengan akun yang memiliki akses ke kelompok menu **PEMBELIAN** (`Purchase Order` dan `Goods Receipt`).
>
> **Route:** `/purchasing/orders`, `/purchasing/receipts`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Mengelola Purchase Order (PO)

Dari sidebar pada kelompok **PEMBELIAN**, klik **Purchase Order** (`/purchasing/orders`).

![Halaman Purchase Order](../assets/purchasing/01-purchase-orders.png)

*Gambar 1. Daftar Purchase Order (PO) lengkap dengan kolom NOMOR PO, TANGGAL, SUPPLIER, CABANG / GUDANG, GRAND TOTAL, STATUS, dan AKSI.*

- Gunakan pencarian **Cari nomor PO atau supplier...** dan filter **Semua Status**, lalu klik **Filter**.
- Klik **+ Buat Purchase Order** (`/purchasing/orders/create`) untuk membuat dokumen pemesanan barang ke supplier.

## 2. Memantau Goods Receipt (Penerimaan Barang)

Dari sidebar pada kelompok **PEMBELIAN**, klik **Goods Receipt** (`/purchasing/receipts`).

![Halaman Goods Receipt](../assets/purchasing/02-goods-receipts.png)

*Gambar 2. Daftar Goods Receipt (Penerimaan Barang) menampilkan NO. RECEIPT, NO. PO, SUPPLIER, GUDANG, TOTAL COST, INVOICE AP, dan AKSI.*

**Hasil yang diharapkan:**

Tim purchasing dan gudang dapat melacak seluruh pemesanan barang ke supplier hingga status penerimaan barang dan keterkaitannya dengan invoice hutang (AP).

---

## Troubleshooting

- Pastikan data supplier sudah terdaftar di menu **Supplier** (`/purchasing/suppliers`) sebelum membuat PO baru.
- Jika PO bernilai di atas batas (*threshold*), periksa status persetujuan di **Approval Workflow** (`/governance/approvals`).
