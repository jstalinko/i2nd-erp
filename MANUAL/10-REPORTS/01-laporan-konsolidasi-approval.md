# Tutorial Laporan Konsolidasi & Approval Workflow

> **Untuk:** Owner, Branch Manager, Auditor, Super Admin
>
> **Tujuan:** Memahami cara membaca laporan konsolidasi operasional beserta ekspor CSV, serta mengelola policy dan antrian Approval Workflow.
>
> **Prasyarat:** Login dengan akun yang memiliki akses ke kelompok menu **LAPORAN, APPROVAL & AUDIT**.
>
> **Route:** `/reports`, `/governance/approvals`
>
> **Viewport:** `1440x900` (Desktop)
>
> **Status:** `VERIFIED`
>
> **Terakhir diverifikasi:** 2026-12-17

---

## 1. Membuka Laporan Konsolidasi Operasional

Dari sidebar pada kelompok **LAPORAN, APPROVAL & AUDIT**, klik **Laporan Konsolidasi** (`/reports`).

![Halaman Laporan Konsolidasi Operasional](../assets/reports/01-consolidated-reports.png)

*Gambar 1. Laporan Konsolidasi Operasional dengan filter tanggal/cabang, tab analisis, dan tautan ekspor CSV.*

- Atur filter **Dari**, **Sampai**, dan **Cabang**, lalu klik **Filter**.
- Gunakan tab **Penjualan & IMEI**, **Inventori & Aging**, **Pembelian & PO**, dan **Service & Teknisi** untuk melihat rincian operasional.
- Gunakan tautan **CSV Sales IMEI**, **CSV Valuasi Stok**, atau **CSV Service** untuk mengunduh data dalam format CSV.
- Klik **Buka Laporan Akuntansi (P&L / Neraca) →** untuk berpindah ke `/finance/reports`.

## 2. Mengelola Approval Workflow & Policies

Dari sidebar pada kelompok **LAPORAN, APPROVAL & AUDIT**, klik **Approval Workflow** (`/governance/approvals`).

![Halaman Approval Workflow dan Policies](../assets/reports/02-approvals.png)

*Gambar 2. Form pembuatan policy approval baru, daftar Policy Aktif, dan Antrian Permintaan Approval.*

- Pada form **Buat Policy Approval Baru**, isi kode policy, nama, tipe dokumen, cabang, **Threshold (Rp)**, level persetujuan (**+ Tambah Level Step**), dan centang **Maker-Checker Wajib** bila diperlukan, lalu klik **Simpan Policy**.
- Pantau daftar **Policy Aktif** dan proses persetujuan dokumen pada bagian **Antrian Permintaan Approval**.

**Hasil yang diharapkan:**

Manajemen dapat memantau performa konsolidasi lintas modul dan menegakkan kontrol persetujuan berjenjang pada transaksi bernilai besar.

---

## Troubleshooting

- Untuk melihat riwayat lengkap perubahan data dan aktivitas pengguna, buka menu **Audit Trail** (`/governance/audit-logs`).
