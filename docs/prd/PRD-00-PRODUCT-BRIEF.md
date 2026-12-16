# PRD-00 --- Product Brief

## 1. Ringkasan

Membangun aplikasi ERP web responsif untuk perusahaan retail toko HP
dengan 9 cabang awal dan 50--100 karyawan. Sistem mengintegrasikan
master data, penjualan, pembelian, stok IMEI dan quantity, transfer,
service, pembelian HP bekas, keuangan, approval, audit, dan laporan.

## 2. Tujuan bisnis

-   Menyediakan satu sumber data operasional untuk seluruh cabang.
-   Mengetahui posisi dan nilai stok per cabang/gudang.
-   Menelusuri setiap HP melalui IMEI/serial number.
-   Mengurangi selisih stok dan transaksi tanpa otorisasi.
-   Menghasilkan laporan penjualan, pembelian, service, dan keuangan
    yang konsisten.
-   Mengurangi rekap manual dan mempercepat pengambilan keputusan owner.

## 3. Pengguna

Owner, super admin, finance, purchasing, auditor, branch manager,
cashier, sales, technician, warehouse staff.

## 4. Ruang lingkup

Termasuk: - Multi-company-ready data model, satu company aktif pada fase
awal. - 9 cabang awal; jumlah cabang dapat bertambah. - Multi-warehouse
per cabang. - Produk serialized dan quantity. - Barcode/IMEI scanning. -
Purchasing, POS, retur, transfer, stock opname. - Service HP seluruh
cabang. - Pembelian HP bekas. - Cash/bank, pembayaran, hutang/piutang,
double-entry accounting. - Approval dan audit log. - Dashboard dan
laporan.

Tidak termasuk fase awal: - Marketplace/e-commerce integration. -
Aplikasi native Android/iOS. - Payroll dan HRIS lengkap. - Integrasi
pajak/e-faktur otomatis. - Sinkronisasi offline POS penuh. - Integrasi
langsung dengan bank/QRIS kecuali diputuskan kemudian.

## 5. Asumsi dan keputusan yang perlu dikonfirmasi

-   Mata uang default IDR.
-   Timezone tampilan default Asia/Jakarta, dapat dikonfigurasi.
-   Pajak, metode valuasi, batas approval, kebijakan retur, dan aturan
    garansi harus dikonfirmasi bisnis.
-   Moving weighted average untuk item quantity; unit cost aktual untuk
    serialized.
-   Penjualan kredit hanya jika kebijakan perusahaan mengizinkan.
-   Gudang transit dipakai untuk transfer antar gudang.
-   Satu perusahaan aktif pada fase pertama; `company_id` tetap
    disiapkan untuk ekspansi.

## 6. Prinsip domain

-   Draft → (approval bila diwajibkan) → Posted.
-   Hanya transaksi posted yang memengaruhi saldo stok dan buku besar.
-   Posted document tidak diedit/dihapus; koreksi melalui reversal.
-   Semua mutasi stok harus memiliki referensi dokumen.
-   IMEI unik global; unit serialized hanya boleh berada di satu
    lokasi/status aktif.
-   Saldo stok dan ledger harus konsisten.
-   Jurnal harus seimbang.
-   Semua aksi penting memiliki actor, timestamp, dan audit trail.

## 7. KPI

-   Akurasi stok per cabang.
-   Selisih stock opname.
-   Omzet dan gross profit per cabang.
-   Nilai stok dan aging.
-   Waktu penyelesaian service.
-   Hutang/piutang jatuh tempo.
-   Persentase transaksi yang membutuhkan koreksi.
-   Kepatuhan approval.

## 8. Non-functional requirements

-   Web responsive untuk desktop, tablet, dan smartphone.
-   Authorization server-side dan branch scoping.
-   Database transaction untuk proses multi-entitas.
-   Backup terjadwal dan prosedur restore teruji.
-   Audit log tidak dapat diubah oleh pengguna operasional.
-   Error message tidak membocorkan data sensitif.
-   Target awal: 100 pengguna aktif terdaftar; kapasitas concurrent
    harus diuji berdasarkan pola penggunaan nyata.
-   Aplikasi harus tetap usable pada koneksi cabang yang stabil namun
    tidak selalu cepat. Offline penuh bukan komitmen fase awal.

## 9. Kriteria keberhasilan

Owner dapat melihat laporan gabungan; manager hanya melihat cabang yang
ditugaskan; IMEI dapat ditelusuri; stok quantity dan serialized akurat;
penjualan/pembelian memengaruhi stok dan keuangan dengan benar;
transaksi sensitif melalui approval; seluruh skenario inti memiliki
automated tests.
