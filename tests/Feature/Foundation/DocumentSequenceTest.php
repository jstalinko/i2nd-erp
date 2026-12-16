<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSequence;
use App\Services\Foundation\DocumentSequenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

test('document sequence generates sequential unique numbers per branch and period', function () {
    $service = app(DocumentSequenceService::class);
    $company = Company::factory()->create();
    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'JKT-01']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BDG-01']);

    $first = $service->nextNumber($company, 'SALE_INVOICE', 'INV', $branchA, '202612', 5);
    $second = $service->nextNumber($company, 'SALE_INVOICE', 'INV', $branchA, '202612', 5);
    $otherBranch = $service->nextNumber($company, 'SALE_INVOICE', 'INV', $branchB, '202612', 5);
    $otherPeriod = $service->nextNumber($company, 'SALE_INVOICE', 'INV', $branchA, '202701', 5);

    expect($first->formattedNumber)->toBe('INV-JKT-01-202612-00001')
        ->and($second->formattedNumber)->toBe('INV-JKT-01-202612-00002')
        ->and($otherBranch->formattedNumber)->toBe('INV-BDG-01-202612-00001')
        ->and($otherPeriod->formattedNumber)->toBe('INV-JKT-01-202701-00001');
});

test('company-level sequence with null branch uses null-safe unique key without duplicate rows', function () {
    $service = app(DocumentSequenceService::class);
    $company = Company::factory()->create();

    $first = $service->nextNumber($company, 'JOURNAL_ENTRY', 'JRN', null, '202612', 6);
    $second = $service->nextNumber($company, 'JOURNAL_ENTRY', 'JRN', null, '202612', 6);

    expect($first->formattedNumber)->toBe('JRN-202612-000001')
        ->and($second->formattedNumber)->toBe('JRN-202612-000002')
        ->and(DocumentSequence::query()->where('company_id', $company->id)->whereNull('branch_id')->count())->toBe(1);
});

test('document sequence rejects inactive company inactive branch and cross-company branch', function () {
    $service = app(DocumentSequenceService::class);
    $inactiveCompany = Company::factory()->inactive()->create();
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $inactiveBranch = Branch::factory()->inactive()->create(['company_id' => $companyA->id]);
    $branchB = Branch::factory()->create(['company_id' => $companyB->id]);

    expect(fn () => $service->nextNumber($inactiveCompany, 'SALE_INVOICE', 'INV'))
        ->toThrow(ValidationException::class);

    expect(fn () => $service->nextNumber($companyA, 'SALE_INVOICE', 'INV', $inactiveBranch))
        ->toThrow(ValidationException::class);

    expect(fn () => $service->nextNumber($companyA, 'SALE_INVOICE', 'INV', $branchB))
        ->toThrow(ValidationException::class);
});

test('document sequence does not produce duplicate numbers under parallel process requests', function () {
    $tempSqlite = storage_path('framework/testing/sequence_concurrency_'.uniqid().'.sqlite');
    @unlink($tempSqlite);
    touch($tempSqlite);

    try {
        config([
            'database.connections.concurrency_sqlite' => [
                'driver' => 'sqlite',
                'database' => $tempSqlite,
                'prefix' => '',
                'foreign_key_constraints' => true,
                'busy_timeout' => 10000,
                'journal_mode' => 'WAL',
            ],
        ]);

        // Run migrations on the shared temporary sqlite database
        $migrateProcess = new Process(
            ['php', 'artisan', 'migrate', '--force'],
            base_path(),
            [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => $tempSqlite,
            ]
        );
        $migrateProcess->mustRun();

        // Seed 1 company + 1 branch on the shared sqlite database
        $seedCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::statement('PRAGMA journal_mode=WAL;');
Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout=10000;');
$company = App\Models\Company::factory()->create(['code' => 'CONC']);
$branch = App\Models\Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR01']);
echo json_encode(['company_id' => $company->id, 'branch_id' => $branch->id]);
PHP;

        $seedProcess = new Process(
            ['php', '-r', $seedCode],
            base_path(),
            [
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => $tempSqlite,
            ]
        );
        $seedProcess->mustRun();
        $ids = json_decode(trim($seedProcess->getOutput()), true, 512, JSON_THROW_ON_ERROR);

        $workerCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout=10000;');
$company = App\Models\Company::findOrFail((int) $argv[1]);
$branch = App\Models\Branch::findOrFail((int) $argv[2]);
$service = $app->make(App\Services\Foundation\DocumentSequenceService::class);
$generated = [];
for ($i = 0; $i < 5; $i++) {
    $generated[] = $service->nextNumber($company, 'SALE_INVOICE', 'INV', $branch, '202612', 5)->formattedNumber;
}
echo json_encode($generated);
PHP;

        $processes = [];
        $workerCount = 6;
        for ($w = 0; $w < $workerCount; $w++) {
            $process = new Process(
                ['php', '-r', $workerCode, '--', (string) $ids['company_id'], (string) $ids['branch_id']],
                base_path(),
                [
                    'APP_ENV' => 'testing',
                    'DB_CONNECTION' => 'sqlite',
                    'DB_DATABASE' => $tempSqlite,
                ]
            );
            $process->start();
            $processes[] = $process;
        }

        $allNumbers = [];
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
            $batch = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
            $allNumbers = array_merge($allNumbers, $batch);
        }

        expect($allNumbers)->toHaveCount($workerCount * 5)
            ->and(array_unique($allNumbers))->toHaveCount($workerCount * 5);
    } finally {
        @unlink($tempSqlite);
        @unlink($tempSqlite.'-wal');
        @unlink($tempSqlite.'-shm');
    }
});
