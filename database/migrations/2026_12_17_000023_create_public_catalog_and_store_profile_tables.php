<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_public_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $table->string('website_title', 150)->nullable();
            $table->string('tagline', 255)->nullable();
            $table->text('short_description')->nullable();
            $table->string('logo_disk', 30)->default('public');
            $table->string('logo_path', 500)->nullable();
            $table->string('central_phone', 30)->nullable();
            $table->string('central_whatsapp', 30)->nullable();
            $table->string('central_email', 150)->nullable();
            $table->text('central_address')->nullable();
            $table->json('social_links')->nullable();
            $table->boolean('show_public_price')->default(true);
            $table->boolean('show_sparepart_category')->default(false);
            $table->json('sellable_warehouse_types')->nullable();
            $table->unsignedInteger('low_stock_threshold')->default(3);
            $table->timestamps();
        });

        Schema::create('branch_public_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->unique()->constrained('branches')->cascadeOnDelete();
            $table->string('slug', 160);
            $table->string('whatsapp', 30)->nullable();
            $table->string('public_phone', 30)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('google_maps_url', 500)->nullable();
            $table->json('opening_hours')->nullable();
            $table->boolean('is_public')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'slug'], 'branch_public_profiles_company_slug_unique');
            $table->index(['company_id', 'is_public'], 'branch_public_profiles_company_public_index');
        });

        Schema::create('product_public_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_id')->unique()->constrained('products')->cascadeOnDelete();
            $table->string('slug', 200);
            $table->text('public_description')->nullable();
            $table->json('specifications')->nullable();
            $table->boolean('is_public')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'slug'], 'product_public_profiles_company_slug_unique');
            $table->index(['company_id', 'is_public', 'is_featured'], 'product_public_profiles_visibility_index');
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('disk', 30)->default('public');
            $table->string('path', 500);
            $table->string('alt_text', 255)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'is_primary', 'sort_order'], 'product_images_product_primary_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('product_public_profiles');
        Schema::dropIfExists('branch_public_profiles');
        Schema::dropIfExists('company_public_settings');
    }
};
