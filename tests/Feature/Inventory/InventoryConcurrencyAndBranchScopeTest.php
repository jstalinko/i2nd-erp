<?php

use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

test('concurrent sales cannot sell the same serialized IMEI twice or oversell quantity stock', function () {
    $tempSqlite = storage_path('framework/testing/inventory_concurrency_'.uniqid().'.sqlite');
    @unlink($tempSqlite);
    touch($tempSqlite);

    try {
        (new Process(
            ['php', 'artisan', 'migrate', '--force'],
            base_path(),
            ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $tempSqlite]
        ))->mustRun();

        $seedCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::statement('PRAGMA journal_mode=WAL;');
Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout=10000;');

$company = App\Models\Company::factory()->create(['code' => 'CONC-INV']);
$branch = App\Models\Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR01']);
$wh = App\Models\Warehouse::factory()->ofType(App\Enums\WarehouseType::STORE)->create(['branch_id' => $branch->id, 'code' => 'WH01']);
$user = App\Models\User::factory()->forCompany($company)->admin()->create();
$cat = App\Models\Category::factory()->create(['company_id' => $company->id]);
$unit = App\Models\Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);

$serProduct = App\Models\Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
$serVariant = App\Models\ProductVariant::factory()->create(['product_id' => $serProduct->id, 'unit_id' => $unit->id]);

$qtyProduct = App\Models\Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
$qtyVariant = App\Models\ProductVariant::factory()->create(['product_id' => $qtyProduct->id, 'unit_id' => $unit->id]);

$ledger = $app->make(App\Services\Inventory\StockLedgerService::class);
$ledger->postMovement($company, $branch, $user, App\Enums\StockMovementType::RECEIPT, [
    [
        'product_variant_id' => $serVariant->id,
        'to_warehouse_id' => $wh->id,
        'quantity' => '1',
        'unit_cost' => '10000000.00',
        'new_serials' => [['imei1' => '358888888888881']],
    ],
    [
        'product_variant_id' => $qtyVariant->id,
        'to_warehouse_id' => $wh->id,
        'quantity' => '3',
        'unit_cost' => '50000.00',
    ],
]);

$serial = App\Models\ProductSerial::query()->where('imei1', '358888888888881')->firstOrFail();

echo json_encode([
    'company_id' => $company->id,
    'branch_id' => $branch->id,
    'warehouse_id' => $wh->id,
    'user_id' => $user->id,
    'ser_variant_id' => $serVariant->id,
    'serial_id' => $serial->id,
    'qty_variant_id' => $qtyVariant->id,
]);
PHP;

        $seedProc = new Process(
            ['php', '-r', $seedCode],
            base_path(),
            ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $tempSqlite]
        );
        $seedProc->mustRun();
        $ids = json_decode(trim($seedProc->getOutput()), true, 512, JSON_THROW_ON_ERROR);

        // 5 parallel workers all try to sell the SAME 1 IMEI AND 1 unit of a 3-unit quantity item
        $workerCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout=10000;');

$ids = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);
$company = App\Models\Company::findOrFail($ids['company_id']);
$branch = App\Models\Branch::findOrFail($ids['branch_id']);
$user = App\Models\User::findOrFail($ids['user_id']);
$ledger = $app->make(App\Services\Inventory\StockLedgerService::class);

$result = ['imei_sold' => false, 'qty_sold' => false];

try {
    $ledger->postMovement($company, $branch, $user, App\Enums\StockMovementType::SALE, [[
        'product_variant_id' => $ids['ser_variant_id'],
        'from_warehouse_id' => $ids['warehouse_id'],
        'quantity' => '1',
        'serial_ids' => [$ids['serial_id']],
    ]]);
    $result['imei_sold'] = true;
} catch (Illuminate\Validation\ValidationException) {
    $result['imei_sold'] = false;
}

try {
    $ledger->postMovement($company, $branch, $user, App\Enums\StockMovementType::SALE, [[
        'product_variant_id' => $ids['qty_variant_id'],
        'from_warehouse_id' => $ids['warehouse_id'],
        'quantity' => '1',
    ]]);
    $result['qty_sold'] = true;
} catch (Illuminate\Validation\ValidationException) {
    $result['qty_sold'] = false;
}

echo json_encode($result);
PHP;

        $processes = [];
        for ($i = 0; $i < 5; $i++) {
            $proc = new Process(
                ['php', '-r', $workerCode, '--', json_encode($ids)],
                base_path(),
                ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $tempSqlite]
            );
            $proc->start();
            $processes[] = $proc;
        }

        $imeiSuccesses = 0;
        $qtySuccesses = 0;

        foreach ($processes as $proc) {
            $proc->wait();
            expect($proc->isSuccessful())->toBeTrue($proc->getErrorOutput());
            $res = json_decode(trim($proc->getOutput()), true, 512, JSON_THROW_ON_ERROR);
            if ($res['imei_sold']) {
                $imeiSuccesses++;
            }
            if ($res['qty_sold']) {
                $qtySuccesses++;
            }
        }

        // Exactly 1 worker sold the unique IMEI, and exactly 3 workers sold the 3-unit quantity stock!
        expect($imeiSuccesses)->toBe(1)
            ->and($qtySuccesses)->toBe(3);
    } finally {
        @unlink($tempSqlite);
        @unlink($tempSqlite.'-wal');
        @unlink($tempSqlite.'-shm');
    }
});

test('branch authorization blocks viewing balances serials and movements of another branch', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $whA = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchA->id]);
    $whB = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchB->id]);

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $product = Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

    $ledger = app(StockLedgerService::class);

    $movementA = $ledger->postMovement($company, $branchA, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $variant->id,
        'to_warehouse_id' => $whA->id,
        'quantity' => '1',
        'new_serials' => [['imei1' => '357777777777771']],
    ]]);

    $movementB = $ledger->postMovement($company, $branchB, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $variant->id,
        'to_warehouse_id' => $whB->id,
        'quantity' => '1',
        'new_serials' => [['imei1' => '357777777777772']],
    ]]);

    $serialA = ProductSerial::query()->where('imei1', '357777777777771')->firstOrFail();
    $serialB = ProductSerial::query()->where('imei1', '357777777777772')->firstOrFail();

    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    // Allowed on Branch A
    $this->actingAs($managerA)->getJson("/inventory/movements/{$movementA->id}")->assertOk();
    $this->actingAs($managerA)->getJson("/inventory/serials/{$serialA->id}")->assertOk();
    $this->actingAs($managerA)->getJson('/inventory/balances')->assertOk()->assertJsonCount(1, 'data');

    // Denied on Branch B
    $this->actingAs($managerA)->getJson("/inventory/movements/{$movementB->id}")->assertForbidden();
    $this->actingAs($managerA)->getJson("/inventory/serials/{$serialB->id}")->assertForbidden();
    $this->actingAs($managerA)->getJson('/inventory/serials/scan?code=357777777777772')->assertNotFound();
    $this->actingAs($managerA)->patchJson('/inventory/balances/threshold', [
        'warehouse_id' => $whB->id,
        'product_variant_id' => $variant->id,
        'low_stock_threshold' => '5',
    ])->assertForbidden();
});
