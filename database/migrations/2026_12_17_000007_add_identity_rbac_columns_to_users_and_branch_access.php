<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('is_admin');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
            $table->foreignId('global_role_id')
                ->nullable()
                ->after('company_id')
                ->constrained('roles')
                ->nullOnDelete();

            $table->index(['is_active', 'company_id'], 'users_active_company_index');
        });

        Schema::table('user_branch_access', function (Blueprint $table) {
            $table->foreignId('role_id')
                ->nullable()
                ->after('branch_id')
                ->constrained('roles')
                ->restrictOnDelete();

            $table->index(['role_id', 'user_id'], 'user_branch_access_role_user_index');
        });
    }

    public function down(): void
    {
        Schema::table('user_branch_access', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropIndex('user_branch_access_role_user_index');
            $table->dropColumn('role_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_active_company_index');
            $table->dropConstrainedForeignId('global_role_id');
            $table->dropColumn(['phone', 'is_active', 'last_login_at']);
        });
    }
};
