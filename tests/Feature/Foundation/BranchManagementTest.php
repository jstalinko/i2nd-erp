<?php

use App\Models\Branch;
use App\Models\BranchPublicProfile;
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

test('admin can save and update google maps url, latitude, and longitude on branch', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();

    $this->actingAs($admin)
        ->post('/branches', [
            'code' => 'SMG-01',
            'name' => 'Cabang Semarang',
            'address' => 'Jl. Pandanaran No. 10',
            'city' => 'Semarang',
            'province' => 'Jawa Tengah',
            'postal_code' => '50134',
            'phone' => '024-8310001',
            'google_maps_url' => 'https://maps.google.com/?q=Cabang+Semarang',
            'latitude' => -6.9845123,
            'longitude' => 110.4158765,
        ])
        ->assertRedirect();

    $branch = Branch::query()->where('code', 'SMG-01')->firstOrFail();

    expect($branch->google_maps_url)->toBe('https://maps.google.com/?q=Cabang+Semarang')
        ->and($branch->latitude)->toBe(-6.9845123)
        ->and($branch->longitude)->toBe(110.4158765);

    BranchPublicProfile::query()->create([
        'company_id' => $company->id,
        'branch_id' => $branch->id,
        'slug' => 'semarang',
        'latitude' => $branch->latitude,
        'longitude' => $branch->longitude,
        'google_maps_url' => $branch->google_maps_url,
        'is_public' => true,
    ]);

    // Update coordinates and clear explicit google_maps_url -> should fall back to lat/lng URL and sync profile
    $this->actingAs($admin)
        ->put("/branches/{$branch->id}", [
            'code' => 'SMG-01',
            'name' => 'Cabang Semarang Pusat',
            'address' => 'Jl. Pandanaran No. 10',
            'city' => 'Semarang',
            'province' => 'Jawa Tengah',
            'google_maps_url' => '',
            'latitude' => -6.9901,
            'longitude' => 110.4229,
        ])
        ->assertRedirect();

    $branch->refresh()->load('publicProfile');

    expect($branch->google_maps_url)->toBeNull()
        ->and($branch->latitude)->toBe(-6.9901)
        ->and($branch->longitude)->toBe(110.4229)
        ->and($branch->resolvedGoogleMapsUrl())->toBe('https://www.google.com/maps?q=-6.9901,110.4229')
        ->and($branch->publicProfile->google_maps_url)->toBeNull()
        ->and($branch->publicProfile->latitude)->toBe(-6.9901)
        ->and($branch->publicProfile->longitude)->toBe(110.4229);

    $this->actingAs($admin)
        ->getJson("/branches/{$branch->id}")
        ->assertOk()
        ->assertJsonPath('data.latitude', -6.9901)
        ->assertJsonPath('data.longitude', 110.4229)
        ->assertJsonPath('data.resolved_google_maps_url', 'https://www.google.com/maps?q=-6.9901,110.4229');
});

test('branch location fields reject invalid latitude, longitude, and google maps url', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();

    $this->actingAs($admin)
        ->post('/branches', [
            'code' => 'ERR-01',
            'name' => 'Cabang Invalid',
            'address' => 'Jl. Salah',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'google_maps_url' => 'not-a-valid-url',
            'latitude' => 95.5,
            'longitude' => -190.2,
        ])
        ->assertSessionHasErrors(['google_maps_url', 'latitude', 'longitude']);
});
