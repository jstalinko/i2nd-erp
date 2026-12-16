<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('category hierarchy supports nesting and prevents circular parent references', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $root = Category::factory()->create(['company_id' => $company->id, 'code' => 'ELEC', 'name' => 'Elektronik']);
    $child = Category::factory()->create(['company_id' => $company->id, 'parent_id' => $root->id, 'code' => 'HP', 'name' => 'Handphone']);
    $grandChild = Category::factory()->create(['company_id' => $company->id, 'parent_id' => $child->id, 'code' => 'HP-NEW', 'name' => 'HP Baru']);

    // Direct self-parent rejected
    $this->actingAs($owner)
        ->putJson("/catalog/categories/{$root->id}", [
            'parent_id' => $root->id,
            'code' => 'ELEC',
            'name' => 'Elektronik',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('parent_id');

    // Circular ancestor -> descendant rejected
    $this->actingAs($owner)
        ->putJson("/catalog/categories/{$root->id}", [
            'parent_id' => $grandChild->id,
            'code' => 'ELEC',
            'name' => 'Elektronik',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('parent_id');

    // Cannot delete parent category that still has children
    $this->actingAs($owner)
        ->deleteJson("/catalog/categories/{$root->id}")
        ->assertUnprocessable();
});

test('brands and units enforce per-company uniqueness and serialized precision rules', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $rolesA = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyA)->keyBy('code');
    $rolesB = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyB)->keyBy('code');

    $ownerA = User::factory()->withGlobalRole($rolesA->get('OWNER'))->create();
    $ownerB = User::factory()->withGlobalRole($rolesB->get('OWNER'))->create();

    // Create brand in Company A
    $this->actingAs($ownerA)
        ->postJson('/catalog/brands', ['code' => 'apple', 'name' => 'Apple'])
        ->assertCreated();

    // Duplicate in Company A rejected
    $this->actingAs($ownerA)
        ->postJson('/catalog/brands', ['code' => 'APPLE', 'name' => 'Apple Dup'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    // Same code in Company B allowed
    $this->actingAs($ownerB)
        ->postJson('/catalog/brands', ['code' => 'APPLE', 'name' => 'Apple B'])
        ->assertCreated();

    // Unit used by SERIALIZED product cannot be updated to precision > 0
    $unit = Unit::factory()->create(['company_id' => $companyA->id, 'abbreviation' => 'UNIT', 'precision' => 0]);
    $cat = Category::factory()->create(['company_id' => $companyA->id]);
    $product = Product::factory()->serialized()->create([
        'company_id' => $companyA->id,
        'category_id' => $cat->id,
        'brand_id' => null,
    ]);
    ProductVariant::factory()->create([
        'product_id' => $product->id,
        'unit_id' => $unit->id,
    ]);

    $this->actingAs($ownerA)
        ->putJson("/catalog/units/{$unit->id}", [
            'name' => $unit->name,
            'abbreviation' => $unit->abbreviation,
            'precision' => 2,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('precision');

    // Cross-company access denied
    $brandB = Brand::query()->where('company_id', $companyB->id)->firstOrFail();
    $this->actingAs($ownerA)
        ->putJson("/catalog/brands/{$brandB->id}", ['code' => 'HACK', 'name' => 'Hack'])
        ->assertForbidden();
});
