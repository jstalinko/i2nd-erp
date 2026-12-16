<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\PaymentMethod;
use App\Services\Finance\CoreFinanceBootstrapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function __construct(
        private readonly CoreFinanceBootstrapService $financeBootstrap,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', FinancialTransaction::class);

        $user = $request->user();
        $this->financeBootstrap->ensureForCompany($user->company);

        $accounts = Account::query()
            ->forCompany((int) $user->company_id)
            ->orderBy('code')
            ->get(['id', 'parent_id', 'code', 'name', 'account_type', 'normal_balance', 'is_active']);

        $financialAccounts = FinancialAccount::query()
            ->forCompany((int) $user->company_id)
            ->with(['account:id,code,name', 'branch:id,code,name'])
            ->orderBy('id')
            ->get();

        $paymentMethods = PaymentMethod::query()
            ->forCompany((int) $user->company_id)
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'method_type', 'is_active']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'accounts' => $accounts,
                'financial_accounts' => $financialAccounts,
                'payment_methods' => $paymentMethods,
            ]);
        }

        $branches = Branch::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Finance/Accounts/Index', [
            'accounts' => $accounts,
            'financialAccounts' => $financialAccounts->map(static fn (FinancialAccount $fa): array => [
                'id' => $fa->id,
                'name' => $fa->name,
                'account_kind' => $fa->account_kind,
                'account_code' => $fa->account?->code,
                'account_name' => $fa->account?->name,
                'branch_code' => $fa->branch?->code,
                'is_active' => $fa->is_active,
            ])->all(),
            'paymentMethods' => $paymentMethods,
            'branches' => $branches,
            'canPost' => $user->can('post', FinancialTransaction::class),
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', FinancialTransaction::class);

        $companyId = (int) $request->user()->company_id;
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:40',
                Rule::unique('accounts', 'code')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'name' => ['required', 'string', 'max:150'],
            'account_type' => ['required', 'string', 'in:ASSET,LIABILITY,EQUITY,REVENUE,EXPENSE'],
            'normal_balance' => ['required', 'string', 'in:DEBIT,CREDIT'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $account = Account::query()->create([
            'company_id' => $companyId,
            'parent_id' => $validated['parent_id'] ?? null,
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'account_type' => $validated['account_type'],
            'normal_balance' => $validated['normal_balance'],
            'is_active' => true,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $account], 201);
        }

        return back()->with('success', "Akun {$account->code} — {$account->name} berhasil ditambahkan.");
    }

    public function storeFinancialAccount(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', FinancialTransaction::class);

        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'account_kind' => ['required', 'string', 'in:CASH,BANK,QRIS_CLEARING,PETTY_CASH'],
            'account_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $account = Account::query()->forCompany($companyId)->findOrFail((int) $validated['account_id']);

        $fa = FinancialAccount::query()->create([
            'company_id' => $companyId,
            'branch_id' => $validated['branch_id'] ?? null,
            'account_id' => $account->id,
            'name' => trim($validated['name']),
            'account_kind' => $validated['account_kind'],
            'is_active' => true,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $fa], 201);
        }

        return back()->with('success', "Akun kas/bank {$fa->name} berhasil ditambahkan.");
    }
}
