<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('used_phone_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('purchase_number', 60);
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->date('purchase_date');
            $table->string('status', 30)->default('DRAFT');
            $table->decimal('offered_total', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->string('rejected_reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'purchase_number'], 'used_phone_company_number_unique');
            $table->index(['status', 'branch_id'], 'used_phone_status_branch_index');
        });

        Schema::create('used_phone_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('used_phone_purchase_id')->constrained('used_phone_purchases')->cascadeOnDelete();
            $table->string('imei1', 40);
            $table->string('imei2', 40)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->string('brand', 100);
            $table->string('model', 150);
            $table->string('storage', 50)->nullable();
            $table->string('color', 60)->nullable();
            $table->string('condition_grade', 30);
            $table->json('functional_test')->nullable();
            $table->text('cosmetic_notes')->nullable();
            $table->string('inspection_result', 30)->default('PASS');
            $table->foreignId('inspected_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('inspected_at')->useCurrent();
            $table->timestamps();

            $table->index(['imei1'], 'used_phone_insp_imei1_index');
        });

        Schema::create('used_phone_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('used_phone_purchase_id')->constrained('used_phone_purchases')->cascadeOnDelete();
            $table->foreignId('used_phone_inspection_id')->nullable()->constrained('used_phone_inspections')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('product_serial_id')->nullable()->constrained('product_serials')->restrictOnDelete();
            $table->decimal('offered_price', 15, 2)->default(0);
            $table->decimal('agreed_price', 15, 2);
            $table->foreignId('target_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->timestamp('qc_released_at')->nullable();
            $table->foreignId('qc_released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE used_phone_purchases ADD CONSTRAINT chk_used_phone_totals_non_neg CHECK (offered_total >= 0 AND subtotal >= 0 AND total >= 0)');
            DB::statement('ALTER TABLE used_phone_items ADD CONSTRAINT chk_used_phone_item_prices_non_neg CHECK (offered_price >= 0 AND agreed_price >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('used_phone_items');
        Schema::dropIfExists('used_phone_inspections');
        Schema::dropIfExists('used_phone_purchases');
    }
};
