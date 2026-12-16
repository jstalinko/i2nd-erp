<?php

namespace App\Services\Finance;

use App\Models\AccountingPeriod;
use App\Models\Branch;
use App\Models\Company;
use App\Models\FinancialTransaction;
use App\Models\FinancialTransactionLine;
use App\Models\User;
use App\Services\Foundation\DocumentSequenceService;
use App\Services\Governance\AuditLoggerService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JournalPostingService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
    ) {}

    /**
     * Post a strictly balanced, immutable double-entry journal transaction.
     *
     * @param  list<array{account_id: int, debit?: string, credit?: string, description?: ?string}>  $lines
     */
    public function postBalancedJournal(
        Company $company,
        ?Branch $branch,
        User $actor,
        string $description,
        array $lines,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?Carbon $transactionDate = null,
        ?FinancialTransaction $reversedTransaction = null,
    ): FinancialTransaction {
        if (count($lines) < 2) {
            throw ValidationException::withMessages([
                'lines' => 'Jurnal double-entry wajib memiliki minimal 2 baris.',
            ]);
        }

        $totalDebit = BigDecimal::zero()->toScale(2);
        $totalCredit = BigDecimal::zero()->toScale(2);
        $normalizedLines = [];

        foreach ($lines as $idx => $line) {
            $debit = BigDecimal::of(trim((string) ($line['debit'] ?? '0')))->toScale(2);
            $credit = BigDecimal::of(trim((string) ($line['credit'] ?? '0')))->toScale(2);

            if ($debit->isNegative() || $credit->isNegative()) {
                throw ValidationException::withMessages([
                    "lines.{$idx}" => 'Nilai debit dan kredit tidak boleh negatif.',
                ]);
            }

            if (($debit->isPositive() && $credit->isPositive()) || ($debit->isZero() && $credit->isZero())) {
                throw ValidationException::withMessages([
                    "lines.{$idx}" => 'Setiap baris jurnal harus memiliki tepat satu sisi bernilai positif (debit ATAU kredit).',
                ]);
            }

            $totalDebit = $totalDebit->plus($debit)->toScale(2);
            $totalCredit = $totalCredit->plus($credit)->toScale(2);

            $normalizedLines[] = [
                'account_id' => (int) $line['account_id'],
                'debit' => (string) $debit,
                'credit' => (string) $credit,
                'description' => isset($line['description']) ? trim((string) $line['description']) : null,
            ];
        }

        if (! $totalDebit->isEqualTo($totalCredit)) {
            throw ValidationException::withMessages([
                'lines' => "Jurnal tidak seimbang: total debit ({$totalDebit}) != total kredit ({$totalCredit}).",
            ]);
        }

        return DB::transaction(function () use (
            $company,
            $branch,
            $actor,
            $description,
            $normalizedLines,
            $sourceType,
            $sourceId,
            $transactionDate,
            $reversedTransaction,
        ): FinancialTransaction {
            if ($sourceType !== null && $sourceId !== null && $reversedTransaction === null) {
                $alreadyPosted = FinancialTransaction::query()
                    ->where('company_id', $company->id)
                    ->where('source_type', $sourceType)
                    ->where('source_id', $sourceId)
                    ->whereNull('reversed_transaction_id')
                    ->exists();

                if ($alreadyPosted) {
                    throw ValidationException::withMessages([
                        'source' => 'Dokumen sumber ini sudah pernah menghasilkan jurnal posting.',
                    ]);
                }
            }

            $now = now('UTC');
            $txDateStr = ($transactionDate?->copy()->utc() ?? $now)->toDateString();

            $closedPeriod = AccountingPeriod::query()
                ->forCompany($company->id)
                ->where('status', AccountingPeriod::STATUS_CLOSED)
                ->whereDate('start_date', '<=', $txDateStr)
                ->whereDate('end_date', '>=', $txDateStr)
                ->first();

            if ($closedPeriod !== null) {
                throw ValidationException::withMessages([
                    'transaction_date' => "Periode akuntansi '{$closedPeriod->name}' untuk tanggal {$txDateStr} sudah ditutup (CLOSED) dan tidak dapat diposting.",
                ]);
            }

            $seq = $this->sequenceService->nextNumber($company, 'JOURNAL_ENTRY', 'JRN', $branch);

            $tx = FinancialTransaction::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch?->id,
                'transaction_number' => $seq->formattedNumber,
                'transaction_date' => $txDateStr,
                'description' => trim($description),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'reversed_transaction_id' => $reversedTransaction?->id,
                'status' => FinancialTransaction::STATUS_POSTED,
                'posted_at' => $now,
                'posted_by' => $actor->id,
            ]);

            foreach ($normalizedLines as $line) {
                FinancialTransactionLine::query()->create([
                    'financial_transaction_id' => $tx->id,
                    ...$line,
                ]);
            }

            app(AuditLoggerService::class)->log(
                companyId: $company->id,
                module: 'finance',
                action: $reversedTransaction !== null ? 'journal.reversed' : 'journal.posted',
                subjectType: FinancialTransaction::class,
                subjectId: $tx->id,
                actor: $actor,
                branchId: $branch?->id,
                newValues: [
                    'transaction_number' => $tx->transaction_number,
                    'transaction_date' => $txDateStr,
                    'reversed_transaction_id' => $reversedTransaction?->id,
                    'description' => $tx->description,
                ],
            );

            return $tx->load('lines.account');
        });
    }

    /**
     * Reverse a posted immutable journal by creating an exact mirror opposite entry referencing the original.
     */
    public function reverseJournal(FinancialTransaction $original, User $actor, string $reason, ?Carbon $reversalDate = null): FinancialTransaction
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan reversal jurnal wajib diisi.',
            ]);
        }

        if ($original->reversed_transaction_id !== null) {
            throw ValidationException::withMessages([
                'journal' => 'Jurnal reversal tidak dapat di-reverse kembali.',
            ]);
        }

        $alreadyReversed = FinancialTransaction::query()
            ->where('reversed_transaction_id', $original->id)
            ->exists();

        if ($alreadyReversed) {
            throw ValidationException::withMessages([
                'journal' => "Jurnal {$original->transaction_number} sudah pernah di-reverse.",
            ]);
        }

        $original->loadMissing(['company', 'branch', 'lines']);

        $mirrorLines = [];
        foreach ($original->lines as $line) {
            $debit = BigDecimal::of((string) $line->debit)->toScale(2);
            $credit = BigDecimal::of((string) $line->credit)->toScale(2);

            $mirrorLines[] = [
                'account_id' => $line->account_id,
                'debit' => (string) $credit,
                'credit' => (string) $debit,
                'description' => 'Reversal: '.($line->description ?: $original->description),
            ];
        }

        return $this->postBalancedJournal(
            company: $original->company,
            branch: $original->branch,
            actor: $actor,
            description: "Reversal {$original->transaction_number}: ".trim($reason),
            lines: $mirrorLines,
            sourceType: FinancialTransaction::class,
            sourceId: $original->id,
            transactionDate: $reversalDate ?? now('UTC'),
            reversedTransaction: $original,
        );
    }
}
