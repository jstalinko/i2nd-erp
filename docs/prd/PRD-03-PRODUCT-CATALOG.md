# PRD-03 --- Product Catalog, Variant & Barcode

## Tujuan

Mengelola katalog barang yang dipakai untuk penjualan, pembelian,
inventory, dan service.

## Tabel

### categories

`id, parent_id nullable FK categories, name, code, is_active`

### brands

`id, name, code unique, is_active`

### units

`id, name, abbreviation, precision`

### products

`id, company_id FK, category_id FK, brand_id nullable FK, sku, name, product_type, description nullable, is_active`
Unique `(company_id, sku)`. `product_type`: `SERIALIZED` atau
`QUANTITY`.

### product_variants

`id, product_id FK, sku, variant_name, color nullable, capacity nullable, condition, unit_id FK, is_active`
Unique `(product_id, sku)`. Condition: `NEW, USED, REFURBISHED` sesuai
kebijakan.

### product_barcodes

`id, product_variant_id FK, barcode, barcode_type, is_primary` Barcode
harus unik sesuai kebijakan perusahaan.

## Requirement

-   Kategori bertingkat.
-   Brand.
-   Produk dan varian.
-   SKU dan barcode.
-   Satu produk dapat memiliki banyak varian.
-   Serialized product harus memiliki aturan serial/IMEI.
-   Quantity product dikelola dengan unit dan presisi yang sesuai.
-   Harga jual default dan kebijakan harga dapat ditambahkan melalui
    tabel pricing terpisah bila diperlukan; harga transaksi wajib
    snapshot di detail transaksi.
-   Produk yang sudah memiliki transaksi tidak boleh dihapus; hanya
    dinonaktifkan.

## UI

-   Product list dengan filter kategori/brand/type/status.
-   Product create/edit.
-   Variant management.
-   Barcode management.
-   Import produk dengan validasi dan preview; tidak langsung commit
    file tanpa konfirmasi.

## Acceptance criteria

1.  SKU unik dalam company.
2.  Barcode tidak boleh duplikat.
3.  Produk memiliki minimal satu varian sebelum dipakai transaksi.
4.  Tipe serialized/quantity konsisten dengan proses inventory.
5.  Produk nonaktif tidak dapat dipilih pada transaksi baru.
6.  Import menampilkan baris gagal dan alasan.
7.  Feature tests untuk validation, uniqueness, dan authorization.
