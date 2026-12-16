<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\ExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function __construct(
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly ExpenseService $expenseService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Expense::class);

        $user = $request->user();
        $this->financeBootstrap->ensureForCompany($user->company);

        $expenses = Expense::query()
            ->accessibleBy($user)
            ->with(['branch:id,code', 'category:id,code,name', 'financialAccount:id,name', 'creator:id,name', 'approver:id,name'])
            ->orderByDesc('id')
            ->paginate(20);

        $transformed = $expenses->through(static fn (Expense $e): array => [
            'id' => $e->id,
            'expense_number' => $e->expense_number,
            'expense_date' => $e->expense_date?->toDateString(),
            'branch_code' => $e->branch?->code,
            'category_name' => $e->category?->name,
            'account_name' => $e->financialAccount?->name,
            'amount' => (string) $e->amount,
            'description' => $e->description,
            'status' => $e->status,
            'rejected_reason' => $e->rejected_reason,
            'created_by' => $e->creator?->name,
            'approved_by' => $e->approver?->name,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        $branches = Branch::query()->accessibleBy($user)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
        $categories = ExpenseCategory::query()->forCompany((int) $user->company_id)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
        $financialAccounts = FinancialAccount::query()->forCompany((int) $user->company_id)->where('is_active', true)->get(['id', 'name', 'account_kind']);
        $expenseAccounts = Account::query()->forCompany((int) $user->company_id)->where('account_type', 'EXPENSE')->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Finance/Expenses/Index', [
            'expenses' => $transformed,
            'branches' => $branches,
            'categories' => $categories,
            'financialAccounts' => $financialAccounts,
            'expenseAccounts' => $expenseAccounts,
            'canCreate' => $user->can('create', Expense::class),
            'canPost' => $user->can('post', FinancialTransaction::class),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', FinancialTransaction::class);

        $companyId = (int) $request->user()->company_id;
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:40',
                Rule::unique('expense_categories', 'code')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'name' => ['required', 'string', 'max:150'],
            'account_id' => ['required', 'integer'],
        ]);

        $category = $this->expenseService->createCategory($request->user()->company, $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $category], 201);
        }

        return back()->with('success', "Kategori biaya {$category->name} berhasil ditambahkan.");
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', Expense::class);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'financial_account_id' => ['required', 'integer'],
            'payment_method_id' => ['nullable', 'integer'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'expense_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
        if ((int) $branch->company_id !== (int) $user->company_id || ! $user->canAccessBranch($branch)) {
            abort(403);
        }

        $expense = $this->expenseService->create($user->company, $branch, $user, $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $expense], 201);
        }

        return back()->with('success', "Pengajuan biaya {$expense->expense_number} berhasil dibuat (menunggu approval).");
    }

    public function approve(Request $request, Expense $expense): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $expense);

        $approved = $this->expenseService->approve($expense, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $approved]);
        }

        return back()->with('success', "Biaya {$approved->expense_number} disetujui.");
    }

    public function reject(Request $request, Expense $expense): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $expense);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $rejected = $this->expenseService->reject($expense, $request->user(), (string) $validated['reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $rejected]);
        }

        return back()->with('success', "Biaya {$rejected->expense_number} ditolak.");
    }

    public function post(Request $request, Expense $expense): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', $expense);

        $posted = $this->expenseService->post($expense, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $posted]);
        }

        return back()->with('success', "Biaya {$posted->expense_number} berhasil diposting ke jurnal & kas/bank.");
    }
}
