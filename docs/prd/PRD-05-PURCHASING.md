# PRD-05 --- Supplier, Purchase Order & Goods Receipt

## Tujuan

Mengelola pembelian supplier, penerimaan parsial, retur pembelian, dan
hutang.

## Tabel

### suppliers

`id, company_id FK, code, name, phone nullable, email nullable, address nullable, tax_number nullable, payment_terms_days, is_active`
Unique `(company_id, code)`.

### purchase_orders

`id, company_id FK, branch_id FK, supplier_id FK, warehouse_id FK, po_number, order_date, expected_date nullable, status, subtotal, discount_total, tax_total, grand_total, notes nullable, created_by, approved_by nullable, posted_at nullable`

### purchase_order_items

`id, purchase_order_id FK, product_variant_id FK, quantity, unit_price, discount_amount, tax_amount, line_total`

### goods_receipts

`id, company_id FK, branch_id FK, warehouse_id FK, purchase_order_id FK, receipt_number, received_at, status, received_by, posted_at nullable`

### goods_receipt_items

`id, goods_receipt_id FK, purchase_order_item_id FK, product_variant_id FK, qty_expected, qty_received, unit_cost`

### goods_receipt_serials

`id, goods_receipt_item_id FK, product_serial_id FK`

### purchase_returns

`id, branch_id FK, supplier_id FK, goods_receipt_id FK, return_number, reason, status, total`

## Requirement

-   Supplier CRUD.
-   PO draft, submit, approval, cancel.
-   Penerimaan parsial dan beberapa receipt per PO.
-   Scan IMEI saat penerimaan serialized.
-   Quantity received tidak boleh melebihi outstanding PO kecuali
    override berizin.
-   Receipt posted membuat stock movement.
-   Hutang supplier tercipta sesuai invoice/receipt policy yang
    diputuskan.
-   Retur supplier membuat movement keluar dan pengurangan hutang/credit
    note.
-   Pembayaran supplier dikerjakan di modul finance.

## Acceptance criteria

1.  PO dapat dibuat dan diajukan approval.
2.  PO approved tidak otomatis menambah stok.
3.  Goods receipt posted menambah stok.
4.  Penerimaan parsial memperbarui outstanding quantity.
5.  IMEI duplikat ditolak.
6.  Retur tidak dapat melebihi jumlah yang diterima dan belum diretur.
7.  Semua tindakan memiliki audit trail dan scope cabang.
