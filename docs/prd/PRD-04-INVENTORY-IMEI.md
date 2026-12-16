# PRD-04 --- Inventory, IMEI, Stock Ledger & Stock Opname

## Tujuan

Membangun inventory multi-warehouse dengan dua pola: serialized per unit
dan quantity per varian.

## Tabel

### product_serials

`id, product_variant_id FK, imei1, imei2 nullable, serial_number nullable, warehouse_id FK nullable, status, condition, unit_cost DECIMAL, received_at nullable, sold_at nullable, timestamps`
IMEI harus unique global. Buat validasi silang agar IMEI1/IMEI2 tidak
bertabrakan antarbaris. Pertimbangkan partial unique index untuk nilai
nullable.

### stock_balances

`id, warehouse_id FK, product_variant_id FK, quantity DECIMAL, reserved_quantity DECIMAL, updated_at`
Unique `(warehouse_id, product_variant_id)`. Quantity tidak boleh
negatif kecuali kebijakan khusus yang disetujui.
`reserved_quantity <= quantity`.

### stock_movements

`id, company_id FK, branch_id FK, movement_number, movement_type, reference_type, reference_id, status, posted_at, posted_by, created_by`
\### stock_movement_items
`id, stock_movement_id FK, product_variant_id FK, from_warehouse_id nullable FK, to_warehouse_id nullable FK, quantity DECIMAL, unit_cost nullable`
\### stock_movement_serials
`id, stock_movement_item_id FK, product_serial_id FK` \###
stock_reservations
`id, warehouse_id FK, product_variant_id FK, reference_type, reference_id, quantity, status, expires_at nullable`
\### stock_opnames
`id, branch_id FK, warehouse_id FK, opname_number, status, started_at, completed_at, created_by, approved_by nullable`
\### stock_opname_items
`id, stock_opname_id FK, product_variant_id FK, system_qty, physical_qty nullable, difference_qty nullable`
\### stock_adjustments
`id, branch_id FK, warehouse_id FK, adjustment_number, reason, status, approved_by nullable`

## Status serial

`RECEIVED, AVAILABLE, RESERVED, IN_TRANSIT, SOLD, RETURNED, UNDER_SERVICE, DEFECTIVE, WRITTEN_OFF`.
Tentukan transisi yang valid; jangan menerima status arbitrary.

## Movement types

`RECEIPT, SALE, SALE_RETURN, TRANSFER_OUT, TRANSFER_IN, SERVICE_ISSUE, SERVICE_RETURN, USED_PURCHASE, ADJUSTMENT, REVERSAL`.

## Aturan

-   Saldo adalah projection/cache; ledger adalah histori mutasi.
-   Semua posting ledger dan saldo dilakukan dalam DB transaction.
-   Gunakan row lock saat mengurangi stok.
-   Cegah overselling pada concurrent checkout.
-   IMEI tidak boleh berada di dua warehouse sekaligus.
-   Serial yang SOLD tidak boleh dijual lagi tanpa alur retur sah.
-   Reservation mengurangi available stock, bukan physical stock.
-   Transfer transit harus punya pasangan mutasi keluar dan masuk.
-   Posted movement tidak dapat diedit/dihapus.
-   Quantity serialized harus konsisten dengan jumlah serial yang
    dilampirkan.
-   Unit cost disimpan untuk costing dan audit.

## UI

-   Stock by branch/warehouse.
-   IMEI search dan history.
-   Scan barcode/IMEI.
-   Stock card/movement history.
-   Reservation.
-   Stock opname.
-   Adjustment dengan approval.
-   Low-stock threshold dapat dikonfigurasi per variant/warehouse.

## Acceptance criteria

1.  Penerimaan serialized membuat serial unit dan menambah saldo.
2.  Penerimaan quantity menambah saldo quantity.
3.  Penjualan/transfer/service issue mengurangi saldo secara atomik.
4.  IMEI unik dan hanya satu lokasi aktif.
5.  Concurrent sale tidak dapat menjual unit yang sama dua kali.
6.  Stock opname dapat menghitung selisih dan membuat adjustment setelah
    approval.
7.  Setiap saldo dapat direkonsiliasi dengan ledger.
8.  Test mencakup concurrency, reversal, dan branch authorization.
