<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('phone');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('google_maps_url', 500)->nullable()->after('longitude');
        });

        if (Schema::hasTable('branch_public_profiles')) {
            $profiles = DB::table('branch_public_profiles')
                ->select(['branch_id', 'latitude', 'longitude', 'google_maps_url'])
                ->where(function ($query): void {
                    $query->whereNotNull('latitude')
                        ->orWhereNotNull('longitude')
                        ->orWhereNotNull('google_maps_url');
                })
                ->get();

            foreach ($profiles as $profile) {
                DB::table('branches')
                    ->where('id', $profile->branch_id)
                    ->update([
                        'latitude' => $profile->latitude,
                        'longitude' => $profile->longitude,
                        'google_maps_url' => $profile->google_maps_url,
                    ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'google_maps_url']);
        });
    }
};
