# PRD-12 --- Reports, QA, Security & Deployment

## Tujuan

Menyediakan laporan konsolidasi dan per cabang, hardening keamanan,
pengujian end-to-end, backup, monitoring, dan deployment production.

## Dashboard owner

-   Sales today / period.
-   Gross profit.
-   Purchase value.
-   Inventory value.
-   Low stock.
-   Stock in transit.
-   Service ticket status.
-   AP/AR due.
-   Cash/bank summary.
-   Branch comparison.

Semua angka harus berasal dari query/reporting yang dapat direkonsiliasi
ke dokumen sumber. Tandai data yang belum final atau belum diposting.

## Laporan

### Sales

-   Sales by date, branch, cashier, product, brand.
-   Sales by IMEI.
-   Discount and return.
-   Payment method mix.

### Inventory

-   Stock by branch/warehouse.
-   Stock card.
-   IMEI history.
-   Stock aging.
-   Low stock.
-   Stock opname variance.
-   Inventory valuation.
-   Transit stock.

### Purchasing

-   Purchase by supplier/branch/product.
-   Outstanding PO.
-   Receipt variance.
-   AP aging.

### Service

-   Tickets by status/branch/technician.
-   Turnaround time.
-   Parts consumption.
-   Service revenue and margin.

### Finance

-   General ledger.
-   Trial balance.
-   Profit & loss.
-   Balance sheet.
-   Cash flow.
-   AP/AR aging.
-   Cash and bank.

## Export

-   CSV/XLSX/PDF sesuai kebutuhan.
-   Export harus mematuhi branch scope dan permission.
-   File export besar diproses via queue.
-   Catat audit event untuk export sensitif.

## QA scenarios

1.  Branch A user tidak dapat membaca Branch B.
2.  IMEI sama tidak dapat diterima dua kali.
3.  Dua kasir tidak dapat menjual IMEI sama.
4.  Quantity tidak dapat oversold.
5.  Purchase receipt parsial.
6.  Transfer transit dan partial receipt.
7.  Return memulihkan stok dengan status inspeksi yang benar.
8.  Service part issue mengurangi stok sekali.
9.  Payment split dan partial.
10. Journal imbalance ditolak.
11. Duplicate webhook/request tidak membuat posting ganda.
12. Reversal mempertahankan histori.
13. Approval maker-checker.
14. Stock ledger cocok dengan stock balance.
15. Backup dapat direstore di environment staging.

## Security

-   HTTPS.
-   Secure session/cookie.
-   CSRF protection.
-   Rate limiting.
-   Input validation.
-   Authorization policy.
-   Branch/warehouse scoping.
-   Secrets dari environment/secret manager.
-   Database least privilege.
-   Backup terenkripsi.
-   Audit log append-only.
-   Dependency updates dan vulnerability checks.

## Deployment

-   Development, staging, production terpisah.
-   CI menjalankan lint, static analysis, migration test, unit/feature
    tests.
-   Migration production dilakukan dengan backup dan rencana rollback.
-   Queue worker dan scheduler dikelola process supervisor.
-   Monitoring error, latency, queue, database, storage.
-   Backup harian dan point-in-time recovery bila didukung.
-   Lakukan restore drill secara berkala.

## Acceptance criteria

1.  Dashboard menampilkan data sesuai filter.
2.  Seluruh report menghormati authorization scope.
3.  Export menghormati permission.
4.  QA scenarios inti otomatis dites.
5.  Staging deployment terdokumentasi.
6.  Backup dan restore berhasil diuji.
7.  Runbook incident dan deployment tersedia.
8.  Tidak ada credential production di repository.
