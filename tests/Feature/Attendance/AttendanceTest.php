<?php

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Services\Identity\RbacCatalogService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function createAttendanceFixture(): array
{
    $company = Company::factory()->create([
        'timezone' => 'Asia/Jakarta',
    ]);

    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branch = Branch::factory()->create([
        'company_id' => $company->id,
        'code' => 'JPR-01',
        'name' => 'Cabang Jepara',
        'latitude' => -6.5888000,
        'longitude' => 110.6684000,
        'work_start_time' => '09:00',
        'work_end_time' => '17:00',
        'attendance_radius_meters' => 100,
        'is_active' => true,
    ]);

    $owner = User::factory()->forCompany($company)->withGlobalRole($roles->get('OWNER'))->create();

    $cashier = User::factory()->forCompany($company)->create(['is_admin' => false]);
    UserBranchAccess::query()->create([
        'user_id' => $cashier->id,
        'branch_id' => $branch->id,
        'role_id' => $roles->get('CASHIER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $otherEmployee = User::factory()->forCompany($company)->create(['is_admin' => false]);
    UserBranchAccess::query()->create([
        'user_id' => $otherEmployee->id,
        'branch_id' => $branch->id,
        'role_id' => $roles->get('SALES')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    return compact('company', 'roles', 'branch', 'owner', 'cashier', 'otherEmployee');
}

test('admin can configure work hours and max 100m attendance radius per branch', function () {
    $company = Company::factory()->create();
    $admin = User::factory()->forCompany($company)->admin()->create();

    $this->actingAs($admin)
        ->post('/branches', [
            'code' => 'KDS-01',
            'name' => 'Cabang Kudus',
            'address' => 'Jl. Sunan Muria No. 12',
            'city' => 'Kudus',
            'province' => 'Jawa Tengah',
            'latitude' => -6.8048,
            'longitude' => 110.8405,
            'work_start_time' => '08:30',
            'work_end_time' => '17:30',
            'attendance_radius_meters' => 80,
        ])
        ->assertRedirect();

    $branch = Branch::query()->where('code', 'KDS-01')->firstOrFail();

    expect($branch->work_start_time)->toBe('08:30')
        ->and($branch->work_end_time)->toBe('17:30')
        ->and($branch->attendance_radius_meters)->toBe(80);

    // Radius above 100m is rejected
    $this->actingAs($admin)
        ->put("/branches/{$branch->id}", [
            'code' => 'KDS-01',
            'name' => 'Cabang Kudus',
            'address' => 'Jl. Sunan Muria No. 12',
            'city' => 'Kudus',
            'province' => 'Jawa Tengah',
            'work_start_time' => '08:30',
            'work_end_time' => '17:30',
            'attendance_radius_meters' => 150,
        ])
        ->assertSessionHasErrors('attendance_radius_meters');
});

test('employee can clock in and clock out with selfie within 100m radius', function () {
    Storage::fake('local');
    $fixture = createAttendanceFixture();
    $cashier = $fixture['cashier'];
    $branch = $fixture['branch'];

    // Clock in at 08:55 WIB (~35m from branch center) -> ON_TIME
    $this->travelTo(CarbonImmutable::parse('2026-12-17 08:55:00', 'Asia/Jakarta'));

    $clockInResponse = $this->actingAs($cashier)
        ->postJson('/attendances/clock-in', [
            'branch_id' => $branch->id,
            'latitude' => -6.5885000,
            'longitude' => 110.6684000,
            'photo' => UploadedFile::fake()->image('selfie-in.jpg', 640, 480),
            'notes' => 'Hadir shift pagi',
        ])
        ->assertCreated()
        ->assertJsonPath('data.clock_in_status', Attendance::STATUS_ON_TIME)
        ->assertJsonPath('data.late_minutes', 0)
        ->assertJsonPath('data.scheduled_start_time', '09:00')
        ->assertJsonPath('data.scheduled_end_time', '17:00');

    $attendanceId = $clockInResponse->json('data.id');
    $attendance = Attendance::query()->findOrFail($attendanceId);

    expect($attendance->clock_in_distance_meters)->toBeLessThanOrEqual(100.0)
        ->and(Storage::disk('local')->exists($attendance->clock_in_photo_path))->toBeTrue();

    // Duplicate clock-in on the same day is rejected
    $this->actingAs($cashier)
        ->postJson('/attendances/clock-in', [
            'branch_id' => $branch->id,
            'latitude' => -6.5888000,
            'longitude' => 110.6684000,
            'photo' => UploadedFile::fake()->image('selfie-dup.jpg', 640, 480),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('attendance');

    // Clock out at 17:10 WIB (~22m from branch center) -> ON_TIME
    $this->travelTo(CarbonImmutable::parse('2026-12-17 17:10:00', 'Asia/Jakarta'));

    $this->actingAs($cashier)
        ->postJson('/attendances/clock-out', [
            'branch_id' => $branch->id,
            'latitude' => -6.5886000,
            'longitude' => 110.6684000,
            'photo' => UploadedFile::fake()->image('selfie-out.jpg', 640, 480),
            'notes' => 'Selesai shift',
        ])
        ->assertOk()
        ->assertJsonPath('data.clock_out_status', Attendance::STATUS_ON_TIME)
        ->assertJsonPath('data.early_leave_minutes', 0)
        ->assertJsonPath('data.work_duration_minutes', 495);

    $attendance->refresh();
    expect(Storage::disk('local')->exists($attendance->clock_out_photo_path))->toBeTrue();

    // Employee can access their own selfie photo, other regular employee cannot, owner can
    $this->actingAs($cashier)
        ->get("/attendances/{$attendance->id}/photo/clock-in")
        ->assertOk();

    $this->actingAs($fixture['otherEmployee'])
        ->get("/attendances/{$attendance->id}/photo/clock-in")
        ->assertForbidden();

    $this->actingAs($fixture['owner'])
        ->get("/attendances/{$attendance->id}/photo/clock-in")
        ->assertOk();
});

test('employee cannot clock in or clock out beyond 100m radius from branch', function () {
    Storage::fake('local');
    $fixture = createAttendanceFixture();
    $cashier = $fixture['cashier'];
    $branch = $fixture['branch'];

    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:15:00', 'Asia/Jakarta'));

    // ~155m north of branch -> rejected
    $this->actingAs($cashier)
        ->postJson('/attendances/clock-in', [
            'branch_id' => $branch->id,
            'latitude' => -6.5874000,
            'longitude' => 110.6684000,
            'photo' => UploadedFile::fake()->image('far-in.jpg', 640, 480),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('location');

    expect(Attendance::query()->count())->toBe(0);

    // Clock in inside radius at 09:15 -> LATE (15 minutes)
    $this->actingAs($cashier)
        ->postJson('/attendances/clock-in', [
            'branch_id' => $branch->id,
            'latitude' => -6.5888000,
            'longitude' => 110.6684000,
            'photo' => UploadedFile::fake()->image('near-in.jpg', 640, 480),
        ])
        ->assertCreated()
        ->assertJsonPath('data.clock_in_status', Attendance::STATUS_LATE)
        ->assertJsonPath('data.late_minutes', 15);

    // Try clocking out ~220m away -> rejected
    $this->travelTo(CarbonImmutable::parse('2026-12-17 16:30:00', 'Asia/Jakarta'));

    $this->actingAs($cashier)
        ->postJson('/attendances/clock-out', [
            'branch_id' => $branch->id,
            'latitude' => -6.5868000,
            'longitude' => 110.6684000,
            'photo' => UploadedFile::fake()->image('far-out.jpg', 640, 480),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('location');

    // Clock out inside radius at 16:30 -> EARLY_LEAVE (30 minutes)
    $this->actingAs($cashier)
        ->postJson('/attendances/clock-out', [
            'branch_id' => $branch->id,
            'latitude' => -6.5888000,
            'longitude' => 110.6684000,
            'photo' => UploadedFile::fake()->image('near-out.jpg', 640, 480),
        ])
        ->assertOk()
        ->assertJsonPath('data.clock_out_status', Attendance::STATUS_EARLY_LEAVE)
        ->assertJsonPath('data.early_leave_minutes', 30);
});

test('attendance is rejected if branch coordinates are missing or user has no branch access', function () {
    Storage::fake('local');
    $fixture = createAttendanceFixture();
    $company = $fixture['company'];
    $cashier = $fixture['cashier'];

    $branchNoCoords = Branch::factory()->create([
        'company_id' => $company->id,
        'code' => 'NOCOORD',
        'latitude' => null,
        'longitude' => null,
        'is_active' => true,
    ]);

    UserBranchAccess::query()->create([
        'user_id' => $cashier->id,
        'branch_id' => $branchNoCoords->id,
        'role_id' => $fixture['roles']->get('CASHIER')->id,
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($cashier)
        ->postJson('/attendances/clock-in', [
            'branch_id' => $branchNoCoords->id,
            'latitude' => -6.5888,
            'longitude' => 110.6684,
            'photo' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('location');

    $unassignedBranch = Branch::factory()->create([
        'company_id' => $company->id,
        'code' => 'OTHER-BR',
        'latitude' => -6.5888,
        'longitude' => 110.6684,
        'is_active' => true,
    ]);

    $this->actingAs($cashier)
        ->postJson('/attendances/clock-in', [
            'branch_id' => $unassignedBranch->id,
            'latitude' => -6.5888,
            'longitude' => 110.6684,
            'photo' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('branch_id');
});

test('owner can view team attendance recap and export csv while regular cashier cannot', function () {
    Storage::fake('local');
    $fixture = createAttendanceFixture();
    $cashier = $fixture['cashier'];
    $owner = $fixture['owner'];
    $branch = $fixture['branch'];

    $this->travelTo(CarbonImmutable::parse('2026-12-17 08:50:00', 'Asia/Jakarta'));

    $this->actingAs($cashier)
        ->postJson('/attendances/clock-in', [
            'branch_id' => $branch->id,
            'latitude' => -6.5888,
            'longitude' => 110.6684,
            'photo' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
        ])
        ->assertCreated();

    // Cashier can view own attendance page, cannot export team CSV
    $this->actingAs($cashier)
        ->getJson('/attendances')
        ->assertOk()
        ->assertJsonPath('data.canViewAll', false)
        ->assertJsonPath('data.teamAttendances', null);

    $this->actingAs($cashier)
        ->get('/attendances/export')
        ->assertForbidden();

    // Owner sees team recap and can export CSV
    $this->actingAs($owner)
        ->getJson('/attendances')
        ->assertOk()
        ->assertJsonPath('data.canViewAll', true)
        ->assertJsonPath('data.teamSummary.total', 1)
        ->assertJsonPath('data.teamSummary.on_time', 1);

    $export = $this->actingAs($owner)
        ->get('/attendances/export?date_from=2026-12-17&date_to=2026-12-17')
        ->assertOk();

    expect($export->streamedContent())
        ->toContain($cashier->name)
        ->toContain('JPR-01')
        ->toContain('ON_TIME');
});
