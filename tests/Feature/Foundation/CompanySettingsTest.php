<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('company admin can view and update company settings', function () {
    $company = Company::factory()->create([
        'currency_code' => 'IDR',
        'timezone' => 'Asia/Jakarta',
        'locale' => 'id_ID',
    ]);

    $admin = User::factory()->forCompany($company)->admin()->create();

    $this->actingAs($admin)
        ->get('/settings/company')
        ->assertOk();

    $this->actingAs($admin)
        ->put('/settings/company', [
            'name' => 'i2ndstore Nusantara',
            'legal_name' => 'PT i2ndstore Nusantara Jaya',
            'tax_number' => '01.234.567.8-901.000',
            'currency_code' => 'idr',
            'timezone' => 'Asia/Makassar',
            'locale' => 'id_ID',
            'is_active' => true,
        ])
        ->assertRedirect('/settings/company');

    $company->refresh();
    expect($company->name)->toBe('i2ndstore Nusantara')
        ->and($company->legal_name)->toBe('PT i2ndstore Nusantara Jaya')
        ->and($company->currency_code)->toBe('IDR')
        ->and($company->timezone)->toBe('Asia/Makassar');
});

test('company settings validation rejects invalid timezone currency and locale', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();

    $this->actingAs($admin)
        ->put('/settings/company', [
            'name' => '',
            'legal_name' => '',
            'currency_code' => 'RUPIAH',
            'timezone' => 'Mars/Olympus',
            'locale' => 'invalid-locale',
        ])
        ->assertSessionHasErrors(['name', 'legal_name', 'currency_code', 'timezone', 'locale']);
});

test('non admin user can view own company settings but cannot update them', function () {
    $company = Company::factory()->create();
    $staff = User::factory()->forCompany($company)->create(['is_admin' => false]);

    $this->actingAs($staff)
        ->getJson('/settings/company')
        ->assertOk()
        ->assertJsonPath('data.code', $company->code);

    $this->actingAs($staff)
        ->putJson('/settings/company', [
            'name' => 'Unauthorized Change',
            'legal_name' => 'Unauthorized PT',
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'locale' => 'id_ID',
        ])
        ->assertForbidden();
});
