# Tutorial Keuangan, Jurnal Umum & Laporan Akuntansi

> **Untuk:** Finance, Owner, Auditor
>
> **Tujuan:** Memahami pengelolaan Chart of Accounts & Kas/Bank, pencatatan Jurnal Umum & penutupan periode, serta pembacaan Laporan Keuangan.
>
> **Prasyarat:** Login dengan akun yang memiliki akses ke kelompok menu **KEUANGAN & AKUNTANSI**.
>
> **Route:** `/finance/accounts`, `/finance/journals`, `/finance/reports`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Mengelola Chart of Accounts & Akun Kas/Bank

Dari sidebar pada kelompok **KEUANGAN & AKUNTANSI**, klik **Akun & Kas/Bank** (`/finance/accounts`).

![Halaman Chart of Accounts dan Akun Kas/Bank](../assets/finance/01-finance-accounts.png)

*Gambar 1. Halaman Chart of Accounts (CoA) dan daftar Akun Kas / Bank / Clearing beserta form penambahannya.*

- Gunakan form **Tambah Akun CoA** (tombol **+ Akun CoA**) untuk menambah kode akun akuntansi baru.
- Gunakan form **Tambah Akun Kas / Bank / Clearing** (tombol **+ Akun Kas/Bank**) untuk mendaftarkan kas operasional, rekening bank, atau akun clearing QRIS per cabang.

## 2. Mengelola Jurnal Umum & Periode Akuntansi

Dari sidebar pada kelompok **KEUANGAN & AKUNTANSI**, klik **Jurnal & Periode** (`/finance/journals`).

![Halaman Jurnal Umum dan Penutupan Periode](../assets/finance/02-finance-journals.png)

*Gambar 2. Form Posting Jurnal Manual, Periode Akuntansi (Closing), dan daftar jurnal yang sudah terposting.*

- Pada **Posting Jurnal Manual (Wajib Seimbang)**, pilih cabang, tanggal, isi keterangan, tambahkan baris akun via **+ Tambah Baris** (total Debit dan Kredit harus seimbang), lalu klik **Posting Jurnal**.
- Pada **Periode Akuntansi (Closing)**, buat periode baru dengan **+ Periode** atau tutup/buka kembali periode akuntansi.
- Untuk membalik jurnal yang sudah terposting, gunakan tombol **Reverse** pada jurnal terkait.

## 3. Membaca Laporan Keuangan & Akuntansi

Dari sidebar pada kelompok **KEUANGAN & AKUNTANSI**, klik **Laporan Keuangan** (`/finance/reports`).

![Halaman Laporan Keuangan dan Akuntansi](../assets/finance/03-finance-reports.png)

*Gambar 3. Halaman Laporan Keuangan dengan ringkasan Total Pendapatan, Total Beban & HPP, Laba Bersih, dan 9 tab laporan.*

- Atur filter **Dari Tanggal**, **Sampai Tanggal**, dan **Cabang**, lalu klik **Terapkan Filter**.
- Pilih tab laporan yang dibutuhkan: **Laba Rugi (P&L)**, **Neraca**, **Trial Balance**, **General Ledger**, **Arus Kas**, **Kas/Bank Cabang**, **AP Aging**, **AR Aging**, atau **Gross Profit**.

**Hasil yang diharapkan:**

Tim finance dan owner dapat mengelola akun kas/bank, memposting jurnal seimbang, dan memantau laporan keuangan secara real-time.

---

## Troubleshooting

- Jika tombol **Posting Jurnal** gagal, pastikan total kolom **Debit** sama dengan total kolom **Kredit** dan periode tanggal tidak berstatus tertutup (*closed*).
- Untuk pembayaran hutang/piutang dan biaya operasional, gunakan menu **Pembayaran AP & AR** (`/finance/settlements`) dan **Biaya Operasional** (`/finance/expenses`).
