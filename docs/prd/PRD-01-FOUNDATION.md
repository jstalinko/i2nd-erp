# PRD-01 --- Foundation, Company, Branch & Warehouse

## Tujuan

Membangun fondasi aplikasi, struktur perusahaan, cabang, gudang,
konfigurasi dasar, dan pola nomor dokumen.

## Scope

-   Scaffold sesuai stack repository.
-   Company, branch, warehouse.
-   Konfigurasi timezone, currency, locale.
-   Status aktif/nonaktif.
-   Document sequence yang aman terhadap concurrent request.
-   Layout aplikasi dasar dan health check.

## Tabel

### companies

`id, name, code, legal_name, tax_number nullable, currency_code, timezone, is_active, timestamps`

### branches

`id, company_id FK, code, name, address, city, province, postal_code nullable, phone nullable, is_active, timestamps`
Unique: `(company_id, code)`.

### warehouses

`id, branch_id FK, code, name, type, address nullable, is_active, timestamps`
Unique: `(branch_id, code)`. Type awal:
`STORE, MAIN, SERVICE, TRANSIT, RETURN`. Warehouse harus dimiliki satu
branch.

### document_sequences

`id, company_id, branch_id nullable, document_type, prefix, period_key, current_number, padding, timestamps`
Unique key harus mencakup company, branch (dengan strategi null yang
aman), document_type, period_key. Gunakan row lock/atomic update; jangan
memakai `MAX(number)+1`.

## Aturan

-   Jangan hardcode hanya 9 cabang; 9 adalah data awal.
-   Jangan hardcode daftar nama cabang.
-   Kode cabang dan gudang tidak boleh berubah jika sudah digunakan
    dokumen, kecuali proses administrasi khusus.
-   Cabang nonaktif tidak boleh menerima transaksi baru, tetapi histori
    tetap dapat dibaca.
-   Warehouse tidak boleh dipindahkan ke branch lain setelah memiliki
    transaksi.
-   Semua tabel operasional berikutnya harus mengacu pada
    company/branch/warehouse yang benar.

## UI

-   Company settings.
-   Branch list/create/edit/detail.
-   Warehouse list/create/edit/detail.
-   Pilih cabang aktif untuk pengguna multi-branch.
-   Tampilkan konteks cabang dan gudang aktif secara jelas.

## Acceptance criteria

1.  Admin dapat membuat dan mengelola company, branch, warehouse.
2.  Cabang dapat memiliki beberapa warehouse.
3.  Kode unik sesuai aturan.
4.  Cabang/gudang nonaktif tidak dapat dipakai untuk transaksi baru.
5.  Sequence tidak menghasilkan nomor ganda pada request paralel.
6.  Pengguna tanpa akses tidak dapat mengakses data cabang melalui
    URL/API.
7.  Migration, validation, policy, feature tests tersedia.

## Out of scope

RBAC lengkap dikerjakan pada PRD-02. Inventory dikerjakan pada PRD-04.
