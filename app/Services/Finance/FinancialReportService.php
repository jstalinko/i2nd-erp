<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\CustomerReceivable;
use App\Models\FinancialTransaction;
use App\Models\FinancialTransactionLine;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SupplierInvoice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

class FinancialReportService
{
    /**
     * Resolve effective branch IDs allowed for this user and optional branch filter.
     * Returns null when user has global access and no specific branch filter was applied.
     *
     * @return list<int>|null
     */
    public function resolveScopedBranchIds(User $user, ?int $branchId = null): ?array
    {
        if ($user->hasGlobalBranchAccess()) {
            return $branchId !== null ? [$branchId] : null;
        }

        $allowed = $user->accessibleBranchIds();
        if ($branchId !== null) {
            return in_array($branchId, $allowed, true) ? [$branchId] : [-1];
        }

        return $allowed !== [] ? $allowed : [-1];
    }

    /**
     * 1. General Ledger
     *
     * @return array<string, mixed>
     */
    public function generalLedger(User $user, string $dateFrom, string $dateTo, ?int $branchId = null, ?int $accountId = null): array
    {
        $branchIds = $this->resolveScopedBranchIds($user, $branchId);

        $lines = FinancialTransactionLine::query()
            ->whereHas('transaction', function ($q) use ($user, $dateFrom, $dateTo, $branchIds): void {
                $q->where('company_id', $user->company_id)
                    ->where('status', FinancialTransaction::STATUS_POSTED)
                    ->whereDate('transaction_date', '>=', $dateFrom)
                    ->whereDate('transaction_date', '<=', $dateTo)
                    ->when($branchIds !== null, static fn ($bq) => $bq->whereIn('branch_id', $branchIds));
            })
            ->when($accountId !== null, static fn ($q) => $q->where('account_id', $accountId))
            ->with(['account:id,code,name,account_type,normal_balance', 'transaction:id,transaction_number,transaction_date,description,branch_id'])
            ->orderBy('account_id')
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach ($lines->groupBy('account_id') as $accLines) {
            /** @var Account $acc */
            $acc = $accLines->first()->account;
            $running = BigDecimal::zero()->toScale(2);
            $entries = [];

            foreach ($accLines as $line) {
                $debit = BigDecimal::of((string) $line->debit)->toScale(2);
                $credit = BigDecimal::of((string) $line->credit)->toScale(2);
                $delta = $acc->normal_balance === 'DEBIT'
                    ? $debit->minus($credit)
                    : $credit->minus($debit);
                $running = $running->plus($delta)->toScale(2);

                $entries[] = [
                    'transaction_number' => $line->transaction->transaction_number,
                    'transaction_date' => $line->transaction->transaction_date?->toDateString(),
                    'description' => $line->description ?: $line->transaction->description,
                    'debit' => (string) $debit,
                    'credit' => (string) $credit,
                    'running_balance' => (string) $running,
                ];
            }

            $grouped[] = [
                'account_id' => $acc->id,
                'account_code' => $acc->code,
                'account_name' => $acc->name,
                'account_type' => $acc->account_type,
                'normal_balance' => $acc->normal_balance,
                'ending_balance' => (string) $running,
                'entries' => $entries,
            ];
        }

        usort($grouped, static fn ($a, $b) => strcmp($a['account_code'], $b['account_code']));

        return ['accounts' => $grouped];
    }

