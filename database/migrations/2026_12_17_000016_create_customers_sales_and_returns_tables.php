<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('customer_code', 50)->nullable();
            $table->string('name', 200);
            $table->string('phone', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'customer_code'], 'customers_company_code_unique');
            $table->index(['company_id', 'phone'], 'customers_company_phone_index');
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('invoice_number', 60);
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('sale_date')->useCurrent();
            $table->string('status', 30)->default('DRAFT');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->decimal('change_total', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('idempotency_key', 120)->nullable()->unique('sales_idempotency_unique');
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'invoice_number'], 'sales_company_invoice_unique');
            $table->index(['branch_id', 'status', 'sale_date'], 'sales_branch_status_date_index');
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->decimal('returned_quantity', 15, 4)->default(0);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2);
            $table->timestamps();

            $table->index(['sale_id', 'product_variant_id'], 'sale_items_sale_variant_index');
        });

        Schema::create('sale_item_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_item_id')->constrained('sale_items')->cascadeOnDelete();
            $table->foreignId('product_serial_id')->constrained('product_serials')->restrictOnDelete();
            // Unique active barrier: equals product_serial_id while sale item is active, set NULL only when returned via SaleReturn
            $table->unsignedBigInteger('active_serial_key')->nullable()->unique('sale_item_serials_active_unique');
            $table->timestamps();

            $table->unique(['sale_item_id', 'product_serial_id'], 'sale_item_serials_pair_unique');
            $table->index('product_serial_id', 'sale_item_serials_serial_index');
        });

        Schema::create('customer_receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->date('due_date')->nullable();
            $table->decimal('total', 15, 2);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->string('status', 20)->default('OPEN');
            $table->timestamps();

            $table->unique(['sale_id'], 'customer_receivables_sale_unique');
            $table->index(['branch_id', 'customer_id', 'status'], 'ar_branch_customer_status_index');
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->string('return_number', 60);
            $table->string('reason', 500);
            $table->string('status', 30)->default('DRAFT');
            $table->decimal('refund_total', 15, 2)->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejected_reason', 500)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'return_number'], 'sale_returns_company_number_unique');
            $table->index(['branch_id', 'status'], 'sale_returns_branch_status_index');
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained('sale_items')->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
            $table->string('condition', 30)->default('NEEDS_INSPECTION');
            $table->foreignId('restock_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('refund_amount', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sale_return_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_item_id')->constrained('sale_return_items')->cascadeOnDelete();
            $table->foreignId('product_serial_id')->constrained('product_serials')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['sale_return_item_id', 'product_serial_id'], 'srs_item_serial_unique');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement(
                "ALTER TABLE sales ADD CONSTRAINT sales_status_check CHECK (status IN ('DRAFT', 'PENDING_APPROVAL', 'POSTED', 'CANCELLED'))"
            );
            DB::statement(
                'ALTER TABLE sale_items ADD CONSTRAINT sale_items_qty_check CHECK (quantity > 0 AND returned_quantity >= 0 AND returned_quantity <= quantity AND unit_price >= 0)'
            );
            DB::statement(
                "ALTER TABLE sale_returns ADD CONSTRAINT sale_returns_status_check CHECK (status IN ('DRAFT', 'PENDING_APPROVAL', 'APPROVED', 'POSTED', 'REJECTED'))"
            );
            DB::statement(
                "ALTER TABLE customer_receivables ADD CONSTRAINT customer_receivables_status_check CHECK (status IN ('OPEN', 'PARTIALLY_PAID', 'PAID', 'VOID'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_serials');
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('customer_receivables');
        Schema::dropIfExists('sale_item_serials');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('customers');
    }
};
