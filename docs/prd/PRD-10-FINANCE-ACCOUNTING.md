# PRD-10 --- Finance, Payments & Double-Entry Accounting

## Tujuan

Menyatukan kas, bank, pembayaran, hutang, piutang, biaya, persediaan,
revenue, HPP, dan laporan akuntansi.

## Tabel

### accounts

`id, company_id FK, parent_id nullable FK, code, name, account_type, normal_balance, is_active`
Jenis: `ASSET, LIABILITY, EQUITY, REVENUE, EXPENSE`.

### financial_accounts

`id, company_id FK, branch_id nullable FK, account_id FK, name, account_kind, is_active`
Untuk kas kecil, rekening bank, clearing QRIS, dan akun pembayaran
terkait.

### payment_methods

`id, company_id FK, code, name, method_type, is_active`.

### payments

`id, company_id FK, branch_id FK, payment_number, direction, payment_method_id FK, financial_account_id FK, amount DECIMAL, paid_at, status, reference_type nullable, reference_id nullable, idempotency_key nullable unique, created_by`.

### payment_allocations

`id, payment_id FK, allocatable_type, allocatable_id, amount`. Validasi
total alokasi tidak melebihi nilai pembayaran dan tidak melebihi saldo
dokumen yang harus dibayar.

### financial_transactions

`id, company_id FK, branch_id nullable FK, transaction_number, transaction_date, description, source_type nullable, source_id nullable, status, posted_at, posted_by`.

### financial_transaction_lines

`id, financial_transaction_id FK, account_id FK, debit DECIMAL, credit DECIMAL, description nullable`.
Check debit/credit non-negative dan hanya salah satunya bernilai positif
per line.

### supplier_invoices

`id, company_id FK, supplier_id FK, purchase_order_id nullable FK, invoice_number, invoice_date, due_date nullable, total, paid_total, status`.

### customer_receivables

`id, company_id FK, customer_id FK, sale_id FK, due_date nullable, total, paid_total, status`.

### expenses

`id, company_id FK, branch_id FK, expense_number, category_id FK, financial_account_id FK, amount, expense_date, description, status, created_by, approved_by nullable`.

### expense_categories

`id, company_id FK, code, name, account_id FK`.

## Accounting rules

-   Gunakan DECIMAL, jangan FLOAT.
-   Setiap journal entry harus balance.
-   Posted journal immutable.
-   Reversal membuat jurnal lawan dengan referensi jurnal asal.
-   Setiap sumber transaksi hanya boleh menghasilkan jurnal posting yang
    sesuai satu kali.
-   Posting jurnal dilakukan dalam transaksi database.
-   Simpan unit cost pada sale item untuk HPP.
-   Inventory quantity menggunakan moving weighted average bila metode
    ini disetujui.
-   Serialized item memakai unit acquisition cost.
-   Pajak dan perlakuan pajak perlu keputusan akuntan/perusahaan sebelum
    production.
-   Period closing dan larangan posting ke periode tertutup harus
    disiapkan.

## Contoh jurnal

Pembelian kredit: Debit Inventory; Credit Accounts Payable.

Penjualan: Debit Cash/Bank/Receivable; Credit Sales Revenue. Debit Cost
of Goods Sold; Credit Inventory.

Pembayaran hutang: Debit Accounts Payable; Credit Cash/Bank.

Biaya operasional: Debit Expense; Credit Cash/Bank atau Accounts
Payable.

## Laporan

-   General ledger.
-   Trial balance.
-   Profit & loss.
-   Balance sheet.
-   Cash flow.
-   AP aging.
-   AR aging.
-   Cash/bank by branch.
-   Gross profit by branch/product.

## Acceptance criteria

1.  Posting jurnal wajib balance.
2.  Pembayaran split dan partial allocation didukung.
3.  Tidak ada double posting pada retry.
4.  Saldo hutang/piutang direkonsiliasi dengan alokasi pembayaran.
5.  Reversal menghasilkan jurnal lawan.
6.  Laporan keuangan dapat difilter periode dan branch.
7.  Finance access dan approval diuji.
