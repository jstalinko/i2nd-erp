# PRD-09 --- Used Phone Procurement

## Tujuan

Mencatat pembelian HP bekas dari pelanggan dengan pemeriksaan kondisi,
IMEI, persetujuan harga, pembayaran, dan penerimaan stok.

## Tabel

### used_phone_purchases

`id, company_id FK, branch_id FK, purchase_number, customer_id FK, purchase_date, status, subtotal, total, created_by, approved_by nullable`

### used_phone_inspections

`id, used_phone_purchase_id FK, imei1, imei2 nullable, brand, model, storage, color, condition_grade, functional_test, cosmetic_notes, inspection_result, inspected_by, inspected_at`

### used_phone_items

`id, used_phone_purchase_id FK, product_variant_id FK, product_serial_id FK, agreed_price, target_warehouse_id FK`

## Requirement

-   Data pelanggan penjual.
-   Input dan validasi IMEI.
-   Pemeriksaan kondisi fisik/fungsi.
-   Foto perangkat dan dokumen yang diperlukan.
-   Grade kondisi: configurable, contoh
    `LIKE_NEW, GOOD, FAIR, DEFECTIVE`.
-   Harga penawaran dan harga disepakati.
-   Approval jika harga melewati batas atau margin policy.
-   Persetujuan dan bukti pembayaran.
-   Setelah accepted dan posted, buat product serial kondisi USED dan
    stock movement.
-   Unit dapat masuk status QC/inspection sebelum available for sale.
-   Jangan menyimpan data identitas sensitif yang tidak diperlukan;
    akses dibatasi.

## Acceptance criteria

1.  IMEI duplikat ditolak.
2.  Transaksi dapat ditolak sebelum pembayaran.
3.  Unit tidak masuk available stock sebelum proses selesai.
4.  Pembayaran tercatat di finance.
5.  Unit bekas memiliki cost dan condition.
6.  Riwayat pembelian dan inspeksi dapat diaudit.
