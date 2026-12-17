<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shared polymorphic private attachments (intake photos, QC photos, used-phone photos)
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('attachable_type', 120);
            $table->unsignedBigInteger('attachable_id');
            $table->string('category', 40)->default('GENERAL');
            $table->string('disk', 30)->default('local');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id'], 'attachments_attachable_index');
        });

        Schema::create('service_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('ticket_number', 60);
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('device_brand', 100)->nullable();
            $table->string('device_model', 150);
            $table->string('imei', 60)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->text('complaint');
            $table->text('physical_condition');
            $table->text('accessories_notes')->nullable();
            $table->foreignId('assigned_technician_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('RECEIVED');
            $table->decimal('labor_fee', 15, 2)->default(0);
            $table->decimal('parts_fee', 15, 2)->default(0);
            $table->decimal('total_fee', 15, 2)->default(0);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->timestamp('qc_passed_at')->nullable();
            $table->foreignId('qc_passed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('qc_notes')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('promised_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('financial_transaction_id')->nullable()->constrained('financial_transactions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'ticket_number'], 'service_tickets_company_number_unique');
            $table->index(['status', 'branch_id'], 'service_tickets_status_branch_index');
            $table->index(['assigned_technician_id', 'status'], 'service_tickets_tech_status_index');
        });

        Schema::create('service_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_ticket_id')->constrained('service_tickets')->cascadeOnDelete();
            $table->text('diagnosis');
            $table->decimal('estimated_labor', 15, 2)->default(0);
            $table->decimal('estimated_parts', 15, 2)->default(0);
            $table->decimal('total_estimate', 15, 2)->default(0);
            $table->timestamp('customer_approved_at')->nullable();
            $table->string('approved_notes', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('diagnosed_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('service_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_ticket_id')->constrained('service_tickets')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->string('issue_status', 20)->default('PLANNED');
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('return_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->timestamps();

            $table->index(['issue_status', 'service_ticket_id'], 'service_parts_status_ticket_index');
        });

        Schema::create('service_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_ticket_id')->constrained('service_tickets')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['service_ticket_id', 'created_at'], 'service_histories_ticket_created_index');
        });

        Schema::create('service_warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_ticket_id')->constrained('service_tickets')->cascadeOnDelete();
            $table->unsignedSmallInteger('warranty_days')->default(30);
            $table->date('warranty_start');
            $table->date('warranty_end');
            $table->text('terms');
            $table->string('status', 20)->default('ACTIVE');
            $table->timestamps();

            $table->unique(['service_ticket_id'], 'service_warranties_ticket_unique');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement('ALTER TABLE service_tickets ADD CONSTRAINT chk_service_fees_non_neg CHECK (labor_fee >= 0 AND parts_fee >= 0 AND total_fee >= 0 AND paid_total >= 0)');
            DB::statement('ALTER TABLE service_diagnoses ADD CONSTRAINT chk_service_diag_non_neg CHECK (estimated_labor >= 0 AND estimated_parts >= 0 AND total_estimate >= 0)');
            DB::statement('ALTER TABLE service_parts ADD CONSTRAINT chk_service_parts_qty_pos CHECK (quantity > 0 AND unit_cost >= 0 AND unit_price >= 0 AND line_total >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_warranties');
        Schema::dropIfExists('service_status_histories');
        Schema::dropIfExists('service_parts');
        Schema::dropIfExists('service_diagnoses');
        Schema::dropIfExists('service_tickets');
        Schema::dropIfExists('attachments');
    }
};
