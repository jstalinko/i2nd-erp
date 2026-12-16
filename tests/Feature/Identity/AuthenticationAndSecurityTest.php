<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

test('active user can login and logout and last_login_at is recorded', function () {
    $company = Company::factory()->create();
    $user = User::factory()->forCompany($company)->create([
        'email' => 'kasir@i2ndstore.test',
        'password' => 'Secret1234',
        'is_active' => true,
        'last_login_at' => null,
    ]);

    $this->post('/login', [
        'email' => 'kasir@i2ndstore.test',
        'password' => 'Secret1234',
    ])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->last_login_at)->not->toBeNull();

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
});

test('inactive user cannot login and deactivated user is evicted from active session', function () {
    $company = Company::factory()->create();
    $inactiveUser = User::factory()->forCompany($company)->inactive()->create([
        'email' => 'nonaktif@i2ndstore.test',
        'password' => 'Secret1234',
    ]);

    $this->post('/login', [
        'email' => 'nonaktif@i2ndstore.test',
        'password' => 'Secret1234',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();

    // Active user who gets deactivated mid-session is blocked by EnsureUserIsActive middleware
    $activeUser = User::factory()->forCompany($company)->create([
        'is_active' => true,
    ]);

    $this->actingAs($activeUser)->get('/dashboard')->assertOk();

    $activeUser->forceFill(['is_active' => false])->save();

    $this->actingAs($activeUser)
        ->getJson('/branches')
        ->assertForbidden();
});

test('login endpoint applies rate limiting after repeated failed attempts', function () {
    $company = Company::factory()->create();
    User::factory()->forCompany($company)->create([
        'email' => 'locked@i2ndstore.test',
        'password' => 'Secret1234',
    ]);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', [
            'email' => 'locked@i2ndstore.test',
            'password' => 'WrongPass1',
        ])->assertSessionHasErrors('email');
    }

    $this->postJson('/login', [
        'email' => 'locked@i2ndstore.test',
        'password' => 'Secret1234',
    ])->assertStatus(429);
});

test('active user can reset password securely with valid token while inactive user cannot', function () {
    Notification::fake();

    $company = Company::factory()->create();
    $activeUser = User::factory()->forCompany($company)->create([
        'email' => 'reset@i2ndstore.test',
        'password' => 'OldPass123',
        'is_active' => true,
    ]);
    $inactiveUser = User::factory()->forCompany($company)->inactive()->create([
        'email' => 'inactive-reset@i2ndstore.test',
        'password' => 'OldPass123',
    ]);

    $this->post('/forgot-password', ['email' => $activeUser->email])
        ->assertRedirect();

    $token = Password::broker()->createToken($activeUser);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $activeUser->email,
        'password' => 'NewPass1234',
        'password_confirmation' => 'NewPass1234',
    ])->assertRedirect('/login');

    expect(Hash::check('NewPass1234', $activeUser->refresh()->password))->toBeTrue();

    // Inactive user cannot reset password
    $inactiveToken = Password::broker()->createToken($inactiveUser);

    $this->post('/reset-password', [
        'token' => $inactiveToken,
        'email' => $inactiveUser->email,
        'password' => 'NewPass1234',
        'password_confirmation' => 'NewPass1234',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('OldPass123', $inactiveUser->refresh()->password))->toBeTrue();
});

test('user can list active sessions and revoke other devices with valid current password', function () {
    $company = Company::factory()->create();
    $user = User::factory()->forCompany($company)->create([
        'password' => 'Secret1234',
    ]);

    $this->actingAs($user)
        ->getJson('/account/sessions')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'ip_address', 'user_agent', 'last_active_at', 'is_current']]]);

    $this->actingAs($user)
        ->postJson('/account/sessions/logout-others', [
            'password' => 'WrongPassword1',
        ])
        ->assertUnprocessable();

    $this->actingAs($user)
        ->postJson('/account/sessions/logout-others', [
            'password' => 'Secret1234',
        ])
        ->assertOk();
});
