<?php

use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('technicians only see tickets according to access and intake photos are served securely to authorized users', function () {
    Storage::fake('local');

    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();
    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $tech1A = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $tech1A->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('TECHNICIAN')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $tech2A = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $tech2A->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('TECHNICIAN')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $techB = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $techB->id,
        'branch_id' => $branchB->id,
        'role_id' => $roles->get('TECHNICIAN')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $customer = Customer::factory()->create(['company_id' => $company->id]);

    // Manager A creates ticket in Branch A assigned to tech1A with intake photo
    $photo = UploadedFile::fake()->create('intake-front.jpg', 120, 'image/jpeg');
    $res1 = $this->actingAs($managerA)
        ->post('/service/tickets', [
            'branch_id' => $branchA->id,
            'customer_id' => $customer->id,
            'device_model' => 'Samsung S23',
            'complaint' => 'Mati total',
            'physical_condition' => 'Mulus',
            'assigned_technician_id' => $tech1A->id,
            'photos' => [$photo],
        ])
        ->assertRedirect();

    $ticketA1 = ServiceTicket::query()->with('attachments')->firstOrFail();
    expect($ticketA1->attachments)->toHaveCount(1);
    /** @var Attachment $attachment */
    $attachment = $ticketA1->attachments->firstOrFail();
    Storage::disk('local')->assertExists($attachment->path);

    // Owner creates ticket in Branch B assigned to techB (AC #1: all branches can create tickets)
    $this->actingAs($owner)
        ->postJson('/service/tickets', [
            'branch_id' => $branchB->id,
            'customer_id' => $customer->id,
            'device_model' => 'iPhone 14',
            'complaint' => 'Baterai kembung',
            'physical_condition' => 'Backdoor terangkat',
            'assigned_technician_id' => $techB->id,
        ])
        ->assertCreated();

    $ticketB = ServiceTicket::query()->where('branch_id', $branchB->id)->firstOrFail();
    expect($ticketB->ticket_number)->not->toBe($ticketA1->ticket_number);

    // AC #4 & #7: tech1A CAN view ticketA1 and its attachment, CANNOT view ticketB
    $this->actingAs($tech1A)->getJson("/service/tickets/{$ticketA1->id}")->assertOk();
    $this->actingAs($tech1A)->get("/service/tickets/{$ticketA1->id}/attachments/{$attachment->id}")->assertOk();
    $this->actingAs($tech1A)->getJson('/service/tickets')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($tech1A)->getJson("/service/tickets/{$ticketB->id}")->assertForbidden();

    // tech2A (different technician in same branch) CANNOT view ticketA1 or its photo!
    $this->actingAs($tech2A)->getJson("/service/tickets/{$ticketA1->id}")->assertForbidden();
    $this->actingAs($tech2A)->get("/service/tickets/{$ticketA1->id}/attachments/{$attachment->id}")->assertForbidden();
    $this->actingAs($tech2A)->getJson('/service/tickets')->assertOk()->assertJsonCount(0, 'data');

    // Manager A sees all tickets in Branch A, NOT Branch B
    $this->actingAs($managerA)->getJson("/service/tickets/{$ticketA1->id}")->assertOk();
    $this->actingAs($managerA)->getJson("/service/tickets/{$ticketB->id}")->assertForbidden();

    // UI smoke checks
    $this->actingAs($owner)->get('/service/tickets')->assertOk();
    $this->actingAs($owner)->get('/service/tickets/create')->assertOk();
    $this->actingAs($owner)->get("/service/tickets/{$ticketA1->id}")->assertOk();
});
