<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->string('receipt_number', 60);
            $table->timestamp('received_at')->useCurrent();
            $table->string('status', 20)->default('DRAFT');
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->decimal('total_cost', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'receipt_number'], 'goods_receipts_company_number_unique');
            $table->index(['branch_id', 'status', 'received_at'], 'gr_branch_status_received_index');
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('qty_expected', 15, 4);
            $table->decimal('qty_received', 15, 4);
            $table->decimal('returned_qty', 15, 4)->default(0);
            $table->decimal('unit_cost', 15, 2);
            $table->timestamps();

            $table->index(['goods_receipt_id', 'purchase_order_item_id'], 'gri_gr_poi_index');
        });

        Schema::create('goods_receipt_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->cascadeOnDelete();
            $table->foreignId('product_serial_id')->constrained('product_serials')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['goods_receipt_item_id', 'product_serial_id'], 'grs_item_serial_unique');
            $table->index('product_serial_id', 'grs_serial_index');
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->restrictOnDelete();
            $table->string('return_number', 60);
            $table->string('reason', 500);
            $table->string('status', 20)->default('DRAFT');
            $table->decimal('total', 15, 2)->default(0);
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'return_number'], 'purchase_returns_company_number_unique');
            $table->index(['branch_id', 'status'], 'pr_branch_status_index');
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained('purchase_returns')->cascadeOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_cost', 15, 2);
            $table->decimal('line_total', 15, 2);
            $table->timestamps();
        });

        Schema::create('purchase_return_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_item_id')->constrained('purchase_return_items')->cascadeOnDelete();
            $table->foreignId('product_serial_id')->constrained('product_serials')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['purchase_return_item_id', 'product_serial_id'], 'prs_item_serial_unique');
            $table->index('product_serial_id', 'prs_serial_index');
        });

        // Aligned with PRD-10 supplier_invoices schema so Finance reuses this table directly
        Schema::create('supplier_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->nullable()->constrained('goods_receipts')->restrictOnDelete();
            $table->string('invoice_number', 60);
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('credit_note_total', 15, 2)->default(0);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->string('status', 20)->default('OPEN');
            $table->timestamps();

            $table->unique(['company_id', 'invoice_number'], 'supplier_invoices_company_number_unique');
            $table->index(['branch_id', 'supplier_id', 'status'], 'si_branch_supplier_status_index');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement(
                "ALTER TABLE goods_receipts ADD CONSTRAINT gr_status_check CHECK (status IN ('DRAFT', 'POSTED'))"
            );
            DB::statement(
                'ALTER TABLE goods_receipt_items ADD CONSTRAINT gri_qty_check CHECK (qty_received > 0 AND returned_qty >= 0 AND returned_qty <= qty_received AND unit_cost >= 0)'
            );
            DB::statement(
                "ALTER TABLE purchase_returns ADD CONSTRAINT pr_status_check CHECK (status IN ('DRAFT', 'POSTED'))"
            );
            DB::statement(
                'ALTER TABLE purchase_return_items ADD CONSTRAINT pri_qty_check CHECK (quantity > 0 AND unit_cost >= 0)'
            );
            DB::statement(
                "ALTER TABLE supplier_invoices ADD CONSTRAINT si_status_check CHECK (status IN ('OPEN', 'PARTIALLY_PAID', 'PAID', 'VOID'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_invoices');
        Schema::dropIfExists('purchase_return_serials');
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
        Schema::dropIfExists('goods_receipt_serials');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
    }
};
