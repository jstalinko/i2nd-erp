<?php

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('admin with roles.manage can create update and delete custom roles and configure permissions', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();
    $salesView = Permission::query()->where('code', 'sales.view')->firstOrFail();
    $salesCreate = Permission::query()->where('code', 'sales.create')->firstOrFail();

    // Create custom role
    $response = $this->actingAs($owner)
        ->postJson('/roles', [
            'code' => 'senior_sales',
            'name' => 'Senior Sales',
            'description' => 'Custom role untuk sales senior',
            'is_global' => false,
            'permission_ids' => [$salesView->id, $salesCreate->id],
        ])
        ->assertCreated();

    $customRoleId = (int) $response->json('data.id');
    $customRole = Role::query()->findOrFail($customRoleId);

    expect($customRole->code)->toBe('SENIOR_SALES')
        ->and($customRole->permissions()->count())->toBe(2);

    // Update permissions
    $this->actingAs($owner)
        ->putJson("/roles/{$customRole->id}", [
            'code' => 'SENIOR_SALES',
            'name' => 'Senior Sales Updated',
            'description' => 'Updated',
            'is_global' => false,
            'permission_ids' => [$salesView->id],
        ])
        ->assertOk();

    expect($customRole->refresh()->permissions()->count())->toBe(1);

    // Delete unused custom role
    $this->actingAs($owner)
        ->deleteJson("/roles/{$customRole->id}")
        ->assertOk();

    expect(Role::query()->find($customRole->id))->toBeNull();
});

test('system roles and roles assigned to users cannot be deleted and cross-company roles are blocked', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $rolesA = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyA)->keyBy('code');
    $rolesB = app(RbacCatalogService::class)->seedDefaultRolesForCompany($companyB)->keyBy('code');

    $ownerA = User::factory()->withGlobalRole($rolesA->get('OWNER'))->create();

    // Cannot delete system role
    $this->actingAs($ownerA)
        ->deleteJson('/roles/'.$rolesA->get('CASHIER')->id)
        ->assertUnprocessable();

    // Custom role assigned to a user cannot be deleted
    $assignedRole = Role::factory()->global()->create([
        'company_id' => $companyA->id,
        'code' => 'CUSTOM_GLOBAL',
    ]);
    User::factory()->withGlobalRole($assignedRole)->create();

    $this->actingAs($ownerA)
        ->deleteJson("/roles/{$assignedRole->id}")
        ->assertUnprocessable();

    // Cross-company role access denied
    $this->actingAs($ownerA)
        ->putJson('/roles/'.$rolesB->get('CASHIER')->id, [
            'code' => 'CASHIER',
            'name' => 'Hacked',
            'permission_ids' => [],
        ])
        ->assertForbidden();
});
