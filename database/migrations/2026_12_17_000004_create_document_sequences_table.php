<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->unsignedBigInteger('branch_scope_key')->default(0);
            $table->string('document_type', 50);
            $table->string('prefix', 30);
            $table->string('period_key', 20);
            $table->unsignedBigInteger('current_number')->default(0);
            $table->unsignedTinyInteger('padding')->default(5);
            $table->timestamps();

            $table->unique(
                ['company_id', 'branch_scope_key', 'document_type', 'period_key'],
                'document_sequences_scope_unique'
            );
            $table->index(
                ['company_id', 'branch_id', 'document_type'],
                'document_sequences_lookup_index'
            );
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement(
                'ALTER TABLE document_sequences ADD CONSTRAINT document_sequences_padding_check CHECK (padding >= 1 AND padding <= 12)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
