<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CustomerReceivable;
use App\Models\FinancialAccount;
use App\Models\FinancialTransaction;
use App\Models\PaymentMethod;
use App\Models\SupplierInvoice;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\PaymentAllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PaymentSettlementController extends Controller
{
    public function __construct(
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly PaymentAllocationService $allocationService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', FinancialTransaction::class);

        $user = $request->user();
        $this->financeBootstrap->ensureForCompany($user->company);

        $openPayables = SupplierInvoice::query()
            ->where('company_id', $user->company_id)
            ->whereIn('status', ['OPEN', 'PARTIALLY_PAID'])
            ->with('supplier:id,code,name')
            ->orderBy('due_date')
            ->get()
            ->map(static fn (SupplierInvoice $inv): array => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'supplier_name' => $inv->supplier?->name,
                'due_date' => $inv->due_date?->toDateString(),
                'total' => (string) $inv->total,
                'paid_total' => (string) $inv->paid_total,
                'outstanding' => $inv->outstandingBalance(),
                'status' => $inv->status,
            ])->all();

        $openReceivables = CustomerReceivable::query()
            ->accessibleBy($user)
            ->whereIn('status', ['OPEN', 'PARTIALLY_PAID'])
            ->with(['customer:id,name', 'sale:id,invoice_number'])
            ->orderBy('due_date')
            ->get()
            ->map(static fn (CustomerReceivable $rec): array => [
                'id' => $rec->id,
                'invoice_number' => $rec->sale?->invoice_number ?? "AR-{$rec->id}",
                'customer_name' => $rec->customer?->name,
                'due_date' => $rec->due_date?->toDateString(),
                'total' => (string) $rec->total,
                'paid_total' => (string) $rec->paid_total,
                'outstanding' => $rec->outstandingBalance(),
                'status' => $rec->status,
            ])->all();

        $reconciliation = $this->allocationService->reconcileAllocations($user->company);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'open_payables' => $openPayables,
                'open_receivables' => $openReceivables,
                'reconciliation' => $reconciliation,
            ]);
        }

        $branches = Branch::query()->accessibleBy($user)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);
        $paymentMethods = PaymentMethod::query()->forCompany((int) $user->company_id)->where('is_active', true)->get(['id', 'code', 'name']);
        $financialAccounts = FinancialAccount::query()->forCompany((int) $user->company_id)->where('is_active', true)->get(['id', 'name', 'account_kind', 'account_id']);

        return Inertia::render('Finance/Settlements/Index', [
            'openPayables' => $openPayables,
            'openReceivables' => $openReceivables,
            'reconciliation' => $reconciliation,
            'branches' => $branches,
            'paymentMethods' => $paymentMethods,
            'financialAccounts' => $financialAccounts,
            'canPost' => $user->can('post', FinancialTransaction::class),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', FinancialTransaction::class);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'target_type' => ['required', 'string', 'in:AP,AR'],
            'payment_method_id' => ['required', 'integer'],
            'financial_account_id' => ['nullable', 'integer'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'paid_at' => ['nullable', 'date'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.document_id' => ['required', 'integer'],
            'allocations.*.amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $user = $request->user();
        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
        if ((int) $branch->company_id !== (int) $user->company_id || ! $user->canAccessBranch($branch)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }

        $result = $this->allocationService->recordAllocatedPayment($user->company, $branch, $user, $validated);
        $payment = $result['payment'];
        $replayed = $result['idempotent_replay'];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => $payment,
                'idempotent_replay' => $replayed,
            ], $replayed ? 200 : 201);
        }

        return back()->with('success', $replayed
            ? "Pembayaran duplikat dicegah (idempotent): {$payment->payment_number}."
            : "Pembayaran {$payment->payment_number} berhasil dialokasikan & diposting.");
    }
}
