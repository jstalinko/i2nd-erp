<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('transfer_number', 60);
            $table->foreignId('source_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('transit_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('destination_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('shipped_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('DRAFT');
            $table->text('notes')->nullable();
            $table->string('rejected_reason', 500)->nullable();
            $table->timestamp('requested_at')->useCurrent();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('ship_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'transfer_number'], 'stock_transfers_company_number_unique');
            $table->index(['status', 'company_id'], 'stock_transfers_status_company_index');
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('quantity', 14, 4);
            $table->decimal('received_quantity', 14, 4)->default(0);
            $table->decimal('discrepancy_quantity', 14, 4)->default(0);
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->timestamps();

            $table->unique(['stock_transfer_id', 'product_variant_id'], 'stock_transfer_items_unique_variant');
        });

        Schema::create('stock_transfer_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_item_id')->constrained('stock_transfer_items')->cascadeOnDelete();
            $table->foreignId('product_serial_id')->constrained('product_serials')->restrictOnDelete();
            $table->string('status', 30)->default('PENDING');
            $table->timestamp('received_at')->nullable();
            $table->string('discrepancy_notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['stock_transfer_item_id', 'product_serial_id'], 'stock_transfer_serials_unique');
        });

        Schema::create('stock_transfer_discrepancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('stock_transfer_item_id')->constrained('stock_transfer_items')->cascadeOnDelete();
            $table->foreignId('product_serial_id')->nullable()->constrained('product_serials')->restrictOnDelete();
            $table->string('discrepancy_type', 30);
            $table->decimal('quantity', 14, 4);
            $table->string('notes', 500);
            $table->string('status', 30)->default('PENDING_APPROVAL');
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejected_reason', 500)->nullable();
            $table->foreignId('adjustment_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'stock_transfer_id'], 'stock_transfer_disc_status_index');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE stock_transfers ADD CONSTRAINT chk_transfer_diff_warehouses CHECK (source_warehouse_id <> destination_warehouse_id)');
            DB::statement('ALTER TABLE stock_transfer_items ADD CONSTRAINT chk_transfer_item_qty_pos CHECK (quantity > 0 AND received_quantity >= 0 AND discrepancy_quantity >= 0)');
            DB::statement('ALTER TABLE stock_transfer_discrepancies ADD CONSTRAINT chk_transfer_disc_qty_pos CHECK (quantity > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_discrepancies');
        Schema::dropIfExists('stock_transfer_serials');
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
    }
};
