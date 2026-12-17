<?php

use App\Enums\BarcodeType;
use App\Enums\ProductCondition;
use App\Enums\ProductType;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Services\Catalog\Contracts\ProductUsageChecker;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

test('product sku is unique per company and variants require precision 0 for serialized products', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $rolesA = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyA)->keyBy('code');
    $rolesB = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyB)->keyBy('code');

    $ownerA = User::factory()->withGlobalRole($rolesA->get('OWNER'))->create();
    $ownerB = User::factory()->withGlobalRole($rolesB->get('OWNER'))->create();

    $catA = Category::factory()->create(['company_id' => $companyA->id]);
    $catB = Category::factory()->create(['company_id' => $companyB->id]);
    $brandA = Brand::factory()->create(['company_id' => $companyA->id]);
    $unitWhole = Unit::factory()->create(['company_id' => $companyA->id, 'abbreviation' => 'UNIT', 'precision' => 0]);
    $unitDecimal = Unit::factory()->create(['company_id' => $companyA->id, 'abbreviation' => 'MTR', 'precision' => 2]);

    // Create product with initial variant & barcode
    $res = $this->actingAs($ownerA)
        ->postJson('/catalog/products', [
            'category_id' => $catA->id,
            'brand_id' => $brandA->id,
            'sku' => 'ip15-pro',
            'name' => 'iPhone 15 Pro',
            'product_type' => ProductType::SERIALIZED->value,
            'initial_variant' => [
                'sku' => 'IP15P-256-BLK',
                'variant_name' => '256GB Black',
                'condition' => ProductCondition::NEW->value,
                'unit_id' => $unitWhole->id,
                'default_selling_price' => '18500000.00',
                'barcode' => '8991112223331',
                'barcode_type' => BarcodeType::EAN13->value,
            ],
        ])
        ->assertCreated();

    $product = Product::query()->findOrFail((int) $res->json('data.id'));
    expect($product->sku)->toBe('IP15-PRO')
        ->and($product->variants()->count())->toBe(1)
        ->and($product->barcodes()->count())->toBe(1);

    // Duplicate SKU in same company rejected
    $this->actingAs($ownerA)
        ->postJson('/catalog/products', [
            'category_id' => $catA->id,
            'sku' => 'IP15-PRO',
            'name' => 'Duplicate SKU',
            'product_type' => ProductType::SERIALIZED->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sku');

    // Same SKU in another company allowed
    $this->actingAs($ownerB)
        ->postJson('/catalog/products', [
            'category_id' => $catB->id,
            'sku' => 'IP15-PRO',
            'name' => 'iPhone 15 Pro Company B',
            'product_type' => ProductType::SERIALIZED->value,
        ])
        ->assertCreated();

    // Adding SERIALIZED variant with decimal unit (precision > 0) rejected
    $this->actingAs($ownerA)
        ->postJson("/catalog/products/{$product->id}/variants", [
            'sku' => 'IP15P-BAD-UNIT',
            'variant_name' => 'Invalid Unit Variant',
            'condition' => ProductCondition::NEW->value,
            'unit_id' => $unitDecimal->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('unit_id');
});

test('barcodes must be unique per company primary switch is atomic and lookup works', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $product = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $variantA = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'sku' => 'V-A']);
    $variantB = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'sku' => 'V-B']);

    $bc1Res = $this->actingAs($owner)
        ->postJson("/catalog/products/{$product->id}/variants/{$variantA->id}/barcodes", [
            'barcode' => '8990001112223',
            'barcode_type' => 'EAN13',
            'is_primary' => true,
        ])
        ->assertCreated();

    // Duplicate barcode on another variant in same company rejected
    $this->actingAs($owner)
        ->postJson("/catalog/products/{$product->id}/variants/{$variantB->id}/barcodes", [
            'barcode' => '8990001112223',
            'barcode_type' => 'EAN13',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('barcode');

    // Add second barcode to variant A and set as primary
    $bc2Res = $this->actingAs($owner)
        ->postJson("/catalog/products/{$product->id}/variants/{$variantA->id}/barcodes", [
            'barcode' => 'CODE128-VA-ALT',
            'barcode_type' => 'CODE128',
            'is_primary' => false,
        ])
        ->assertCreated();

    $bc1Id = (int) $bc1Res->json('data.id');
    $bc2Id = (int) $bc2Res->json('data.id');

    $this->actingAs($owner)
        ->patchJson("/catalog/products/{$product->id}/variants/{$variantA->id}/barcodes/{$bc2Id}/primary")
        ->assertOk();

    expect(ProductBarcode::find($bc1Id)->is_primary)->toBeFalse()
        ->and(ProductBarcode::find($bc2Id)->is_primary)->toBeTrue();

    // Barcode lookup returns product and variant details
    $this->actingAs($owner)
        ->getJson('/catalog/barcodes/lookup?barcode=CODE128-VA-ALT')
        ->assertOk()
        ->assertJsonPath('data.variant.sku', 'V-A')
        ->assertJsonPath('data.product.id', $product->id);
});

