<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shared Finance & Accounting core tables (aligned with PRD-10 — no duplicate payment tables)
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('account_type', 20);
            $table->string('normal_balance', 10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'accounts_company_code_unique');
            $table->index(['company_id', 'account_type'], 'accounts_company_type_index');
        });

        Schema::create('financial_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('account_kind', 30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'branch_id', 'account_kind'], 'fin_accounts_scope_index');
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 100);
            $table->string('method_type', 30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'payment_methods_company_code_unique');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('payment_number', 60);
            $table->string('direction', 10);
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->foreignId('financial_account_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamp('paid_at')->useCurrent();
            $table->string('status', 20)->default('POSTED');
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('idempotency_key', 120)->nullable()->unique('payments_idempotency_unique');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'payment_number'], 'payments_company_number_unique');
            $table->index(['branch_id', 'paid_at'], 'payments_branch_paid_at_index');
            $table->index(['reference_type', 'reference_id'], 'payments_reference_index');
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->string('allocatable_type', 120);
            $table->unsignedBigInteger('allocatable_id');
            $table->decimal('amount', 15, 2);
            $table->timestamps();

            $table->index(['allocatable_type', 'allocatable_id'], 'pay_alloc_target_index');
        });

        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('transaction_number', 60);
            $table->date('transaction_date');
            $table->string('description', 500);
            $table->string('source_type', 120)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reversed_transaction_id')->nullable()->constrained('financial_transactions')->restrictOnDelete();
            $table->string('status', 20)->default('POSTED');
            $table->timestamp('posted_at')->useCurrent();
            $table->foreignId('posted_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'transaction_number'], 'fin_tx_company_number_unique');
            $table->index(['source_type', 'source_id'], 'fin_tx_source_index');
            $table->index(['branch_id', 'transaction_date'], 'fin_tx_branch_date_index');
        });

        Schema::create('financial_transaction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_transaction_id')->constrained('financial_transactions')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->index(['account_id', 'financial_transaction_id'], 'fin_tx_lines_account_tx_index');
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement(
                "ALTER TABLE accounts ADD CONSTRAINT accounts_type_check CHECK (account_type IN ('ASSET', 'LIABILITY', 'EQUITY', 'REVENUE', 'EXPENSE'))"
            );
            DB::statement(
                "ALTER TABLE accounts ADD CONSTRAINT accounts_normal_check CHECK (normal_balance IN ('DEBIT', 'CREDIT'))"
            );
            DB::statement(
                "ALTER TABLE payments ADD CONSTRAINT payments_dir_check CHECK (direction IN ('IN', 'OUT') AND amount > 0)"
            );
            DB::statement(
                'ALTER TABLE payment_allocations ADD CONSTRAINT pay_alloc_amount_check CHECK (amount > 0)'
            );
            DB::statement(
                'ALTER TABLE financial_transaction_lines ADD CONSTRAINT fin_tx_lines_dc_check CHECK (debit >= 0 AND credit >= 0 AND ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)))'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transaction_lines');
        Schema::dropIfExists('financial_transactions');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('financial_accounts');
        Schema::dropIfExists('accounts');
    }
};
