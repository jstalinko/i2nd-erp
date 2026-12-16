<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FinancialTransaction;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\FinancialReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FinancialReportController extends Controller
{
    public function __construct(
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly FinancialReportService $reportService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', FinancialTransaction::class);

        $user = $request->user();
        $this->financeBootstrap->ensureForCompany($user->company);

        $today = now('UTC')->toDateString();
        $dateFrom = (string) $request->query('date_from', now('UTC')->startOfMonth()->toDateString());
        $dateTo = (string) $request->query('date_to', $today);
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        if ($branchId !== null && ! $user->hasGlobalBranchAccess() && ! $user->canAccessBranch($branchId)) {
            abort(403, 'Anda tidak memiliki akses laporan ke cabang tersebut.');
        }

        $reports = [
            'trial_balance' => $this->reportService->trialBalance($user, $dateFrom, $dateTo, $branchId),
            'profit_loss' => $this->reportService->profitAndLoss($user, $dateFrom, $dateTo, $branchId),
            'balance_sheet' => $this->reportService->balanceSheet($user, $dateTo, $branchId),
            'general_ledger' => $this->reportService->generalLedger($user, $dateFrom, $dateTo, $branchId),
            'cash_flow' => $this->reportService->cashFlow($user, $dateFrom, $dateTo, $branchId),
            'ap_aging' => $this->reportService->apAging($user, $dateTo, $branchId),
            'ar_aging' => $this->reportService->arAging($user, $dateTo, $branchId),
            'cash_bank_by_branch' => $this->reportService->cashBankByBranch($user, $dateFrom, $dateTo, $branchId),
            'gross_profit' => $this->reportService->grossProfitByBranchAndProduct($user, $dateFrom, $dateTo, $branchId),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'filters' => ['date_from' => $dateFrom, 'date_to' => $dateTo, 'branch_id' => $branchId],
                'reports' => $reports,
            ]);
        }

        $branches = Branch::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Finance/Reports/Index', [
            'reports' => $reports,
            'branches' => $branches,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'branch_id' => $branchId,
            ],
        ]);
    }
}
