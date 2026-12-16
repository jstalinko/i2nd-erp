<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->restrictOnDelete();
            $table->string('sku', 80);
            $table->string('name', 255);
            $table->string('product_type', 20);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'sku'], 'products_company_sku_unique');
            $table->index(['company_id', 'product_type'], 'products_company_type_index');
            $table->index(['is_active', 'company_id'], 'products_active_company_index');
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('sku', 80);
            $table->string('variant_name', 255);
            $table->string('color', 80)->nullable();
            $table->string('capacity', 80)->nullable();
            $table->string('condition', 20)->default('NEW');
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('default_selling_price', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'sku'], 'product_variants_product_sku_unique');
            $table->index(['is_active', 'product_id'], 'product_variants_active_product_index');
        });

        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('barcode', 120);
            $table->string('barcode_type', 30)->default('CODE128');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'barcode'], 'product_barcodes_company_barcode_unique');
            $table->index(['product_variant_id', 'is_primary'], 'product_barcodes_variant_primary_index');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            $conditionCol = $driver === 'pgsql' ? '"condition"' : '`condition`';

            DB::statement(
                "ALTER TABLE products ADD CONSTRAINT products_type_check CHECK (product_type IN ('SERIALIZED', 'QUANTITY'))"
            );
            DB::statement(
                "ALTER TABLE product_variants ADD CONSTRAINT product_variants_condition_check CHECK ({$conditionCol} IN ('NEW', 'USED', 'REFURBISHED'))"
            );
            DB::statement(
                'ALTER TABLE product_variants ADD CONSTRAINT product_variants_price_check CHECK (default_selling_price IS NULL OR default_selling_price >= 0)'
            );
            DB::statement(
                "ALTER TABLE product_barcodes ADD CONSTRAINT product_barcodes_type_check CHECK (barcode_type IN ('EAN13', 'EAN8', 'UPC', 'CODE128', 'QR', 'INTERNAL'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
    }
};