    /**
     * 2. Trial Balance
     *
     * @return array<string, mixed>
     */
    public function trialBalance(User $user, string $dateFrom, string $dateTo, ?int $branchId = null): array
    {
        $sums = $this->aggregateAccountPeriodTotals($user, $dateFrom, $dateTo, $branchId);

        $totalDebit = BigDecimal::zero()->toScale(2);
        $totalCredit = BigDecimal::zero()->toScale(2);
        $rows = [];

        foreach ($sums as $row) {
            $d = BigDecimal::of($row['debit'])->toScale(2);
            $c = BigDecimal::of($row['credit'])->toScale(2);
            $totalDebit = $totalDebit->plus($d)->toScale(2);
            $totalCredit = $totalCredit->plus($c)->toScale(2);

            $net = $d->minus($c)->toScale(2);
            $rows[] = [
                'account_code' => $row['account_code'],
                'account_name' => $row['account_name'],
                'account_type' => $row['account_type'],
                'debit' => (string) $d,
                'credit' => (string) $c,
                'ending_debit' => $net->isPositive() ? (string) $net : '0.00',
                'ending_credit' => $net->isNegative() ? (string) $net->abs() : '0.00',
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => (string) $totalDebit,
            'total_credit' => (string) $totalCredit,
            'is_balanced' => $totalDebit->isEqualTo($totalCredit),
        ];
    }

    /**
     * 3. Profit & Loss (Laba Rugi)
     *
     * @return array<string, mixed>
     */
    public function profitAndLoss(User $user, string $dateFrom, string $dateTo, ?int $branchId = null): array
    {
        $sums = $this->aggregateAccountPeriodTotals($user, $dateFrom, $dateTo, $branchId);

        $revenues = [];
        $expenses = [];
        $totalRevenue = BigDecimal::zero()->toScale(2);
        $totalExpense = BigDecimal::zero()->toScale(2);

        foreach ($sums as $row) {
            $d = BigDecimal::of($row['debit'])->toScale(2);
            $c = BigDecimal::of($row['credit'])->toScale(2);

            if ($row['account_type'] === 'REVENUE') {
                // Revenue normal credit (contra-revenue like Sales Return reduces total revenue)
                $amount = $c->minus($d)->toScale(2);
                $totalRevenue = $totalRevenue->plus($amount)->toScale(2);
                $revenues[] = [
                    'account_code' => $row['account_code'],
                    'account_name' => $row['account_name'],
                    'amount' => (string) $amount,
                ];
            } elseif ($row['account_type'] === 'EXPENSE') {
                $amount = $d->minus($c)->toScale(2);
                $totalExpense = $totalExpense->plus($amount)->toScale(2);
                $expenses[] = [
                    'account_code' => $row['account_code'],
                    'account_name' => $row['account_name'],
                    'amount' => (string) $amount,
                ];
            }
        }

        $netProfit = $totalRevenue->minus($totalExpense)->toScale(2);

        return [
            'revenues' => $revenues,
            'expenses' => $expenses,
            'total_revenue' => (string) $totalRevenue,
            'total_expense' => (string) $totalExpense,
            'net_profit' => (string) $netProfit,
        ];
    }

    /**
     * 4. Balance Sheet (Neraca — cumulative up to dateTo)
     *
     * @return array<string, mixed>
     */
    public function balanceSheet(User $user, string $asOfDate, ?int $branchId = null): array
    {
        $sums = $this->aggregateAccountPeriodTotals($user, '1970-01-01', $asOfDate, $branchId);

        $assets = [];
        $liabilities = [];
        $equities = [];

        $totalAssets = BigDecimal::zero()->toScale(2);
        $totalLiabilities = BigDecimal::zero()->toScale(2);
        $totalEquity = BigDecimal::zero()->toScale(2);
        $cumulativeNetProfit = BigDecimal::zero()->toScale(2);

        foreach ($sums as $row) {
            $d = BigDecimal::of($row['debit'])->toScale(2);
            $c = BigDecimal::of($row['credit'])->toScale(2);

            match ($row['account_type']) {
                'ASSET' => (function () use (&$assets, &$totalAssets, $row, $d, $c): void {
                    $bal = $d->minus($c)->toScale(2);
                    $totalAssets = $totalAssets->plus($bal)->toScale(2);
                    $assets[] = ['account_code' => $row['account_code'], 'account_name' => $row['account_name'], 'balance' => (string) $bal];
                })(),
                'LIABILITY' => (function () use (&$liabilities, &$totalLiabilities, $row, $d, $c): void {
                    $bal = $c->minus($d)->toScale(2);
                    $totalLiabilities = $totalLiabilities->plus($bal)->toScale(2);
                    $liabilities[] = ['account_code' => $row['account_code'], 'account_name' => $row['account_name'], 'balance' => (string) $bal];
                })(),
                'EQUITY' => (function () use (&$equities, &$totalEquity, $row, $d, $c): void {
                    $bal = $c->minus($d)->toScale(2);
                    $totalEquity = $totalEquity->plus($bal)->toScale(2);
                    $equities[] = ['account_code' => $row['account_code'], 'account_name' => $row['account_name'], 'balance' => (string) $bal];
                })(),
                'REVENUE' => $cumulativeNetProfit = $cumulativeNetProfit->plus($c->minus($d))->toScale(2),
                'EXPENSE' => $cumulativeNetProfit = $cumulativeNetProfit->minus($d->minus($c))->toScale(2),
                default => null,
            };
        }

        $totalEquityWithProfit = $totalEquity->plus($cumulativeNetProfit)->toScale(2);
        $liabilitiesPlusEquity = $totalLiabilities->plus($totalEquityWithProfit)->toScale(2);

        return [
            'as_of' => $asOfDate,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equities' => $equities,
            'current_earnings' => (string) $cumulativeNetProfit,
            'total_assets' => (string) $totalAssets,
            'total_liabilities' => (string) $totalLiabilities,
            'total_equity' => (string) $totalEquityWithProfit,
            'is_balanced' => $totalAssets->isEqualTo($liabilitiesPlusEquity),
        ];
    }

    /**
     * 5. Cash Flow
     *
     * @return array<string, mixed>
     */
    public function cashFlow(User $user, string $dateFrom, string $dateTo, ?int $branchId = null): array
    {
        $branchIds = $this->resolveScopedBranchIds($user, $branchId);

        $payments = Payment::query()
            ->where('company_id', $user->company_id)
            ->where('status', 'POSTED')
            ->whereDate('paid_at', '>=', $dateFrom)
            ->whereDate('paid_at', '<=', $dateTo)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->get(['direction', 'amount', 'reference_type']);

        $totalIn = BigDecimal::zero()->toScale(2);
        $totalOut = BigDecimal::zero()->toScale(2);
        $bySource = [];

        foreach ($payments as $p) {
            $amt = BigDecimal::of((string) $p->amount)->toScale(2);
            $label = $p->reference_type ? class_basename($p->reference_type) : 'General';
            if (! isset($bySource[$label])) {
                $bySource[$label] = ['source' => $label, 'inflow' => BigDecimal::zero()->toScale(2), 'outflow' => BigDecimal::zero()->toScale(2)];
            }

            if ($p->direction === Payment::DIRECTION_IN) {
                $totalIn = $totalIn->plus($amt)->toScale(2);
                $bySource[$label]['inflow'] = $bySource[$label]['inflow']->plus($amt)->toScale(2);
            } else {
                $totalOut = $totalOut->plus($amt)->toScale(2);
                $bySource[$label]['outflow'] = $bySource[$label]['outflow']->plus($amt)->toScale(2);
            }
        }

        $rows = array_values(array_map(static fn (array $r): array => [
            'source' => $r['source'],
            'inflow' => (string) $r['inflow'],
            'outflow' => (string) $r['outflow'],
            'net' => (string) $r['inflow']->minus($r['outflow'])->toScale(2),
        ], $bySource));

        return [
            'rows' => $rows,
            'total_inflow' => (string) $totalIn,
            'total_outflow' => (string) $totalOut,
            'net_cash_flow' => (string) $totalIn->minus($totalOut)->toScale(2),
        ];
    }

    /**
     * 6. AP Aging (Supplier Invoices)
     *
     * @return array<string, mixed>
     */
    public function apAging(User $user, string $asOfDate, ?int $branchId = null): array
    {
        $branchIds = $this->resolveScopedBranchIds($user, $branchId);
        $asOf = Carbon::parse($asOfDate)->startOfDay();

        $invoices = SupplierInvoice::query()
            ->where('company_id', $user->company_id)
            ->whereIn('status', ['OPEN', 'PARTIALLY_PAID'])
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->with('supplier:id,code,name')
            ->orderBy('due_date')
            ->get();

        return $this->buildAgingBuckets($invoices, $asOf, static fn (SupplierInvoice $inv): array => [
            'id' => $inv->id,
            'number' => $inv->invoice_number,
            'party' => $inv->supplier?->name ?? '-',
            'due_date' => $inv->due_date?->toDateString(),
            'total' => (string) $inv->total,
            'paid_total' => (string) $inv->paid_total,
            'outstanding' => $inv->outstandingBalance(),
        ]);
    }

    /**
     * 7. AR Aging (Customer Receivables)
     *
     * @return array<string, mixed>
     */
    public function arAging(User $user, string $asOfDate, ?int $branchId = null): array
    {
        $branchIds = $this->resolveScopedBranchIds($user, $branchId);
        $asOf = Carbon::parse($asOfDate)->startOfDay();

        $receivables = CustomerReceivable::query()
            ->where('company_id', $user->company_id)
            ->whereIn('status', ['OPEN', 'PARTIALLY_PAID'])
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->with(['customer:id,name', 'sale:id,invoice_number'])
            ->orderBy('due_date')
            ->get();

        return $this->buildAgingBuckets($receivables, $asOf, static fn (CustomerReceivable $rec): array => [
            'id' => $rec->id,
            'number' => $rec->sale?->invoice_number ?? "AR-{$rec->id}",
            'party' => $rec->customer?->name ?? '-',
            'due_date' => $rec->due_date?->toDateString(),
            'total' => (string) $rec->total,
            'paid_total' => (string) $rec->paid_total,
            'outstanding' => $rec->outstandingBalance(),
        ]);
    }

    /**
     * 8. Cash / Bank by Branch
     *
     * @return array<string, mixed>
     */
    public function cashBankByBranch(User $user, string $dateFrom, string $dateTo, ?int $branchId = null): array
    {
        $branchIds = $this->resolveScopedBranchIds($user, $branchId);

        $payments = Payment::query()
            ->where('company_id', $user->company_id)
            ->where('status', 'POSTED')
            ->whereDate('paid_at', '>=', $dateFrom)
            ->whereDate('paid_at', '<=', $dateTo)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->with(['branch:id,code,name', 'financialAccount:id,name,account_kind'])
            ->get();

        $buckets = [];
        foreach ($payments as $p) {
            $key = "{$p->branch_id}:{$p->financial_account_id}";
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'branch_code' => $p->branch?->code ?? '-',
                    'branch_name' => $p->branch?->name ?? '-',
                    'account_name' => $p->financialAccount?->name ?? '-',
                    'account_kind' => $p->financialAccount?->account_kind ?? '-',
                    'inflow' => BigDecimal::zero()->toScale(2),
                    'outflow' => BigDecimal::zero()->toScale(2),
                ];
            }

            $amt = BigDecimal::of((string) $p->amount)->toScale(2);
            if ($p->direction === Payment::DIRECTION_IN) {
                $buckets[$key]['inflow'] = $buckets[$key]['inflow']->plus($amt)->toScale(2);
            } else {
                $buckets[$key]['outflow'] = $buckets[$key]['outflow']->plus($amt)->toScale(2);
            }
        }

