<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly JournalPostingService $journalService,
    ) {}

    /**
     * @param  array{code: string, name: string, account_id: int}  $data
     */
    public function createCategory(Company $company, array $data): ExpenseCategory
    {
        $account = Account::query()
            ->forCompany($company->id)
            ->where('account_type', 'EXPENSE')
            ->where('is_active', true)
            ->find((int) $data['account_id']);

        if (! $account) {
            throw ValidationException::withMessages([
                'account_id' => 'Akun beban (EXPENSE) tidak valid untuk perusahaan ini.',
            ]);
        }

        return ExpenseCategory::query()->create([
            'company_id' => $company->id,
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'account_id' => $account->id,
            'is_active' => true,
        ]);
    }

    /**
     * Create an operational expense request (PENDING_APPROVAL).
     *
     * @param  array{category_id: int, financial_account_id: int, payment_method_id?: ?int, amount: string, expense_date: string, description: string}  $data
     */
    public function create(Company $company, Branch $branch, User $actor, array $data): Expense
    {
        $this->contextService->assertUsableForTransaction($company, $branch);

        $category = ExpenseCategory::query()->forCompany($company->id)->where('is_active', true)->find((int) $data['category_id']);
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'Kategori biaya tidak valid.']);
        }

        $finAccount = FinancialAccount::query()->forCompany($company->id)->where('is_active', true)->find((int) $data['financial_account_id']);
        if (! $finAccount) {
            throw ValidationException::withMessages(['financial_account_id' => 'Akun kas/bank sumber tidak valid.']);
        }

        $amount = BigDecimal::of(trim((string) $data['amount']))->toScale(2, RoundingMode::HALF_UP);
        if (! $amount->isPositive()) {
            throw ValidationException::withMessages(['amount' => 'Nominal biaya harus lebih besar dari 0.']);
        }

        return DB::transaction(function () use ($company, $branch, $actor, $category, $finAccount, $amount, $data): Expense {
            $seq = $this->sequenceService->nextNumber($company, 'EXPENSE', 'EXP', $branch);

            return Expense::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'expense_number' => $seq->formattedNumber,
                'category_id' => $category->id,
                'financial_account_id' => $finAccount->id,
                'payment_method_id' => ! empty($data['payment_method_id']) ? (int) $data['payment_method_id'] : null,
                'amount' => (string) $amount,
                'expense_date' => $data['expense_date'],
                'description' => trim((string) $data['description']),
                'status' => Expense::STATUS_PENDING_APPROVAL,
                'created_by' => $actor->id,
            ]);
        });
    }

    public function approve(Expense $expense, User $approver): Expense
    {
        if ($expense->status !== Expense::STATUS_PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'expense' => 'Hanya biaya berstatus PENDING_APPROVAL yang dapat disetujui.',
            ]);
        }

        $expense->forceFill([
            'status' => Expense::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => null,
        ])->save();

        return $expense->refresh();
    }

    public function reject(Expense $expense, User $approver, string $reason): Expense
    {
        if ($expense->status !== Expense::STATUS_PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'expense' => 'Hanya biaya berstatus PENDING_APPROVAL yang dapat ditolak.',
            ]);
        }

        $expense->forceFill([
            'status' => Expense::STATUS_REJECTED,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => trim($reason),
        ])->save();

        return $expense->refresh();
    }

    /**
     * Post an APPROVED expense: creates unified Payment (OUT) + balanced double-entry journal (Debit Expense / Credit Cash/Bank).
     */
    public function post(Expense $expense, User $actor): Expense
    {
        return DB::transaction(function () use ($expense, $actor): Expense {
            /** @var Expense $locked */
            $locked = Expense::query()
                ->whereKey($expense->id)
                ->with(['company', 'branch', 'category', 'financialAccount'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== Expense::STATUS_APPROVED || $locked->financial_transaction_id !== null) {
                throw ValidationException::withMessages([
                    'expense' => 'Hanya biaya berstatus APPROVED yang dapat diposting.',
                ]);
            }

            $finance = $this->financeBootstrap->ensureForCompany($locked->company);
            $method = $locked->payment_method_id
                ? PaymentMethod::query()->find($locked->payment_method_id)
                : ($locked->financialAccount->account_kind === 'BANK' ? $finance['payment_methods']['TRANSFER'] : $finance['payment_methods']['CASH']);

            $now = now('UTC');
            $paySeq = $this->sequenceService->nextNumber($locked->company, 'PAYMENT', 'PAY', $locked->branch);

            $payment = Payment::query()->create([
                'company_id' => $locked->company_id,
                'branch_id' => $locked->branch_id,
                'payment_number' => $paySeq->formattedNumber,
                'direction' => Payment::DIRECTION_OUT,
                'payment_method_id' => $method->id,
                'financial_account_id' => $locked->financial_account_id,
                'amount' => (string) $locked->amount,
                'paid_at' => $now,
                'status' => 'POSTED',
                'reference_type' => Expense::class,
                'reference_id' => $locked->id,
                'created_by' => $actor->id,
            ]);

            PaymentAllocation::query()->create([
                'payment_id' => $payment->id,
                'allocatable_type' => Expense::class,
                'allocatable_id' => $locked->id,
                'amount' => (string) $locked->amount,
            ]);

            $journal = $this->journalService->postBalancedJournal(
                company: $locked->company,
                branch: $locked->branch,
                actor: $actor,
                description: "Biaya {$locked->expense_number} ({$locked->category->name}): {$locked->description}",
                lines: [
                    [
                        'account_id' => $locked->category->account_id,
                        'debit' => (string) $locked->amount,
                        'description' => $locked->description,
                    ],
                    [
                        'account_id' => $locked->financialAccount->account_id,
                        'credit' => (string) $locked->amount,
                        'description' => "Pengeluaran {$locked->financialAccount->name}",
                    ],
                ],
                sourceType: Expense::class,
                sourceId: $locked->id,
                transactionDate: $locked->expense_date,
            );

            $locked->forceFill([
                'status' => Expense::STATUS_POSTED,
                'posted_by' => $actor->id,
                'posted_at' => $now,
                'payment_id' => $payment->id,
                'financial_transaction_id' => $journal->id,
            ])->save();

            return $locked->refresh()->load(['payment', 'journal.lines.account']);
        });
    }
}
