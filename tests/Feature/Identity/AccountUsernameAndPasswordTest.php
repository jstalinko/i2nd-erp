<?php

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('authenticated user can set own username and login using either username or email', function () {
    $company = Company::factory()->create();
    $user = User::factory()->forCompany($company)->create([
        'name' => 'Kasir Cabang 1',
        'email' => 'kasir1@i2ndstore.test',
        'username' => null,
        'password' => 'Secret1234',
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->put('/account/profile', [
            'name' => 'Kasir Utama',
            'username' => '  Kasir.CB01  ',
            'phone' => '081234567890',
        ])
        ->assertRedirect();

    $user->refresh();
    expect($user->name)->toBe('Kasir Utama')
        ->and($user->username)->toBe('kasir.cb01')
        ->and($user->phone)->toBe('081234567890');

    $audit = AuditLog::query()
        ->where('company_id', $company->id)
        ->where('action', 'account.profile_updated')
        ->where('subject_id', $user->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->new_values['username'])->toBe('kasir.cb01');

    // Logout and login using username (case-insensitive)
    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();

    $this->post('/login', [
        'email' => 'KASIR.CB01',
        'password' => 'Secret1234',
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);

    // Logout and login using email still works
    $this->post('/logout')->assertRedirect('/');
    $this->post('/login', [
        'email' => 'kasir1@i2ndstore.test',
        'password' => 'Secret1234',
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

test('self-service profile rejects duplicate or invalid username formats', function () {
    $company = Company::factory()->create();
    User::factory()->forCompany($company)->create([
        'email' => 'taken@i2ndstore.test',
        'username' => 'existing.user',
    ]);

    $user = User::factory()->forCompany($company)->create([
        'email' => 'me@i2ndstore.test',
        'username' => null,
    ]);

    // Duplicate username
    $this->actingAs($user)
        ->putJson('/account/profile', [
            'name' => $user->name,
            'username' => 'EXISTING.USER',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username');

    // Invalid characters (space / @)
    $this->actingAs($user)
        ->putJson('/account/profile', [
            'name' => $user->name,
            'username' => 'invalid user!',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username');

    // Too short (< 3 chars)
    $this->actingAs($user)
        ->putJson('/account/profile', [
            'name' => $user->name,
            'username' => 'ab',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username');

    expect($user->refresh()->username)->toBeNull();
});

test('authenticated user can change own password with current password check and redacted audit log', function () {
    $company = Company::factory()->create();
    $user = User::factory()->forCompany($company)->create([
        'email' => 'staff@i2ndstore.test',
        'username' => 'staff.cb01',
        'password' => 'OldPass1234',
        'remember_token' => 'initial-token-value',
        'is_active' => true,
    ]);

    // Wrong current password rejected
    $this->actingAs($user)
        ->putJson('/account/password', [
            'current_password' => 'WrongPass999',
            'password' => 'NewPass5678',
            'password_confirmation' => 'NewPass5678',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    // Same password as current rejected
    $this->actingAs($user)
        ->putJson('/account/password', [
            'current_password' => 'OldPass1234',
            'password' => 'OldPass1234',
            'password_confirmation' => 'OldPass1234',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    // Weak password rejected
    $this->actingAs($user)
        ->putJson('/account/password', [
            'current_password' => 'OldPass1234',
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    // Valid password change succeeds
    $this->actingAs($user)
        ->put('/account/password', [
            'current_password' => 'OldPass1234',
            'password' => 'NewStrongPass99',
            'password_confirmation' => 'NewStrongPass99',
            'revoke_other_sessions' => true,
        ])
        ->assertRedirect();

    $user->refresh();
    expect(Hash::check('NewStrongPass99', $user->password))->toBeTrue()
        ->and(Hash::check('OldPass1234', $user->password))->toBeFalse()
        ->and($user->remember_token)->not->toBe('initial-token-value');

    // Audit log recorded without plaintext password
    $audit = AuditLog::query()
        ->where('company_id', $company->id)
        ->where('action', 'account.password_changed')
        ->where('subject_id', $user->id)
        ->first();

    expect($audit)->not->toBeNull();
    $serializedAudit = json_encode($audit->toArray());
    expect($serializedAudit)->not->toContain('OldPass1234')
        ->and($serializedAudit)->not->toContain('NewStrongPass99');

    // Verify login fails with old password and succeeds with new password via username
    $this->post('/logout')->assertRedirect('/');

    $this->post('/login', [
        'email' => 'staff.cb01',
        'password' => 'OldPass1234',
    ])->assertSessionHasErrors('email');

    $this->post('/login', [
        'email' => 'staff.cb01',
        'password' => 'NewStrongPass99',
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

test('company admin can create, search, and update user username and password', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $branch = Branch::factory()->create([
        'company_id' => $company->id,
        'code' => 'CB-01',
    ]);

    $admin = User::factory()->forCompany($company)->admin()->create([
        'email' => 'admin@i2ndstore.test',
        'username' => 'admin.utama',
    ]);

    // Create user with username
    $createResponse = $this->actingAs($admin)->postJson('/users', [
        'name' => 'Teknisi Satu',
        'email' => 'tech1@i2ndstore.test',
        'username' => 'Tech.One',
        'password' => 'InitPass123',
        'password_confirmation' => 'InitPass123',
        'is_active' => true,
        'branch_accesses' => [
            [
                'branch_id' => $branch->id,
                'role_id' => $roles['TECHNICIAN']->id,
                'is_default' => true,
                'is_active' => true,
            ],
        ],
    ]);

    $createResponse->assertCreated();
    $targetId = $createResponse->json('data.id');
    $target = User::query()->findOrFail($targetId);

    expect($target->username)->toBe('tech.one');

    // Search users by username
    $this->actingAs($admin)
        ->getJson('/users?search=tech.one')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.username', 'tech.one');

    // Update username and password as admin
    $this->actingAs($admin)
        ->putJson("/users/{$target->id}", [
            'name' => 'Teknisi Senior',
            'email' => 'tech1@i2ndstore.test',
            'username' => 'tech.senior',
            'password' => 'UpdatedPass456',
            'password_confirmation' => 'UpdatedPass456',
            'is_active' => true,
        ])
        ->assertOk();

    $target->refresh();
    expect($target->username)->toBe('tech.senior')
        ->and(Hash::check('UpdatedPass456', $target->password))->toBeTrue();
});
