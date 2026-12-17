<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('work_start_time', 5)->default('09:00')->after('google_maps_url');
            $table->string('work_end_time', 5)->default('17:00')->after('work_start_time');
            $table->unsignedSmallInteger('attendance_radius_meters')->default(100)->after('work_end_time');
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('attendance_date');

            $table->string('scheduled_start_time', 5)->nullable();
            $table->string('scheduled_end_time', 5)->nullable();

            $table->timestamp('clock_in_at')->nullable();
            $table->decimal('clock_in_latitude', 10, 7)->nullable();
            $table->decimal('clock_in_longitude', 10, 7)->nullable();
            $table->decimal('clock_in_distance_meters', 8, 2)->nullable();
            $table->string('clock_in_photo_disk', 30)->nullable();
            $table->string('clock_in_photo_path', 500)->nullable();
            $table->string('clock_in_status', 20)->nullable();
            $table->unsignedInteger('late_minutes')->default(0);
            $table->text('clock_in_notes')->nullable();

            $table->timestamp('clock_out_at')->nullable();
            $table->decimal('clock_out_latitude', 10, 7)->nullable();
            $table->decimal('clock_out_longitude', 10, 7)->nullable();
            $table->decimal('clock_out_distance_meters', 8, 2)->nullable();
            $table->string('clock_out_photo_disk', 30)->nullable();
            $table->string('clock_out_photo_path', 500)->nullable();
            $table->string('clock_out_status', 20)->nullable();
            $table->unsignedInteger('early_leave_minutes')->default(0);
            $table->unsignedInteger('work_duration_minutes')->nullable();
            $table->text('clock_out_notes')->nullable();

            $table->timestamps();

            $table->unique(['user_id', 'attendance_date'], 'attendances_user_date_unique');
            $table->index(['company_id', 'branch_id', 'attendance_date'], 'attendances_company_branch_date_index');
            $table->index(['company_id', 'attendance_date'], 'attendances_company_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['work_start_time', 'work_end_time', 'attendance_radius_meters']);
        });
    }
};
