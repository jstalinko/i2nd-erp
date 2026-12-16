<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('movement_number', 60);
            $table->string('movement_type', 30);
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reversed_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->string('status', 20)->default('DRAFT');
            $table->text('notes')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'movement_number'], 'stock_movements_company_number_unique');
            $table->unique(['company_id', 'reversed_movement_id'], 'stock_movements_company_reversed_unique');
            $table->index(['branch_id', 'status', 'posted_at'], 'stock_movements_branch_status_posted_index');
            $table->index(['reference_type', 'reference_id'], 'stock_movements_reference_index');
        });

        Schema::create('stock_movement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_movement_id')->constrained('stock_movements')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('from_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->timestamps();

            $table->index(['product_variant_id', 'from_warehouse_id'], 'smi_variant_from_wh_index');
            $table->index(['product_variant_id', 'to_warehouse_id'], 'smi_variant_to_wh_index');
        });

        Schema::create('stock_movement_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_movement_item_id')->constrained('stock_movement_items')->cascadeOnDelete();
            $table->foreignId('product_serial_id')->constrained('product_serials')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['stock_movement_item_id', 'product_serial_id'], 'sms_item_serial_unique');
            $table->index('product_serial_id', 'sms_serial_index');
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('product_serial_id')->nullable()->constrained('product_serials')->restrictOnDelete();
            $table->string('reference_type', 80);
            $table->unsignedBigInteger('reference_id');
            $table->decimal('quantity', 15, 4);
            $table->string('status', 20)->default('ACTIVE');
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['warehouse_id', 'product_variant_id', 'status'], 'stock_res_wh_variant_status_index');
            $table->index(['reference_type', 'reference_id'], 'stock_res_reference_index');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement(
                "ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (movement_type IN ('RECEIPT', 'SALE', 'SALE_RETURN', 'TRANSFER_OUT', 'TRANSFER_IN', 'SERVICE_ISSUE', 'SERVICE_RETURN', 'USED_PURCHASE', 'ADJUSTMENT', 'REVERSAL'))"
            );
            DB::statement(
                "ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_status_check CHECK (status IN ('DRAFT', 'POSTED'))"
            );
            DB::statement(
                'ALTER TABLE stock_movement_items ADD CONSTRAINT stock_movement_items_qty_check CHECK (quantity > 0)'
            );
            DB::statement(
                "ALTER TABLE stock_reservations ADD CONSTRAINT stock_reservations_status_check CHECK (status IN ('ACTIVE', 'RELEASED', 'FULFILLED', 'EXPIRED'))"
            );
            DB::statement(
                'ALTER TABLE stock_reservations ADD CONSTRAINT stock_reservations_qty_check CHECK (quantity > 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('stock_movement_serials');
        Schema::dropIfExists('stock_movement_items');
        Schema::dropIfExists('stock_movements');
    }
};
