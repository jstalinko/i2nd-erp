<?php

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Foundation\Contracts\WarehouseUsageChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('admin can create multiple warehouses per branch with all supported types', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();
    $branch = Branch::factory()->create(['company_id' => $company->id]);

    foreach (WarehouseType::cases() as $type) {
        $this->actingAs($admin)
            ->post('/warehouses', [
                'branch_id' => $branch->id,
                'code' => 'WH-'.$type->value,
                'name' => 'Gudang '.$type->label(),
                'type' => $type->value,
            ])
            ->assertRedirect();
    }

    expect($branch->warehouses()->count())->toBe(5);
});

test('warehouse code is unique per branch and rejects invalid types or inactive branch', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();
    $branchA = Branch::factory()->create(['company_id' => $company->id]);
    $branchB = Branch::factory()->create(['company_id' => $company->id]);
    $inactiveBranch = Branch::factory()->inactive()->create(['company_id' => $company->id]);

    Warehouse::factory()->create([
        'branch_id' => $branchA->id,
        'code' => 'STORE-01',
        'type' => WarehouseType::STORE->value,
    ]);

    // Duplicate code in same branch rejected
    $this->actingAs($admin)
        ->post('/warehouses', [
            'branch_id' => $branchA->id,
            'code' => 'store-01',
            'name' => 'Duplikat',
            'type' => 'STORE',
        ])
        ->assertSessionHasErrors('code');

    // Same code in another branch allowed
    $this->actingAs($admin)
        ->post('/warehouses', [
            'branch_id' => $branchB->id,
            'code' => 'STORE-01',
            'name' => 'Store Cabang B',
            'type' => 'STORE',
        ])
        ->assertRedirect();

    // Invalid warehouse type rejected
    $this->actingAs($admin)
        ->post('/warehouses', [
            'branch_id' => $branchB->id,
            'code' => 'BAD-TYPE',
            'name' => 'Invalid',
            'type' => 'UNKNOWN',
        ])
        ->assertSessionHasErrors('type');

    // Inactive branch cannot accept new warehouse
    $this->actingAs($admin)
        ->post('/warehouses', [
            'branch_id' => $inactiveBranch->id,
            'code' => 'NEW-WH',
            'name' => 'Inactive Branch WH',
            'type' => 'STORE',
        ])
        ->assertSessionHasErrors('branch_id');
});

test('warehouse cannot be moved to another branch or change code after it has transactions', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();
    $branchA = Branch::factory()->create(['company_id' => $company->id]);
    $branchB = Branch::factory()->create(['company_id' => $company->id]);
    $warehouse = Warehouse::factory()->create([
        'branch_id' => $branchA->id,
        'code' => 'MAIN-01',
        'type' => WarehouseType::MAIN->value,
    ]);

    $this->app->instance(WarehouseUsageChecker::class, new class implements WarehouseUsageChecker
    {
        public function hasDocuments(Warehouse $warehouse): bool
        {
            return true;
        }

        public function hasTransactions(Warehouse $warehouse): bool
        {
            return true;
        }
    });

    // Moving branch rejected
    $this->actingAs($admin)
        ->put("/warehouses/{$warehouse->id}", [
            'branch_id' => $branchB->id,
            'code' => 'MAIN-01',
            'name' => $warehouse->name,
            'type' => WarehouseType::MAIN->value,
        ])
        ->assertSessionHasErrors('branch_id');

    // Changing code without override rejected
    $this->actingAs($admin)
        ->put("/warehouses/{$warehouse->id}", [
            'branch_id' => $branchA->id,
            'code' => 'MAIN-99',
            'name' => $warehouse->name,
            'type' => WarehouseType::MAIN->value,
        ])
        ->assertSessionHasErrors('code');

    expect($warehouse->refresh()->branch_id)->toBe($branchA->id)
        ->and($warehouse->code)->toBe('MAIN-01');
});

test('warehouse scoping blocks access to unauthorized branch or warehouse via url and api', function () {
    $company = Company::factory()->create();
    $branchA = Branch::factory()->create(['company_id' => $company->id]);
    $branchB = Branch::factory()->create(['company_id' => $company->id]);

    $warehouseA1 = Warehouse::factory()->create(['branch_id' => $branchA->id, 'code' => 'A1']);
    $warehouseA2 = Warehouse::factory()->create(['branch_id' => $branchA->id, 'code' => 'A2']);
    $warehouseB1 = Warehouse::factory()->create(['branch_id' => $branchB->id, 'code' => 'B1']);

    $scopedUser = User::factory()->forCompany($company)->create(['is_admin' => false]);

    UserBranchAccess::query()->create([
        'user_id' => $scopedUser->id,
        'branch_id' => $branchA->id,
        'warehouse_id' => $warehouseA1->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    // Allowed on A1
    $this->actingAs($scopedUser)->get("/warehouses/{$warehouseA1->id}")->assertOk();
    $this->actingAs($scopedUser)->getJson("/warehouses/{$warehouseA1->id}")->assertOk();

    // Denied on A2 (different warehouse in same branch) and B1 (different branch)
    $this->actingAs($scopedUser)->get("/warehouses/{$warehouseA2->id}")->assertForbidden();
    $this->actingAs($scopedUser)->getJson("/warehouses/{$warehouseA2->id}")->assertForbidden();
    $this->actingAs($scopedUser)->get("/warehouses/{$warehouseB1->id}")->assertForbidden();
    $this->actingAs($scopedUser)->getJson("/warehouses/{$warehouseB1->id}")->assertForbidden();

    // Index returns only A1
    $this->actingAs($scopedUser)
        ->getJson('/warehouses')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'A1');
});
