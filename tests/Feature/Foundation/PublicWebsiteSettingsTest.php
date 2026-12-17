<?php

use App\Enums\ProductType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('company admin can manage website config, branch public profiles, and product public profiles', function (): void {
    Storage::fake('public');

    $company = Company::query()->create([
        'name' => 'i2ndstore Test',
        'code' => 'I2ND',
        'legal_name' => 'PT i2ndstore Test',
        'currency_code' => 'IDR',
        'timezone' => 'Asia/Jakarta',
        'locale' => 'id_ID',
        'is_active' => true,
    ]);

    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $owner = User::query()->create([
        'company_id' => $company->id,
        'global_role_id' => $roles->get('OWNER')->id,
        'name' => 'Owner',
        'email' => 'owner@test.local',
        'password' => 'password',
        'is_active' => true,
    ]);

    $cashier = User::query()->create([
        'company_id' => $company->id,
        'global_role_id' => $roles->get('CASHIER')->id,
        'name' => 'Cashier',
        'email' => 'cashier@test.local',
        'password' => 'password',
        'is_active' => true,
    ]);

    $branch = Branch::query()->create([
        'company_id' => $company->id,
        'code' => 'KDS',
        'name' => 'Cabang Kudus',
        'address' => 'Jl. Contoh No. 1',
        'city' => 'Kudus',
        'province' => 'Jawa Tengah',
        'is_active' => true,
    ]);

    $cat = Category::query()->create([
        'company_id' => $company->id,
        'code' => 'SMARTPHONE',
        'name' => 'Smartphone',
        'is_active' => true,
    ]);

    $product = Product::query()->create([
        'company_id' => $company->id,
        'category_id' => $cat->id,
        'sku' => 'IP15',
        'name' => 'iPhone 15',
        'product_type' => ProductType::SERIALIZED->value,
        'is_active' => true,
    ]);

    // Cashier cannot modify public settings
    $this->actingAs($cashier)
        ->postJson('/settings/public-website/company', [
            'website_title' => 'Unauthorized',
            'show_public_price' => true,
            'show_sparepart_category' => false,
            'sellable_warehouse_types' => ['MAIN'],
            'low_stock_threshold' => 3,
        ])
        ->assertForbidden();

    // Owner updates company public setting
    $this->actingAs($owner)
        ->postJson('/settings/public-website/company', [
            'website_title' => 'i2ndstore Web',
            'tagline' => 'Cari HP Terdekat',
            'central_whatsapp' => '0812-3456-7890',
            'show_public_price' => true,
            'show_sparepart_category' => false,
            'sellable_warehouse_types' => ['STORE', 'MAIN'],
            'low_stock_threshold' => 3,
        ])
        ->assertOk()
        ->assertJsonPath('data.central_whatsapp', '6281234567890');

    // Owner updates branch public profile in separate table
    $this->actingAs($owner)
        ->putJson("/settings/public-website/branches/{$branch->id}", [
            'slug' => 'cabang-kudus',
            'whatsapp' => '+62 813-9999-0001',
            'latitude' => -6.8048,
            'longitude' => 110.8405,
            'opening_hours' => ['monday' => '09:00-21:00'],
            'is_public' => true,
            'sort_order' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.slug', 'cabang-kudus')
        ->assertJsonPath('data.whatsapp', '6281399990001');

    // Owner updates product public profile & uploads image
    $this->actingAs($owner)
        ->putJson("/settings/public-website/products/{$product->id}", [
            'slug' => 'iphone-15',
            'public_description' => 'Garansi resmi',
            'specifications' => ['Chipset' => 'A16 Bionic'],
            'is_public' => true,
            'is_featured' => true,
            'sort_order' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.slug', 'iphone-15');

    $upload = $this->actingAs($owner)
        ->postJson("/settings/public-website/products/{$product->id}/images", [
            'image' => UploadedFile::fake()->image('iphone15.jpg', 600, 600),
            'is_primary' => true,
        ])
        ->assertCreated();

    $imageId = $upload->json('data.id');
    expect($imageId)->not->toBeNull();

    $this->actingAs($owner)
        ->deleteJson("/settings/public-website/products/{$product->id}/images/{$imageId}")
        ->assertOk()
        ->assertJsonPath('deleted', true);
});
