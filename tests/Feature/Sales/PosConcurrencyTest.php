<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

test('concurrent pos checkouts cannot double sell the same imei or oversell quantity stock', function () {
    $tempSqlite = storage_path('framework/testing/pos_concurrency_'.uniqid().'.sqlite');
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

$company = App\Models\Company::factory()->create(['code' => 'CONC-POS']);
$branch = App\Models\Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR01']);
$wh = App\Models\Warehouse::factory()->ofType(App\Enums\WarehouseType::STORE)->create(['branch_id' => $branch->id, 'code' => 'STORE01']);
$cashier = App\Models\User::factory()->forCompany($company)->admin()->create();
$finance = $app->make(App\Services\Finance\CoreFinanceBootstrapService::class)->ensureForCompany($company);

$cat = App\Models\Category::factory()->create(['company_id' => $company->id]);
$unit = App\Models\Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);

$serProduct = App\Models\Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
$serVariant = App\Models\ProductVariant::factory()->create(['product_id' => $serProduct->id, 'unit_id' => $unit->id]);

$qtyProduct = App\Models\Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
$qtyVariant = App\Models\ProductVariant::factory()->create(['product_id' => $qtyProduct->id, 'unit_id' => $unit->id]);

$ledger = $app->make(App\Services\Inventory\StockLedgerService::class);
$ledger->postMovement($company, $branch, $cashier, App\Enums\StockMovementType::RECEIPT, [
    [
        'product_variant_id' => $serVariant->id,
        'to_warehouse_id' => $wh->id,
        'quantity' => '1',
        'unit_cost' => '10000000.00',
        'new_serials' => [['imei1' => '359999999999991']],
    ],
    [
        'product_variant_id' => $qtyVariant->id,
        'to_warehouse_id' => $wh->id,
        'quantity' => '2',
        'unit_cost' => '50000.00',
    ],
]);

$serial = App\Models\ProductSerial::query()->where('imei1', '359999999999991')->firstOrFail();

echo json_encode([
    'company_id' => $company->id,
    'branch_id' => $branch->id,
    'warehouse_id' => $wh->id,
    'cashier_id' => $cashier->id,
    'cash_method_id' => $finance['payment_methods']['CASH']->id,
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

        $workerCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout=10000;');

$ids = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);
$workerId = $argv[2];

$company = App\Models\Company::findOrFail($ids['company_id']);
$branch = App\Models\Branch::findOrFail($ids['branch_id']);
$wh = App\Models\Warehouse::findOrFail($ids['warehouse_id']);
$cashier = App\Models\User::findOrFail($ids['cashier_id']);
$pos = $app->make(App\Services\Sales\PosSaleService::class);

$result = ['imei_sold' => false, 'qty_sold' => false];

try {
    $pos->checkout($company, $branch, $wh, $cashier, [
        'idempotency_key' => "conc-imei-{$workerId}",
        'items' => [[
            'product_variant_id' => $ids['ser_variant_id'],
            'quantity' => '1',
            'unit_price' => '12000000.00',
            'serial_ids' => [$ids['serial_id']],
        ]],
        'payments' => [[
            'payment_method_id' => $ids['cash_method_id'],
            'amount' => '12000000.00',
        ]],
    ]);
    $result['imei_sold'] = true;
} catch (Illuminate\Validation\ValidationException) {
    $result['imei_sold'] = false;
}

try {
    $pos->checkout($company, $branch, $wh, $cashier, [
        'idempotency_key' => "conc-qty-{$workerId}",
        'items' => [[
            'product_variant_id' => $ids['qty_variant_id'],
            'quantity' => '1',
            'unit_price' => '100000.00',
        ]],
        'payments' => [[
            'payment_method_id' => $ids['cash_method_id'],
            'amount' => '100000.00',
        ]],
    ]);
    $result['qty_sold'] = true;
} catch (Illuminate\Validation\ValidationException) {
    $result['qty_sold'] = false;
}

echo json_encode($result);
PHP;

        $processes = [];
        for ($i = 0; $i < 5; $i++) {
            $proc = new Process(
                ['php', '-r', $workerCode, '--', json_encode($ids), (string) $i],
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

        expect($imeiSuccesses)->toBe(1)
            ->and($qtySuccesses)->toBe(2);
    } finally {
        @unlink($tempSqlite);
        @unlink($tempSqlite.'-wal');
        @unlink($tempSqlite.'-shm');
    }
});
