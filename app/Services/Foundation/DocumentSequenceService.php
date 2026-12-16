<?php

namespace App\Services\Foundation;

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSequence;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class DocumentSequenceService
{
    private const MAX_ATTEMPTS = 10;

    public function nextNumber(
        Company $company,
        string $documentType,
        string $prefix,
        ?Branch $branch = null,
        ?string $periodKey = null,
        int $padding = 5,
    ): GeneratedDocumentNumber {
        $normalizedType = strtoupper(trim($documentType));
        $normalizedPrefix = strtoupper(trim($prefix));
        $resolvedPeriodKey = $periodKey !== null && trim($periodKey) !== ''
            ? strtoupper(trim($periodKey))
            : now('UTC')->format('Ym');

        if ($normalizedType === '' || $normalizedPrefix === '') {
            throw ValidationException::withMessages([
                'document_type' => 'Tipe dokumen dan prefix wajib diisi.',
            ]);
        }

        if ($padding < 1 || $padding > 12) {
            throw ValidationException::withMessages([
                'padding' => 'Padding nomor dokumen harus di antara 1 sampai 12.',
            ]);
        }

        if (! $company->is_active) {
            throw ValidationException::withMessages([
                'company_id' => 'Perusahaan nonaktif tidak dapat membuat nomor dokumen baru.',
            ]);
        }

        if ($branch !== null) {
            if ((int) $branch->company_id !== (int) $company->id) {
                throw ValidationException::withMessages([
                    'branch_id' => 'Cabang tidak termasuk dalam perusahaan yang dipilih.',
                ]);
            }

            if (! $branch->is_active) {
                throw ValidationException::withMessages([
                    'branch_id' => 'Cabang nonaktif tidak dapat digunakan untuk transaksi baru.',
                ]);
            }
        }

        $branchScopeKey = $branch !== null ? (int) $branch->id : 0;

        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return DB::transaction(function () use (
                    $company,
                    $branch,
                    $branchScopeKey,
                    $normalizedType,
                    $normalizedPrefix,
                    $resolvedPeriodKey,
                    $padding,
                ): GeneratedDocumentNumber {
                    $sequence = $this->lockOrCreateSequence(
                        $company,
                        $branch,
                        $branchScopeKey,
                        $normalizedType,
                        $normalizedPrefix,
                        $resolvedPeriodKey,
                        $padding,
                    );

                    $sequence->current_number = (int) $sequence->current_number + 1;
                    $sequence->save();

                    $formattedSequence = str_pad(
                        (string) $sequence->current_number,
                        (int) $sequence->padding,
                        '0',
                        STR_PAD_LEFT
                    );

                    $parts = [$sequence->prefix];
                    if ($branch !== null) {
                        $parts[] = strtoupper($branch->code);
                    }
                    $parts[] = $sequence->period_key;
                    $parts[] = $formattedSequence;

                    return new GeneratedDocumentNumber(
                        sequenceId: (int) $sequence->id,
                        number: (int) $sequence->current_number,
                        formattedNumber: implode('-', $parts),
                        documentType: $sequence->document_type,
                        prefix: $sequence->prefix,
                        periodKey: $sequence->period_key,
                    );
                }, 5);
            } catch (DeadlockException|QueryException $exception) {
                if (DB::transactionLevel() > 0 || $attempt >= self::MAX_ATTEMPTS || ! $this->isRetryableLockException($exception)) {
                    throw $exception;
                }

                usleep(random_int(10_000, 40_000));
            }
        }
    }

    private function lockOrCreateSequence(
        Company $company,
        ?Branch $branch,
        int $branchScopeKey,
        string $documentType,
        string $prefix,
        string $periodKey,
        int $padding,
    ): DocumentSequence {
        $sequence = DocumentSequence::query()
            ->where('company_id', $company->id)
            ->where('branch_scope_key', $branchScopeKey)
            ->where('document_type', $documentType)
            ->where('period_key', $periodKey)
            ->lockForUpdate()
            ->first();

        if ($sequence !== null) {
            return $sequence;
        }

        $now = now('UTC');

        DocumentSequence::query()->insertOrIgnore([
            'company_id' => $company->id,
            'branch_id' => $branch?->id,
            'branch_scope_key' => $branchScopeKey,
            'document_type' => $documentType,
            'prefix' => $prefix,
            'period_key' => $periodKey,
            'current_number' => 0,
            'padding' => $padding,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var DocumentSequence $locked */
        $locked = DocumentSequence::query()
            ->where('company_id', $company->id)
            ->where('branch_scope_key', $branchScopeKey)
            ->where('document_type', $documentType)
            ->where('period_key', $periodKey)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }

    private function isRetryableLockException(Throwable $exception): bool
    {
        if ($exception instanceof DeadlockException) {
            return true;
        }

        $sqlState = $exception instanceof QueryException
            ? (string) ($exception->errorInfo[0] ?? $exception->getCode())
            : (string) $exception->getCode();
        $driverCode = $exception instanceof QueryException
            ? (int) ($exception->errorInfo[1] ?? 0)
            : 0;
        $message = strtolower($exception->getMessage());

        return in_array($sqlState, ['40001', '40P01'], true)
            || in_array($driverCode, [5, 6, 1205, 1213], true)
            || str_contains($message, 'database is locked')
            || str_contains($message, 'deadlock')
            || str_contains($message, 'lock wait timeout');
    }
}
