# PRD-02 --- Identity, Roles, Permissions & Branch Scope

## Tujuan

Menyediakan autentikasi dan authorization berbasis role, permission,
serta assignment cabang/gudang.

## Role awal

`OWNER, SUPER_ADMIN, FINANCE, PURCHASING, AUDITOR, BRANCH_MANAGER, CASHIER, SALES, TECHNICIAN, WAREHOUSE_STAFF`.
Role harus dapat dikonfigurasi; daftar ini adalah seed awal, bukan batas
permanen.

## Tabel

### users

`id, name, email unique, phone nullable, password, is_active, last_login_at nullable, timestamps`

### roles

`id, company_id, name, code, description nullable` Unique
`(company_id, code)`.

### permissions

`id, name, code, module` Unique `code`.

### role_permissions

`role_id FK, permission_id FK`; unique pair.

### user_branch_access

`id, user_id FK, branch_id FK, role_id FK, warehouse_id nullable FK, is_default, is_active, timestamps`.
Validasi bahwa warehouse yang dipilih benar-benar milik branch terkait.

## Requirement

-   Login/logout, reset password yang aman, session management.
-   Role dan permission.
-   User dapat ditugaskan ke satu atau beberapa branch.
-   Scope warehouse opsional.
-   Owner/super admin dapat memiliki global scope sesuai konfigurasi.
-   Branch manager hanya dapat mengakses branch yang ditugaskan.
-   Cashier, technician, warehouse staff hanya dapat menjalankan
    permission relevan.
-   Semua endpoint, export, search, detail, dan background job wajib
    menerapkan scope.
-   Jangan mengandalkan filter frontend.

## Permission examples

`dashboard.view, sales.view, sales.create, sales.post, sales.return, purchases.view, purchases.create, purchases.approve, inventory.view, inventory.adjust, transfer.create, transfer.approve, service.manage, finance.view, finance.post, reports.export, users.manage, audit.view`.

## Acceptance criteria

1.  User dapat login dan logout.
2.  Admin dapat mengatur role dan permission.
3.  User hanya melihat data branch yang diizinkan.
4.  Mengganti ID di URL tidak dapat membuka data branch lain.
5.  Export dan API juga mematuhi scope.
6.  User nonaktif tidak dapat login.
7.  Automated tests mencakup akses allowed/denied untuk setiap role
    penting.

## Security

Hash password menggunakan mekanisme framework. Terapkan rate limiting
login, CSRF/session protections, secure cookies di production, dan
jangan mencatat password/token ke log.
