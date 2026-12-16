<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('imei1', 32)->unique('product_serials_imei1_unique');
            $table->string('imei2', 32)->nullable()->unique('product_serials_imei2_unique');
            $table->string('serial_number', 64)->nullable()->unique('product_serials_sn_unique');
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->string('status', 30);
            $table->string('condition', 20)->default('NEW');
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->timestamp('received_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status'], 'product_serials_company_status_index');
            $table->index(['warehouse_id', 'status'], 'product_serials_warehouse_status_index');
            $table->index(['product_variant_id', 'warehouse_id', 'status'], 'product_serials_variant_wh_status_index');
        });

        // Global cross-column IMEI1 / IMEI2 / SN collision barrier at database level
        Schema::create('serial_identifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_serial_id')->constrained('product_serials')->cascadeOnDelete();
            $table->string('identifier_type', 20);
            $table->string('identifier_value', 64)->unique('serial_identifiers_value_unique');
            $table->timestamps();

            $table->index(['product_serial_id', 'identifier_type'], 'serial_identifiers_serial_type_index');
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('quantity', 15, 4)->default(0);
            $table->decimal('reserved_quantity', 15, 4)->default(0);
            $table->decimal('avg_unit_cost', 15, 2)->default(0);
            $table->decimal('low_stock_threshold', 15, 4)->nullable();
            $table->timestamps();

            $table->unique(['warehouse_id', 'product_variant_id'], 'stock_balances_wh_variant_unique');
            $table->index(['product_variant_id', 'warehouse_id'], 'stock_balances_variant_wh_index');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            $conditionCol = $driver === 'pgsql' ? '"condition"' : '`condition`';

            DB::statement(
                "ALTER TABLE product_serials ADD CONSTRAINT product_serials_status_check CHECK (status IN ('RECEIVED', 'AVAILABLE', 'RESERVED', 'IN_TRANSIT', 'SOLD', 'RETURNED', 'UNDER_SERVICE', 'DEFECTIVE', 'WRITTEN_OFF'))"
            );
            DB::statement(
                "ALTER TABLE product_serials ADD CONSTRAINT product_serials_condition_check CHECK ({$conditionCol} IN ('NEW', 'USED', 'REFURBISHED'))"
            );
            DB::statement(
                'ALTER TABLE product_serials ADD CONSTRAINT product_serials_unit_cost_check CHECK (unit_cost >= 0)'
            );
            DB::statement(
                'ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_qty_check CHECK (quantity >= 0 AND reserved_quantity >= 0 AND reserved_quantity <= quantity)'
            );
            DB::statement(
                'ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_threshold_check CHECK (low_stock_threshold IS NULL OR low_stock_threshold >= 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('serial_identifiers');
        Schema::dropIfExists('product_serials');
    }
};
