<?php

use App\Enums\ProductCondition;
use App\Enums\SerialStatus;
use App\Enums\UsedPhonePurchaseStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\UsedPhonePurchase;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Identity\RbacCatalogService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('used phone procurement enforces price approval duplicate imei rejection qc gate finance payment and immutability', function () {
    Storage::fake('local');

    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $storeWhA = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchA->id, 'code' => 'STORE-A']);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();
    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $managerB = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerB->id,
        'branch_id' => $branchB->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $seller = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Dedi Pratama']);

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $hpProduct = Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $hpVariant = ProductVariant::factory()->create(['product_id' => $hpProduct->id, 'unit_id' => $unit->id, 'sku' => 'IP13P-256-USD']);

    $cash = $finance['payment_methods']['CASH'];

    // 1. Create deal above threshold (default 5,000,000) -> status PENDING_APPROVAL, unit NOT in stock yet!
    $photo = UploadedFile::fake()->create('used-iphone.jpg', 100, 'image/jpeg');
    $this->actingAs($managerA)
        ->post('/used-phones', [
            'branch_id' => $branchA->id,
            'customer_id' => $seller->id,
            'purchase_date' => '2026-12-17',
            'items' => [[
                'product_variant_id' => $hpVariant->id,
                'target_warehouse_id' => $storeWhA->id,
                'imei1' => '355555555555551',
                'brand' => 'Apple',
                'model' => 'iPhone 13 Pro',
                'storage' => '256GB',
                'color' => 'Graphite',
                'condition_grade' => 'GOOD',
                'functional_test' => ['screen' => true, 'camera' => true],
                'cosmetic_notes' => 'Baret halus di bezel',
                'inspection_result' => 'PASS',
                'offered_price' => '7500000.00',
                'agreed_price' => '7800000.00',
            ]],
            'photos' => [$photo],
        ])
        ->assertRedirect();

    $purchase = UsedPhonePurchase::query()->with(['items', 'attachments'])->firstOrFail();
    expect($purchase->status)->toBe(UsedPhonePurchaseStatus::PENDING_APPROVAL)
        ->and($purchase->attachments)->toHaveCount(1)
        ->and(ProductSerial::query()->where('imei1', '355555555555551')->exists())->toBeFalse();

    // AC #1: Duplicate IMEI in another open used phone purchase is rejected!
    $this->actingAs($managerA)
        ->postJson('/used-phones', [
            'branch_id' => $branchA->id,
            'customer_id' => $seller->id,
            'items' => [[
                'product_variant_id' => $hpVariant->id,
                'target_warehouse_id' => $storeWhA->id,
                'imei1' => '355555555555551',
                'brand' => 'Apple',
                'model' => 'iPhone 13 Pro',
                'condition_grade' => 'GOOD',
                'inspection_result' => 'PASS',
                'offered_price' => '7000000.00',
                'agreed_price' => '7000000.00',
            ]],
        ])
        ->assertUnprocessable();

    // Cannot post before price approval
    $this->actingAs($managerA)
        ->postJson("/used-phones/{$purchase->id}/post", ['payment_method_id' => $cash->id])
        ->assertUnprocessable();

    // 2. Approve price & Post/Pay
    $this->actingAs($managerA)->postJson("/used-phones/{$purchase->id}/approve")->assertOk();
    $this->actingAs($managerA)->postJson("/used-phones/{$purchase->id}/post", ['payment_method_id' => $cash->id])->assertOk();

    $purchase->refresh()->load(['items.serial', 'journal.lines']);
    $item = $purchase->items->firstOrFail();
    $serial = $item->serial;

    // AC #3 & #5: Posted unit has condition USED, unit_cost = agreed_price, and status RECEIVED (QC gate — NOT AVAILABLE yet!)
    expect($purchase->status)->toBe(UsedPhonePurchaseStatus::POSTED)
        ->and($serial)->not->toBeNull()
        ->and($serial->condition)->toBe(ProductCondition::USED)
        ->and((string) $serial->unit_cost)->toBe('7800000.00')
        ->and($serial->status)->toBe(SerialStatus::RECEIVED);

    // AC #4: Finance payment OUT & balanced journal recorded
    $payment = Payment::query()
        ->where('reference_type', UsedPhonePurchase::class)
        ->where('reference_id', $purchase->id)
        ->firstOrFail();
    expect($payment->direction)->toBe(Payment::DIRECTION_OUT)
        ->and((string) $payment->amount)->toBe('7800000.00');

    $debit = BigDecimal::zero()->toScale(2);
    $credit = BigDecimal::zero()->toScale(2);
    foreach ($purchase->journal->lines as $l) {
        $debit = $debit->plus(BigDecimal::of((string) $l->debit))->toScale(2);
        $credit = $credit->plus(BigDecimal::of((string) $l->credit))->toScale(2);
    }
    expect((string) $debit)->toBe('7800000.00')
        ->and((string) $credit)->toBe('7800000.00');

    // Posted purchase is immutable
    expect(fn () => $purchase->update(['notes' => 'tamper']))->toThrow(DomainException::class);
    expect(fn () => $purchase->delete())->toThrow(DomainException::class);

    // Release from QC -> serial transitions RECEIVED -> AVAILABLE!
    $this->actingAs($managerA)->postJson("/used-phones/{$purchase->id}/items/{$item->id}/release-qc")->assertOk();
    expect($serial->refresh()->status)->toBe(SerialStatus::AVAILABLE);

    // AC #1 (post-inventory): Duplicate IMEI against inventory is still rejected!
    $this->actingAs($managerA)
        ->postJson('/used-phones', [
            'branch_id' => $branchA->id,
            'customer_id' => $seller->id,
            'items' => [[
                'product_variant_id' => $hpVariant->id,
                'target_warehouse_id' => $storeWhA->id,
                'imei1' => '355555555555551',
                'brand' => 'Apple',
                'model' => 'iPhone 13 Pro',
                'condition_grade' => 'GOOD',
                'inspection_result' => 'PASS',
                'offered_price' => '7000000.00',
                'agreed_price' => '7000000.00',
            ]],
        ])
        ->assertUnprocessable();

    // AC #2: Another deal can be rejected BEFORE payment without creating stock or payment
    $rejRes = $this->actingAs($managerA)
        ->postJson('/used-phones', [
            'branch_id' => $branchA->id,
            'customer_id' => $seller->id,
            'items' => [[
                'product_variant_id' => $hpVariant->id,
                'target_warehouse_id' => $storeWhA->id,
                'imei1' => '355555555555552',
                'brand' => 'Apple',
                'model' => 'iPhone 13 Pro',
                'condition_grade' => 'FAIR',
                'inspection_result' => 'PASS_WITH_NOTES',
                'offered_price' => '4000000.00',
                'agreed_price' => '4500000.00',
            ]],
        ])
        ->assertCreated();

    $rejPurchaseId = (int) $rejRes->json('data.id');
    $this->actingAs($managerA)
        ->postJson("/used-phones/{$rejPurchaseId}/reject", ['reason' => 'Harga tidak disepakati penjual'])
        ->assertOk();

    expect(UsedPhonePurchase::query()->findOrFail($rejPurchaseId)->status)->toBe(UsedPhonePurchaseStatus::REJECTED)
        ->and(ProductSerial::query()->where('imei1', '355555555555552')->exists())->toBeFalse();

    // Branch isolation: Branch B manager cannot view Branch A used phone purchase or its attachment
    $att = $purchase->attachments->firstOrFail();
    $this->actingAs($managerB)->getJson("/used-phones/{$purchase->id}")->assertForbidden();
    $this->actingAs($managerB)->get("/used-phones/{$purchase->id}/attachments/{$att->id}")->assertForbidden();

    // Authorized attachment & UI smoke checks
    $this->actingAs($managerA)->get("/used-phones/{$purchase->id}/attachments/{$att->id}")->assertOk();
    $this->actingAs($owner)->get('/used-phones')->assertOk();
    $this->actingAs($owner)->get('/used-phones/create')->assertOk();
    $this->actingAs($owner)->get("/used-phones/{$purchase->id}")->assertOk();
});
