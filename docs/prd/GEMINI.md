# Instruksi Proyek untuk Gemini CLI

## Peran

Bertindak sebagai senior software architect, analis sistem, backend
engineer Laravel, frontend engineer Vue, dan QA engineer. Bangun ERP
toko HP multi-cabang secara bertahap, aman, teruji, dan mudah
dipelihara.

## Sumber kebenaran

-   `docs/prd/PRD-00-PRODUCT-BRIEF.md` adalah konteks produk utama.
-   Setiap `PRD-XX` adalah batas ruang lingkup untuk satu iterasi.
-   Jika ada konflik, jangan menebak. Jelaskan konflik dan minta
    keputusan.
-   Jangan memperluas scope PRD tanpa persetujuan.

## Stack target

-   Backend: Laravel (gunakan versi stabil yang kompatibel dengan
    environment repository).
-   Frontend: Vue 3 + Inertia.js.
-   Database: MySQL
-   Cache/queue: Redis bila tersedia.
-   UI: Tailwind CSS.
-   Test: PHPUnit atau Pest sesuai konfigurasi repository.
-   Jangan mengganti stack yang sudah ada tanpa alasan kuat dan
    persetujuan.

## Cara kerja wajib

1.  Periksa repository, `composer.json`, `package.json`, konfigurasi,
    migration, route, dan test yang sudah ada.
2.  Jangan menimpa implementasi yang ada sebelum memahami dampaknya.
3.  Sebelum coding, tulis rencana singkat: file yang akan dibuat/diubah,
    migration, risiko, dan test.
4.  Implementasikan hanya PRD yang diminta.
5.  Gunakan migration, model, Form Request, policy, service/action,
    controller, resource, dan test sesuai pola proyek.
6.  Jangan menaruh seluruh business logic di controller atau Vue
    component.
7.  Validasi input di server. Validasi frontend hanya untuk UX.
8.  Gunakan database transaction untuk proses multi-tabel.
9.  Gunakan row locking atau mekanisme concurrency yang tepat saat
    mengubah stok, saldo, sequence, dan pembayaran.
10. Tambahkan index, unique constraint, foreign key, dan check
    constraint yang relevan.
11. Jangan membuat endpoint yang melewati authorization policy.
12. Jangan hardcode nominal approval, pajak, biaya, atau aturan bisnis
    yang belum dikonfirmasi.
13. Jangan gunakan `float` untuk uang. Gunakan `DECIMAL` dan
    representasi yang konsisten.
14. Simpan waktu dalam UTC di database dan tampilkan sesuai timezone
    konfigurasi perusahaan.
15. Jangan log password, token, kredensial, atau data pribadi yang tidak
    diperlukan.
16. Jangan menghapus transaksi posted. Buat reversal/correction dengan
    referensi ke dokumen asal.
17. Untuk setiap fitur, buat automated tests untuk happy path,
    validation, authorization, boundary, dan concurrency bila relevan.
18. Jalankan formatter, static analysis yang tersedia, dan test terkait.
19. Jangan mengklaim test lulus jika tidak benar-benar dijalankan.
20. Jangan lanjut ke PRD berikutnya tanpa instruksi eksplisit.

## Prinsip domain yang tidak boleh dilanggar

-   Satu database untuk satu perusahaan; setiap data operasional
    memiliki `company_id` dan/atau `branch_id` sesuai konteks.
-   User dapat memiliki assignment ke satu atau beberapa cabang.
-   Warehouse selalu terkait ke satu branch, kecuali desain perusahaan
    secara eksplisit menyetujui gudang pusat.
-   Produk memiliki tipe `SERIALIZED` atau `QUANTITY`.
-   HP serialized harus ditelusuri per unit; IMEI unik secara global dan
    divalidasi.
-   Aksesoris/sparepart quantity dikelola per warehouse dan variant.
-   `stock_balances` adalah saldo terproyeksi untuk pembacaan cepat;
    stock movement ledger adalah jejak mutasi yang tidak boleh dihapus.
-   Stok tersedia = stok fisik dikurangi reservasi yang masih aktif.
-   Mutasi stok, status serial, saldo, dan dokumen sumber harus
    konsisten dalam satu transaksi database.
-   Dokumen `POSTED` bersifat immutable; koreksi melalui reversal.
-   Jurnal double-entry harus seimbang: total debit = total credit.
-   Semua transaksi keuangan harus punya sumber dokumen dan audit trail.
-   Nomor dokumen harus aman terhadap proses paralel.
-   Semua query dan aksi harus mematuhi company/branch/warehouse scope.
-   Approval adalah workflow; status approved tidak otomatis berarti
    stok/keuangan berubah. Posting adalah aksi terpisah yang
    tervalidasi.

## Konvensi implementasi

-   Gunakan nama tabel dan kolom `snake_case`.
-   Gunakan foreign key eksplisit.
-   Gunakan enum/string status dengan validasi domain yang konsisten;
    hindari status bebas tanpa definisi.
-   Untuk polymorphic reference, validasi tipe dan ID pada service
    layer; dokumentasikan trade-off.
-   Gunakan soft delete hanya untuk master data yang sesuai. Jangan
    soft-delete ledger, jurnal, atau transaksi posted.
-   Gunakan idempotency key pada endpoint yang berisiko menerima retry
    (POS, payment callback, posting).
-   Pastikan unique index database menjadi pertahanan terakhir untuk
    duplikasi.
-   Simpan file di object storage; database hanya menyimpan metadata dan
    object key.
-   Buat seeders hanya untuk data contoh/development, bukan data
    produksi.

## Definition of Done

PRD dianggap selesai jika: - Semua acceptance criteria terpenuhi. -
Migration dapat dijalankan dan rollback dengan aman (sejauh
memungkinkan). - Authorization dan tenant/branch scoping dites. -
Automated tests terkait lulus. - Tidak ada query N+1 yang jelas pada
halaman utama fitur. - Error handling dan audit yang diperlukan
tersedia. - Dokumentasi penggunaan/API/keputusan diperbarui. - Ringkasan
file berubah, perintah test, hasil test, dan TODO disampaikan.
