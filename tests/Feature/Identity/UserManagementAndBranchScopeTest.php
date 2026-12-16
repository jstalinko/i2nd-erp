<?php

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('admin can create user with multi-branch access and warehouse validation is enforced', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $warehouseA = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchA->id]);
    $warehouseB = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchB->id]);

    $superAdmin = User::factory()->withGlobalRole($roles->get('SUPER_ADMIN'))->create();

    // Mismatched warehouse (warehouseB assigned under branchA) must be rejected
    $this->actingAs($superAdmin)
        ->postJson('/users', [
            'name' => 'Staff Salah Gudang',
            'email' => 'salah@i2ndstore.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'branch_accesses' => [
                [
                    'branch_id' => $branchA->id,
                    'role_id' => $roles->get('WAREHOUSE_STAFF')->id,
                    'warehouse_id' => $warehouseB->id,
                    'is_default' => true,
                    'is_active' => true,
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('branch_accesses.0.warehouse_id');

    // Valid multi-branch assignment succeeds
    $created = $this->actingAs($superAdmin)
        ->postJson('/users', [
            'name' => 'Manager Dua Cabang',
            'email' => 'manager2@i2ndstore.test',
            'phone' => '081234567890',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'branch_accesses' => [
                [
                    'branch_id' => $branchA->id,
                    'role_id' => $roles->get('BRANCH_MANAGER')->id,
                    'warehouse_id' => $warehouseA->id,
                    'is_default' => true,
                    'is_active' => true,
                ],
                [
                    'branch_id' => $branchB->id,
                    'role_id' => $roles->get('BRANCH_MANAGER')->id,
                    'warehouse_id' => null,
                    'is_default' => false,
                    'is_active' => true,
                ],
            ],
        ])
        ->assertCreated();

    $newUser = User::query()->findOrFail((int) $created->json('data.id'));

    expect($newUser->accessibleBranchIds())->toEqualCanonicalizing([$branchA->id, $branchB->id])
        ->and($newUser->canAccessWarehouse($warehouseA))->toBeTrue()
        ->and($newUser->canAccessWarehouse($warehouseB))->toBeTrue();
});

test('admin cannot deactivate self and cannot edit users from another company', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $rolesA = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyA)->keyBy('code');
    $rolesB = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyB)->keyBy('code');

    $ownerA = User::factory()->withGlobalRole($rolesA->get('OWNER'))->create();
    $userB = User::factory()->withGlobalRole($rolesB->get('OWNER'))->create();

    // Self deactivation blocked
    $this->actingAs($ownerA)
        ->putJson("/users/{$ownerA->id}", [
            'name' => $ownerA->name,
            'email' => $ownerA->email,
            'is_active' => false,
            'global_role_id' => $rolesA->get('OWNER')->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_active');

    // Cross-company edit blocked
    $this->actingAs($ownerA)
        ->putJson("/users/{$userB->id}", [
            'name' => 'Cross Company Hack',
            'email' => $userB->email,
            'is_active' => true,
        ])
        ->assertForbidden();
});
