<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

test('csv import validates preview with failure reasons without committing until explicitly confirmed', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    Category::factory()->create(['company_id' => $company->id, 'code' => 'SMARTPHONE', 'name' => 'Smartphone']);
    Category::factory()->create(['company_id' => $company->id, 'code' => 'ACCESSORIES', 'name' => 'Accessories']);
    Brand::factory()->create(['company_id' => $company->id, 'code' => 'APPLE', 'name' => 'Apple']);
    Unit::factory()->create(['company_id' => $company->id, 'abbreviation' => 'UNIT', 'precision' => 0]);
    Unit::factory()->create(['company_id' => $company->id, 'abbreviation' => 'PCS', 'precision' => 0]);
    Unit::factory()->create(['company_id' => $company->id, 'abbreviation' => 'MTR', 'precision' => 2]);

    // Download template works
    $this->actingAs($owner)
        ->get('/catalog/products/import/template')
        ->assertOk();

    $csv = implode("\n", [
        'product_sku,product_name,product_type,category_code,brand_code,variant_sku,variant_name,color,capacity,condition,unit_abbreviation,barcode,barcode_type,default_selling_price,description',
        // Row 2: Valid serialized product (variant 1)
        'IP16P,iPhone 16 Pro,SERIALIZED,SMARTPHONE,APPLE,IP16P-128-BLK,128GB Black,Black,128GB,NEW,UNIT,8991000000001,EAN13,19000000.00,Garansi resmi',
        // Row 3: Valid second variant for same product IP16P
        'IP16P,iPhone 16 Pro,SERIALIZED,SMARTPHONE,APPLE,IP16P-256-WHT,256GB White,White,256GB,NEW,UNIT,8991000000002,EAN13,21000000.00,Garansi resmi',
        // Row 4: Valid quantity product
        'CBL-USBC,Kabel USB-C,QUANTITY,ACCESSORIES,,CBL-USBC-1M,USB-C 1 Meter,White,,NEW,PCS,8991000000003,EAN13,125000,Aksesoris',
        // Row 5: Failed - duplicate barcode + serialized with precision > 0 + unknown category
        'BAD-01,HP Salah,SERIALIZED,UNKNOWN_CAT,APPLE,BAD-01-V1,Varian Salah,,,NEW,MTR,8991000000001,EAN13,not-a-price,',
    ]);

    $file = UploadedFile::fake()->createWithContent('products.csv', $csv);

    $previewRes = $this->actingAs($owner)
        ->postJson('/catalog/products/import/preview', ['file' => $file])
        ->assertOk()
        ->assertJsonPath('data.summary.total_rows', 4)
        ->assertJsonPath('data.summary.valid_rows', 3)
        ->assertJsonPath('data.summary.failed_rows', 1);

    // Ensure NOTHING was committed to DB during preview!
    expect(Product::query()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0)
        ->and(ProductBarcode::query()->count())->toBe(0);

    // Verify failed row has clear failure reasons
    $failedRow = collect($previewRes->json('data.rows'))->firstWhere('row_number', 5);
    expect($failedRow['status'])->toBe('failed')
        ->and(count($failedRow['errors']))->toBeGreaterThanOrEqual(3);

    $token = (string) $previewRes->json('data.preview_token');

    // Commit without confirmation rejected
    $this->actingAs($owner)
        ->postJson('/catalog/products/import/commit', [
            'preview_token' => $token,
            'confirmed' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('confirmed');

    // Commit with explicit confirmation creates 2 products, 3 variants, 3 barcodes
    $this->actingAs($owner)
        ->postJson('/catalog/products/import/commit', [
            'preview_token' => $token,
            'confirmed' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.products_created', 2)
        ->assertJsonPath('data.variants_created', 3)
        ->assertJsonPath('data.barcodes_created', 3);

    expect(Product::query()->count())->toBe(2)
        ->and(ProductVariant::query()->count())->toBe(3)
        ->and(ProductBarcode::query()->count())->toBe(3);

    // Replaying the same preview_token is rejected (single-use idempotent)
    $this->actingAs($owner)
        ->postJson('/catalog/products/import/commit', [
            'preview_token' => $token,
            'confirmed' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('preview_token');
});
