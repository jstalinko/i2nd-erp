<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guest visiting root route sees welcome page', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Foundation/Welcome', false)
            ->where('auth.user', null)
        );
});

test('authenticated active staff visiting root route sees staff portal with full name, status, role position, and scoped permissions', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $branch = Branch::factory()->create([
        'company_id' => $company->id,
        'code' => 'CB-01',
        'name' => 'Cabang Utama',
    ]);

    // Branch-scoped Cashier
    $cashier = User::factory()->forCompany($company)->create([
        'name' => 'Siti Kasir',
        'username' => 'siti.kasir',
        'is_active' => true,
        'is_admin' => false,
    ]);

    UserBranchAccess::query()->create([
        'user_id' => $cashier->id,
        'branch_id' => $branch->id,
        'role_id' => $roles['CASHIER']->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($cashier)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Foundation/Portal', false)
            ->where('auth.user.name', 'Siti Kasir')
            ->where('auth.user.username', 'siti.kasir')
            ->where('auth.user.is_active', true)
            ->where('auth.user.role_code', 'CASHIER')
            ->where('auth.user.role_name', 'Cashier')
            ->where('auth.user.scope_label', 'Scope Cabang')
            ->where('auth.permissions', fn ($perms) => collect($perms)->contains('sales.create') && ! collect($perms)->contains('users.manage'))
        );

    // Global Owner / Admin
    $owner = User::factory()->forCompany($company)->create([
        'name' => 'Budi Pemilik',
        'username' => 'budi.owner',
        'global_role_id' => $roles['OWNER']->id,
        'is_active' => true,
        'is_admin' => false,
    ]);

    $this->actingAs($owner)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Foundation/Portal', false)
            ->where('auth.user.name', 'Budi Pemilik')
            ->where('auth.user.is_active', true)
            ->where('auth.user.role_code', 'OWNER')
            ->where('auth.user.role_name', 'Owner')
            ->where('auth.user.scope_label', 'Global (Semua Cabang)')
            ->where('auth.permissions', fn ($perms) => collect($perms)->contains('users.manage') && collect($perms)->contains('finance.post'))
        );

    expect(file_exists(resource_path('js/Pages/Foundation/Portal.vue')))->toBeTrue();
});

test('inactive user visiting root route is logged out and redirected to login', function () {
    $company = Company::factory()->create();
    $inactiveUser = User::factory()->forCompany($company)->inactive()->create();

    $this->actingAs($inactiveUser)
        ->get('/')
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    $this->assertGuest();

    $this->actingAs($inactiveUser)
        ->getJson('/')
        ->assertForbidden();
});