test('products require at least one active variant and inactive or transacted products follow domain guards', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);

    $productWithoutVariant = Product::factory()->serialized()->create([
        'company_id' => $company->id,
        'category_id' => $cat->id,
        'brand_id' => null,
        'is_active' => true,
    ]);

    $service = app(ProductCatalogService::class);

    // Product without variant rejected for transaction
    expect(fn () => $service->assertProductUsableForTransaction($productWithoutVariant))
        ->toThrow(ValidationException::class);

    $variant = ProductVariant::factory()->create([
        'product_id' => $productWithoutVariant->id,
        'unit_id' => $unit->id,
        'is_active' => true,
    ]);

    // Now usable
    $service->assertProductUsableForTransaction($productWithoutVariant);
    $service->assertVariantUsableForTransaction($variant);

    // Inactive product cannot be used for transaction
    $productWithoutVariant->update(['is_active' => false]);
    expect(fn () => $service->assertVariantUsableForTransaction($variant->refresh()))
        ->toThrow(ValidationException::class);

    // Product with existing transactions cannot be deleted or change product_type
    $productWithoutVariant->update(['is_active' => true]);
    $this->app->instance(ProductUsageChecker::class, new class implements ProductUsageChecker
    {
        public function productHasTransactions(Product $product): bool
        {
            return true;
        }

        public function variantHasTransactions(ProductVariant $variant): bool
        {
            return true;
        }
    });

    $this->actingAs($owner)
        ->deleteJson("/catalog/products/{$productWithoutVariant->id}")
        ->assertUnprocessable();

    $this->actingAs($owner)
        ->putJson("/catalog/products/{$productWithoutVariant->id}", [
            'category_id' => $cat->id,
            'sku' => $productWithoutVariant->sku,
            'name' => $productWithoutVariant->name,
            'product_type' => ProductType::QUANTITY->value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('product_type');

    // Deactivation is still allowed
    $this->actingAs($owner)
        ->patchJson("/catalog/products/{$productWithoutVariant->id}/status", ['is_active' => false])
        ->assertOk();

    expect($productWithoutVariant->refresh()->is_active)->toBeFalse();
});

