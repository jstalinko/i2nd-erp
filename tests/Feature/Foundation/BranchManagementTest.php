<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Services\Foundation\DocumentSequenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('admin can create more than 9 branches and manage branch lifecycle', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();

    for ($i = 1; $i <= 11; $i++) {
        $code = sprintf('CB-%02d', $i);

        $this->actingAs($admin)
            ->post('/branches', [
                'code' => strtolower($code),
                'name' => "Cabang {$i}",
                'address' => "Jl. Raya {$i}",
                'city' => 'Jakarta',
                'province' => 'DKI Jakarta',
                'postal_code' => '12345',
                'phone' => '08123456789',
            ])
            ->assertRedirect();
    }

    expect(Branch::query()->where('company_id', $company->id)->count())->toBe(11);

    $branch = Branch::query()->where('code', 'CB-01')->firstOrFail();

    $this->actingAs($admin)
        ->patch("/branches/{$branch->id}/status", ['is_active' => false])
        ->assertRedirect();

    expect($branch->refresh()->is_active)->toBeFalse();

    // Inactive branch history remains readable
    $this->actingAs($admin)
        ->get("/branches/{$branch->id}")
        ->assertOk();
});

test('branch code is unique per company but reusable across different companies', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $adminA = User::factory()->forCompany($companyA)->admin()->create();
    $adminB = User::factory()->forCompany($companyB)->admin()->create();

    Branch::factory()->create([
        'company_id' => $companyA->id,
        'code' => 'JKT-01',
    ]);

    // Duplicate in same company rejected
    $this->actingAs($adminA)
        ->post('/branches', [
            'code' => 'jkt-01',
            'name' => 'Duplikat Jakarta',
            'address' => 'Jl. Sudirman',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
        ])
        ->assertSessionHasErrors('code');

    // Same code in another company allowed
    $this->actingAs($adminB)
        ->post('/branches', [
            'code' => 'JKT-01',
            'name' => 'Jakarta Company B',
            'address' => 'Jl. Thamrin',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
        ])
        ->assertRedirect();

    expect(Branch::query()->where('company_id', $companyB->id)->where('code', 'JKT-01')->exists())->toBeTrue();
});

test('branch code cannot be changed after documents exist unless explicitly overridden', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();
    $branch = Branch::factory()->create([
        'company_id' => $company->id,
        'code' => 'BDG-01',
    ]);

    app(DocumentSequenceService::class)->nextNumber($company, 'SALE_INVOICE', 'INV', $branch, '202612');

    // Rejected without explicit override
    $this->actingAs($admin)
        ->put("/branches/{$branch->id}", [
            'code' => 'BDG-99',
            'name' => $branch->name,
            'address' => $branch->address,
            'city' => $branch->city,
            'province' => $branch->province,
        ])
        ->assertSessionHasErrors('code');

    expect($branch->refresh()->code)->toBe('BDG-01');

    // Allowed with explicit administrative override
    $this->actingAs($admin)
        ->put("/branches/{$branch->id}", [
            'code' => 'BDG-99',
            'name' => $branch->name,
            'address' => $branch->address,
            'city' => $branch->city,
            'province' => $branch->province,
            'allow_code_change' => true,
        ])
        ->assertRedirect();

    expect($branch->refresh()->code)->toBe('BDG-99');
});

test('user without branch access cannot view other branch via web url or json api', function () {
    $company = Company::factory()->create();
    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);

    $user = User::factory()->forCompany($company)->create(['is_admin' => false]);

    UserBranchAccess::query()->create([
        'user_id' => $user->id,
        'branch_id' => $branchA->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    // Allowed on Branch A
    $this->actingAs($user)
        ->get("/branches/{$branchA->id}")
        ->assertOk();

    $this->actingAs($user)
        ->getJson("/branches/{$branchA->id}")
        ->assertOk()
        ->assertJsonPath('data.code', 'BR-A');

    // Denied on Branch B via web URL and API
    $this->actingAs($user)
        ->get("/branches/{$branchB->id}")
        ->assertForbidden();

    $this->actingAs($user)
        ->getJson("/branches/{$branchB->id}")
        ->assertForbidden();

    // Index only lists Branch A
    $this->actingAs($user)
        ->getJson('/branches')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'BR-A');

    // Non-admin cannot create or modify branches
    $this->actingAs($user)
        ->postJson('/branches', [
            'code' => 'BR-C',
            'name' => 'Unauthorized Branch',
            'address' => 'Jl. Test',
            'city' => 'Test',
            'province' => 'Test',
        ])
        ->assertForbidden();
});

test('admin from company A cannot access or edit branch from company B', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $adminA = User::factory()->forCompany($companyA)->admin()->create();
    $branchB = Branch::factory()->create(['company_id' => $companyB->id]);

    $this->actingAs($adminA)
        ->get("/branches/{$branchB->id}")
        ->assertForbidden();

    $this->actingAs($adminA)
        ->getJson("/branches/{$branchB->id}")
        ->assertForbidden();

    $this->actingAs($adminA)
        ->putJson("/branches/{$branchB->id}", [
            'code' => 'HACKED',
            'name' => 'Hacked',
            'address' => 'Hacked',
            'city' => 'Hacked',
            'province' => 'Hacked',
        ])
        ->assertForbidden();
});