        $rows = array_values(array_map(static fn (array $b): array => [
            'branch_code' => $b['branch_code'],
            'branch_name' => $b['branch_name'],
            'account_name' => $b['account_name'],
            'account_kind' => $b['account_kind'],
            'inflow' => (string) $b['inflow'],
            'outflow' => (string) $b['outflow'],
            'net' => (string) $b['inflow']->minus($b['outflow'])->toScale(2),
        ], $buckets));

        return ['rows' => $rows];
    }

    /**
     * 9. Gross Profit by Branch & Product
     *
     * @return array<string, mixed>
     */
    public function grossProfitByBranchAndProduct(User $user, string $dateFrom, string $dateTo, ?int $branchId = null): array
    {
        $branchIds = $this->resolveScopedBranchIds($user, $branchId);

        $saleItems = SaleItem::query()
            ->whereHas('sale', function ($q) use ($user, $dateFrom, $dateTo, $branchIds): void {
                $q->where('company_id', $user->company_id)
                    ->where('status', Sale::STATUS_POSTED)
                    ->whereDate('sale_date', '>=', $dateFrom)
                    ->whereDate('sale_date', '<=', $dateTo)
                    ->when($branchIds !== null, static fn ($bq) => $bq->whereIn('branch_id', $branchIds));
            })
            ->with(['sale.branch:id,code,name', 'variant.product:id,name'])
            ->get();

        $byBranch = [];
        $byProduct = [];

        foreach ($saleItems as $item) {
            $qty = BigDecimal::of((string) $item->quantity)->toScale(4);
            $rev = BigDecimal::of((string) $item->line_total)->toScale(2);
            $cogs = $qty->multipliedBy(BigDecimal::of((string) $item->unit_cost))->toScale(2, RoundingMode::HALF_UP);

            $bKey = (string) $item->sale->branch_id;
            if (! isset($byBranch[$bKey])) {
                $byBranch[$bKey] = [
                    'branch_code' => $item->sale->branch->code,
                    'branch_name' => $item->sale->branch->name,
                    'revenue' => BigDecimal::zero()->toScale(2),
                    'cogs' => BigDecimal::zero()->toScale(2),
                ];
            }
            $byBranch[$bKey]['revenue'] = $byBranch[$bKey]['revenue']->plus($rev)->toScale(2);
            $byBranch[$bKey]['cogs'] = $byBranch[$bKey]['cogs']->plus($cogs)->toScale(2);

            $pKey = (string) $item->product_variant_id;
            if (! isset($byProduct[$pKey])) {
                $byProduct[$pKey] = [
                    'sku' => $item->variant?->sku ?? '-',
                    'product_name' => $item->variant?->product?->name ?? '-',
                    'quantity' => BigDecimal::zero()->toScale(4),
                    'revenue' => BigDecimal::zero()->toScale(2),
                    'cogs' => BigDecimal::zero()->toScale(2),
                ];
            }
            $byProduct[$pKey]['quantity'] = $byProduct[$pKey]['quantity']->plus($qty)->toScale(4);
            $byProduct[$pKey]['revenue'] = $byProduct[$pKey]['revenue']->plus($rev)->toScale(2);
            $byProduct[$pKey]['cogs'] = $byProduct[$pKey]['cogs']->plus($cogs)->toScale(2);
        }

        $formatRow = static function (array $r): array {
            $gp = $r['revenue']->minus($r['cogs'])->toScale(2);
            $margin = $r['revenue']->isPositive()
                ? $gp->multipliedBy(BigDecimal::of('100'))->dividedBy($r['revenue'], 2, RoundingMode::HALF_UP)
                : BigDecimal::zero()->toScale(2);

            return [
                ...$r,
                'quantity' => isset($r['quantity']) ? (string) $r['quantity'] : null,
                'revenue' => (string) $r['revenue'],
                'cogs' => (string) $r['cogs'],
                'gross_profit' => (string) $gp,
                'margin_percent' => (string) $margin,
            ];
        };

        return [
            'by_branch' => array_values(array_map($formatRow, $byBranch)),
            'by_product' => array_values(array_map($formatRow, $byProduct)),
        ];
    }

    /**
     * @return list<array{account_id: int, account_code: string, account_name: string, account_type: string, debit: string, credit: string}>
     */
    private function aggregateAccountPeriodTotals(User $user, string $dateFrom, string $dateTo, ?int $branchId = null): array
    {
        $branchIds = $this->resolveScopedBranchIds($user, $branchId);

        $lines = FinancialTransactionLine::query()
            ->whereHas('transaction', function ($q) use ($user, $dateFrom, $dateTo, $branchIds): void {
                $q->where('company_id', $user->company_id)
                    ->where('status', FinancialTransaction::STATUS_POSTED)
                    ->whereDate('transaction_date', '>=', $dateFrom)
                    ->whereDate('transaction_date', '<=', $dateTo)
                    ->when($branchIds !== null, static fn ($bq) => $bq->whereIn('branch_id', $branchIds));
            })
            ->with('account:id,code,name,account_type')
            ->get();

        $accMap = [];
        foreach ($lines as $line) {
            $acc = $line->account;
            if (! isset($accMap[$acc->id])) {
                $accMap[$acc->id] = [
                    'account_id' => $acc->id,
                    'account_code' => $acc->code,
                    'account_name' => $acc->name,
                    'account_type' => $acc->account_type,
                    'debit' => BigDecimal::zero()->toScale(2),
                    'credit' => BigDecimal::zero()->toScale(2),
                ];
            }
            $accMap[$acc->id]['debit'] = $accMap[$acc->id]['debit']->plus(BigDecimal::of((string) $line->debit))->toScale(2);
            $accMap[$acc->id]['credit'] = $accMap[$acc->id]['credit']->plus(BigDecimal::of((string) $line->credit))->toScale(2);
        }

        $result = array_values(array_map(static fn (array $r): array => [
            'account_id' => $r['account_id'],
            'account_code' => $r['account_code'],
            'account_name' => $r['account_name'],
            'account_type' => $r['account_type'],
            'debit' => (string) $r['debit'],
            'credit' => (string) $r['credit'],
        ], $accMap));

        usort($result, static fn ($a, $b) => strcmp($a['account_code'], $b['account_code']));

        return $result;
    }

    /**
     * @param  iterable<int, mixed>  $records
     * @param  callable(mixed): array{id: int, number: string, party: string, due_date: ?string, total: string, paid_total: string, outstanding: string}  $mapper
     * @return array<string, mixed>
     */
    private function buildAgingBuckets(iterable $records, Carbon $asOf, callable $mapper): array
    {
        $totals = [
            'current' => BigDecimal::zero()->toScale(2),
            'days_1_30' => BigDecimal::zero()->toScale(2),
            'days_31_60' => BigDecimal::zero()->toScale(2),
            'days_61_90' => BigDecimal::zero()->toScale(2),
            'days_90_plus' => BigDecimal::zero()->toScale(2),
            'total_outstanding' => BigDecimal::zero()->toScale(2),
        ];

        $rows = [];
        foreach ($records as $record) {
            $mapped = $mapper($record);
            $outstanding = BigDecimal::of($mapped['outstanding'])->toScale(2);
            if (! $outstanding->isPositive()) {
                continue;
            }

            $daysPastDue = 0;
            if ($mapped['due_date'] !== null) {
                $due = Carbon::parse($mapped['due_date'])->startOfDay();
                $daysPastDue = $asOf->greaterThan($due) ? (int) $due->diffInDays($asOf) : 0;
            }

            $bucket = match (true) {
                $daysPastDue <= 0 => 'current',
                $daysPastDue <= 30 => 'days_1_30',
                $daysPastDue <= 60 => 'days_31_60',
                $daysPastDue <= 90 => 'days_61_90',
                default => 'days_90_plus',
            };

            $totals[$bucket] = $totals[$bucket]->plus($outstanding)->toScale(2);
            $totals['total_outstanding'] = $totals['total_outstanding']->plus($outstanding)->toScale(2);

            $rows[] = [
                ...$mapped,
                'days_past_due' => $daysPastDue,
                'bucket' => $bucket,
            ];
        }

        return [
            'rows' => $rows,
            'summary' => array_map(static fn (BigDecimal $v): string => (string) $v, $totals),
        ];
    }
}
