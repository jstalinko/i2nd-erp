# PRD-06 --- Sales, POS, Payment & Sales Return

## Tujuan

Menyediakan POS cepat dan aman untuk penjualan HP serialized dan produk
quantity.

## Tabel

### customers

`id, company_id FK, customer_code nullable, name, phone nullable, email nullable, address nullable, is_active`

### sales

`id, company_id FK, branch_id FK, warehouse_id FK, invoice_number, customer_id nullable FK, cashier_id FK, sale_date, status, subtotal, discount_total, tax_total, grand_total, paid_total, notes nullable, idempotency_key nullable unique, posted_at nullable`

### sale_items

`id, sale_id FK, product_variant_id FK, quantity, unit_price, discount_amount, tax_amount, unit_cost, line_total`

### sale_item_serials

`id, sale_item_id FK, product_serial_id FK` Unique `product_serial_id`
untuk mencegah unit dijual di dua item aktif.

### payments

Dibuat/diintegrasikan dalam PRD Finance; jangan membuat tabel payment
kedua.

### sale_returns

`id, sale_id FK, branch_id FK, return_number, reason, status, refund_total, created_by, approved_by nullable`

### sale_return_items

`id, sale_return_id FK, sale_item_id FK, quantity, condition, restock_warehouse_id nullable`

## Requirement

-   POS search, barcode scan, IMEI scan.
-   Cart, diskon, pajak sesuai konfigurasi, customer optional sesuai
    kebijakan.
-   Cash, transfer, QRIS/manual, split payment.
-   Pembayaran bertahap/kredit hanya bila diaktifkan.
-   Print/download receipt.
-   Idempotency untuk mencegah transaksi ganda akibat retry.
-   Lock stok/serial saat checkout.
-   Posted sale membuat stock movement dan jurnal.
-   Return memerlukan alasan dan approval sesuai aturan.
-   Barang retur harus diperiksa; tidak otomatis kembali menjadi
    AVAILABLE.
-   Unit cost disnapshot pada sale item untuk HPP.
-   Diskon melebihi threshold memerlukan approval.

## UI

-   POS desktop dan mobile responsive.
-   Barcode scanner bertindak sebagai keyboard input bila perangkat
    mendukung; sediakan input manual.
-   Cart dan pembayaran.
-   Riwayat transaksi.
-   Detail invoice.
-   Return workflow.

## Acceptance criteria

1.  Kasir dapat menjual quantity item dan IMEI.
2.  IMEI yang tidak available ditolak.
3.  Dua checkout bersamaan tidak dapat menjual IMEI sama.
4.  Pembayaran split menghasilkan alokasi yang tepat.
5.  Posted sale mengurangi stok dan membuat jurnal seimbang.
6.  Retry request dengan idempotency key tidak membuat invoice ganda.
7.  Return membalik stok/keuangan melalui dokumen baru, bukan mengubah
    invoice lama.
