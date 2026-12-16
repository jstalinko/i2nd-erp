<?php

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('purchasing enforces branch scope and rbac permissions across roles and companies', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $whA = Warehouse::factory()->ofType(WarehouseType::MAIN)->create(['branch_id' => $branchA->id]);
    $whB = Warehouse::factory()->ofType(WarehouseType::MAIN)->create(['branch_id' => $branchB->id]);

    $supplier = Supplier::factory()->create(['company_id' => $company->id]);
    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $product = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $poARes = $this->actingAs($owner)->postJson('/purchasing/orders', [
        'branch_id' => $branchA->id,
        'warehouse_id' => $whA->id,
        'supplier_id' => $supplier->id,
        'order_date' => '2026-12-17',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => '2', 'unit_price' => '50000.00']],
    ])->assertCreated();

    $poBRes = $this->actingAs($owner)->postJson('/purchasing/orders', [
        'branch_id' => $branchB->id,
        'warehouse_id' => $whB->id,
        'supplier_id' => $supplier->id,
        'order_date' => '2026-12-17',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => '2', 'unit_price' => '50000.00']],
    ])->assertCreated();

    $poA = PurchaseOrder::findOrFail((int) $poARes->json('data.id'));
    $poB = PurchaseOrder::findOrFail((int) $poBRes->json('data.id'));

    // Branch Manager A can view PO A, cannot view PO B, and cannot approve PO (lacks purchases.approve)
    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($managerA)->getJson("/purchasing/orders/{$poA->id}")->assertOk();
    $this->actingAs($managerA)->getJson("/purchasing/orders/{$poB->id}")->assertForbidden();
    $this->actingAs($managerA)->postJson("/purchasing/orders/{$poA->id}/approve")->assertForbidden();

    // Cashier has no purchases.view/create permission -> forbidden
    $cashier = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $cashier->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('CASHIER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($cashier)->getJson('/purchasing/orders')->assertForbidden();
    $this->actingAs($cashier)->getJson('/purchasing/suppliers')->assertForbidden();
});
