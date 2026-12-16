<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Branch;
use App\Models\FinancialTransaction;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\JournalPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class JournalController extends Controller
{
    public function __construct(
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly JournalPostingService $journalService,
        private readonly AccountingPeriodService $periodService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', FinancialTransaction::class);

        $user = $request->user();
        $this->financeBootstrap->ensureForCompany($user->company);

        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $allowedBranchIds = $user->hasGlobalBranchAccess() ? null : $user->accessibleBranchIds();

        $journals = FinancialTransaction::query()
            ->where('company_id', $user->company_id)
            ->when($allowedBranchIds !== null, static fn ($q) => $q->whereIn('branch_id', $allowedBranchIds))
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->with(['branch:id,code', 'poster:id,name', 'lines.account:id,code,name'])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $journals->through(static fn (FinancialTransaction $tx): array => [
            'id' => $tx->id,
            'transaction_number' => $tx->transaction_number,
            'transaction_date' => $tx->transaction_date?->toDateString(),
            'description' => $tx->description,
            'branch_code' => $tx->branch?->code ?? 'HQ',
            'status' => $tx->status,
            'reversed_transaction_id' => $tx->reversed_transaction_id,
            'posted_by' => $tx->poster?->name,
            'lines' => $tx->lines->map(static fn ($l): array => [
                'id' => $l->id,
                'account_code' => $l->account?->code,
                'account_name' => $l->account?->name,
                'debit' => (string) $l->debit,
                'credit' => (string) $l->credit,
                'description' => $l->description,
            ])->all(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        $accounts = Account::query()->forCompany((int) $user->company_id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'account_type']);
        $branches = Branch::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']);
        $periods = AccountingPeriod::query()->forCompany((int) $user->company_id)->with('closer:id,name')->orderByDesc('start_date')->get();

        return Inertia::render('Finance/Journals/Index', [
            'journals' => $transformed,
            'accounts' => $accounts,
            'branches' => $branches,
            'periods' => $periods->map(static fn (AccountingPeriod $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'start_date' => $p->start_date?->toDateString(),
                'end_date' => $p->end_date?->toDateString(),
                'status' => $p->status,
                'closed_by' => $p->closer?->name,
                'closed_at' => $p->closed_at?->toIso8601String(),
            ])->all(),
            'filters' => ['branch_id' => $branchId],
            'canPost' => $user->can('post', FinancialTransaction::class),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', FinancialTransaction::class);

        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'transaction_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.debit' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'lines.*.credit' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $branch = null;
        if (! empty($validated['branch_id'])) {
            $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
            if ((int) $branch->company_id !== (int) $user->company_id || ! $user->canAccessBranch($branch)) {
                abort(403, 'Anda tidak memiliki akses ke cabang ini.');
            }
        }

        $tx = $this->journalService->postBalancedJournal(
            company: $user->company,
            branch: $branch,
            actor: $user,
            description: (string) $validated['description'],
            lines: $validated['lines'],
            transactionDate: Carbon::parse((string) $validated['transaction_date']),
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $tx], 201);
        }

        return back()->with('success', "Jurnal {$tx->transaction_number} berhasil diposting.");
    }

    public function reverse(Request $request, FinancialTransaction $journal): RedirectResponse|JsonResponse
    {
        Gate::authorize('reverse', $journal);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $reversal = $this->journalService->reverseJournal($journal, $request->user(), (string) $validated['reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $reversal], 201);
        }

        return back()->with('success', "Jurnal reversal {$reversal->transaction_number} berhasil dibuat.");
    }

    public function storePeriod(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', FinancialTransaction::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $period = $this->periodService->create($request->user()->company, $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $period], 201);
        }

        return back()->with('success', "Periode akuntansi {$period->name} berhasil dibuat.");
    }

    public function closePeriod(Request $request, AccountingPeriod $period): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', FinancialTransaction::class);

        if ((int) $period->company_id !== (int) $request->user()->company_id) {
            abort(403);
        }

        $closed = $this->periodService->close($period, $request->user(), $request->input('notes'));

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $closed]);
        }

        return back()->with('success', "Periode {$closed->name} berhasil ditutup (CLOSED).");
    }

    public function reopenPeriod(Request $request, AccountingPeriod $period): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', FinancialTransaction::class);

        if ((int) $period->company_id !== (int) $request->user()->company_id) {
            abort(403);
        }

        $reopened = $this->periodService->reopen($period);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $reopened]);
        }

        return back()->with('success', "Periode {$reopened->name} dibuka kembali (OPEN).");
    }
}
