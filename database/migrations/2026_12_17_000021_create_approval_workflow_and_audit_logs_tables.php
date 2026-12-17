<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 60);
            $table->string('name', 150);
            $table->string('document_type', 80);
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->decimal('threshold_amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('configuration');
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'approval_policies_company_code_unique');
            $table->index(['document_type', 'company_id', 'is_active'], 'approval_policies_lookup_index');
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('approval_policy_id')->nullable()->constrained('approval_policies')->restrictOnDelete();
            $table->string('document_type', 80);
            $table->unsignedBigInteger('document_id');
            $table->string('document_number', 80)->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('PENDING');
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['document_type', 'document_id'], 'approval_requests_doc_index');
            $table->index(['status', 'company_id'], 'approval_requests_status_company_index');
        });

        Schema::create('approval_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained('approval_requests')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->foreignId('approver_role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->foreignId('approver_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('PENDING');
            $table->foreignId('acted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('acted_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['approval_request_id', 'sequence'], 'approval_steps_req_seq_unique');
        });

        Schema::create('approval_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained('approval_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->string('notes', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['approval_request_id', 'created_at'], 'approval_histories_req_created_index');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('module', 60)->default('system');
            $table->string('action', 100);
            $table->string('subject_type', 120);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'created_at'], 'audit_logs_company_created_index');
            $table->index(['module', 'action'], 'audit_logs_module_action_index');
            $table->index(['subject_type', 'subject_id'], 'audit_logs_subject_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('approval_histories');
        Schema::dropIfExists('approval_steps');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_policies');
    }
};
