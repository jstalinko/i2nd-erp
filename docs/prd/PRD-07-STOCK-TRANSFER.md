# PRD-07 --- Inter-Warehouse & Inter-Branch Transfer

## Tujuan

Memindahkan barang antar gudang, termasuk lintas cabang, dengan status
transit dan penerimaan parsial.

## Tabel

### stock_transfers

`id, company_id FK, transfer_number, source_warehouse_id FK, destination_warehouse_id FK, requested_by, approved_by nullable, shipped_by nullable, received_by nullable, status, requested_at, shipped_at nullable, received_at nullable`

### stock_transfer_items

`id, stock_transfer_id FK, product_variant_id FK, quantity, received_quantity`

### stock_transfer_serials

`id, stock_transfer_item_id FK, product_serial_id FK`

## Status

`DRAFT, PENDING_APPROVAL, APPROVED, IN_TRANSIT, PARTIALLY_RECEIVED, RECEIVED, REJECTED, CANCELLED`.

## Aturan

-   Source dan destination harus berbeda.
-   Kedua warehouse harus aktif dan berada pada company yang sama.
-   Validasi stok available saat reservasi dan saat posting shipment.
-   Saat shipment posted: kurangi source, pindahkan serial ke
    transit/location transit, dan buat movement.
-   Saat receipt: pindahkan dari transit ke destination.
-   Partial receipt didukung.
-   Selisih/hilang/rusak memerlukan discrepancy record atau adjustment
    dengan approval.
-   Transfer posted tidak dihapus.
-   Hak approve mengikuti kebijakan maker-checker.

## Acceptance criteria

1.  User membuat transfer.
2.  Transfer memerlukan approval sesuai policy.
3.  Shipment mengurangi stok source dan membuat stok transit.
4.  Receipt menambah stok destination.
5.  Partial receipt dan discrepancy tercatat.
6.  IMEI dapat dilacak sepanjang perjalanan.
7.  Transfer tidak dapat mengirim stok melebihi available quantity.
