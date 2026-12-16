<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name');
            $table->string('type', 30);
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'code'], 'warehouses_branch_code_unique');
            $table->index(['branch_id', 'is_active'], 'warehouses_branch_active_index');
            $table->index(['branch_id', 'type'], 'warehouses_branch_type_index');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement(
                "ALTER TABLE warehouses ADD CONSTRAINT warehouses_type_check CHECK (type IN ('STORE', 'MAIN', 'SERVICE', 'TRANSIT', 'RETURN'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