test('catalog authorization restricts write operations to catalog.manage and blocks cross-company access', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $rolesA = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyA)->keyBy('code');
    $rolesB = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyB)->keyBy('code');

    $branchA = Branch::factory()->create(['company_id' => $companyA->id]);
    $catA = Category::factory()->create(['company_id' => $companyA->id]);
    $catB = Category::factory()->create(['company_id' => $companyB->id]);

    $productA = Product::factory()->create(['company_id' => $companyA->id, 'category_id' => $catA->id, 'brand_id' => null]);
    $productB = Product::factory()->create(['company_id' => $companyB->id, 'category_id' => $catB->id, 'brand_id' => null]);

    // Cashier has catalog.view only
    $cashier = User::factory()->forCompany($companyA)->create();
    UserBranchAccess::query()->create([
        'user_id' => $cashier->id,
        'branch_id' => $branchA->id,
        'role_id' => $rolesA->get('CASHIER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($cashier)->getJson('/catalog/products')->assertOk();
    $this->actingAs($cashier)->getJson("/catalog/products/{$productA->id}")->assertOk();
    $this->actingAs($cashier)->postJson('/catalog/products', [
        'category_id' => $catA->id,
        'sku' => 'DENIED-1',
        'name' => 'Denied',
        'product_type' => 'QUANTITY',
    ])->assertForbidden();

    // Purchasing has catalog.manage
    $purchasing = User::factory()->withGlobalRole($rolesA->get('PURCHASING'))->create();
    $this->actingAs($purchasing)->postJson('/catalog/products', [
        'category_id' => $catA->id,
        'sku' => 'ALLOWED-1',
        'name' => 'Allowed By Purchasing',
        'product_type' => 'QUANTITY',
    ])->assertCreated();

    // Owner of Company A cannot view or edit Company B product
    $ownerA = User::factory()->withGlobalRole($rolesA->get('OWNER'))->create();
    $this->actingAs($ownerA)->getJson("/catalog/products/{$productB->id}")->assertForbidden();
    $this->actingAs($ownerA)->putJson("/catalog/products/{$productB->id}", [
        'category_id' => $catB->id,
        'sku' => 'HACK',
        'name' => 'Hack',
        'product_type' => 'QUANTITY',
    ])->assertForbidden();
});

test('catalog product is_public controls visibility on public website api without losing existing public profile metadata', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $category = Category::factory()->create(['company_id' => $company->id, 'code' => 'PHONE', 'is_active' => true]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);

    // Create product hidden from public website (is_public = false)
    $createRes = $this->actingAs($owner)
        ->postJson('/catalog/products', [
            'category_id' => $category->id,
            'sku' => 'INTERNAL-ONLY-1',
            'name' => 'Internal Only Product',
            'product_type' => ProductType::QUANTITY->value,
            'is_active' => true,
            'is_public' => false,
            'initial_variant' => [
                'sku' => 'INTERNAL-ONLY-1-V1',
                'variant_name' => 'Default',
                'condition' => ProductCondition::NEW->value,
                'unit_id' => $unit->id,
                'default_selling_price' => '250000.00',
            ],
        ])
        ->assertCreated();

    $product = Product::query()->with('publicProfile')->findOrFail((int) $createRes->json('data.id'));

    expect($product->publicProfile)->not->toBeNull()
        ->and($product->publicProfile->is_public)->toBeFalse();

    // Must not appear on public website API
    $this->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Show endpoint exposes is_public = false
    $this->actingAs($owner)
        ->getJson("/catalog/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('data.is_public', false);

    // Add custom public profile metadata then toggle is_public = true via product update
    $product->publicProfile->update([
        'slug' => 'custom-public-slug',
        'public_description' => 'Deskripsi khusus website',
        'is_featured' => true,
    ]);

    $this->actingAs($owner)
        ->putJson("/catalog/products/{$product->id}", [
            'category_id' => $category->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'product_type' => ProductType::QUANTITY->value,
            'is_active' => true,
            'is_public' => true,
        ])
        ->assertOk();

    $product->refresh()->load('publicProfile');
    expect($product->publicProfile->is_public)->toBeTrue()
        ->and($product->publicProfile->slug)->toBe('custom-public-slug')
        ->and($product->publicProfile->public_description)->toBe('Deskripsi khusus website')
        ->and($product->publicProfile->is_featured)->toBeTrue();

    // Now visible on public website API
    $this->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sku', 'INTERNAL-ONLY-1');

    // Toggle back to is_public = false
    $this->actingAs($owner)
        ->putJson("/catalog/products/{$product->id}", [
            'category_id' => $category->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'product_type' => ProductType::QUANTITY->value,
            'is_active' => true,
            'is_public' => false,
        ])
        ->assertOk();

    $this->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
