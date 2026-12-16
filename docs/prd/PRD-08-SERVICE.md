# PRD-08 --- Service & Repair Management

## Tujuan

Mengelola penerimaan HP service di semua cabang, diagnosis, pekerjaan
teknisi, sparepart, pembayaran, QC, dan garansi.

## Tabel

### service_tickets

`id, company_id FK, branch_id FK, ticket_number, customer_id FK, device_brand nullable, device_model, imei nullable, serial_number nullable, complaint, physical_condition, assigned_technician_id nullable, status, received_at, promised_at nullable, delivered_at nullable`

### service_diagnoses

`id, service_ticket_id FK, diagnosis, estimated_labor, estimated_parts, total_estimate, customer_approved_at nullable, notes nullable`

### service_parts

`id, service_ticket_id FK, product_variant_id FK, warehouse_id FK, quantity, unit_cost, issue_status`

### service_status_histories

`id, service_ticket_id FK, from_status nullable, to_status, changed_by, notes nullable, created_at`

### service_payments

Gunakan `payments` dan `payment_allocations` dari finance. Tabel ini
tidak boleh menjadi sumber pembayaran duplikat.

### service_warranties

`id, service_ticket_id FK, warranty_start, warranty_end, terms, status`

## Status

`RECEIVED, CHECKING, WAITING_APPROVAL, WAITING_PART, IN_PROGRESS, QUALITY_CONTROL, COMPLETED, DELIVERED, CANCELLED`.

## Requirement

-   Registrasi customer dan perangkat.
-   Foto kondisi masuk melalui attachments.
-   Catatan kelengkapan perangkat.
-   Diagnosis dan estimasi biaya.
-   Persetujuan pelanggan dicatat.
-   Assign teknisi.
-   Issue sparepart hanya saat pemakaian dikonfirmasi.
-   Sparepart quantity mengurangi inventory.
-   Pendapatan jasa dan sparepart dapat dilaporkan terpisah.
-   QC sebelum penyerahan.
-   Garansi service configurable.
-   Perangkat milik pelanggan tidak dianggap sebagai inventory
    perusahaan.

## Acceptance criteria

1.  Semua cabang dapat membuat tiket service.
2.  Tiket memiliki nomor unik.
3.  Status transition tervalidasi.
4.  Teknisi hanya melihat tiket sesuai akses.
5.  Pemakaian sparepart mengurangi stok sekali saja.
6.  Pembayaran terhubung ke finance.
7.  Riwayat status dan foto dapat dilihat oleh user berizin.
