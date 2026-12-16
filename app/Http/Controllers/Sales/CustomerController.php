<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Sales\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $customerService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Customer::class);

        $search = trim((string) $request->query('search', ''));

        $customers = Customer::query()
            ->forCompany((int) $request->user()->company_id)
            ->withCount('sales')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('customer_code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->get()
            ->map(static fn (Customer $c): array => [
                'id' => $c->id,
                'customer_code' => $c->customer_code,
                'name' => $c->name,
                'phone' => $c->phone,
                'email' => $c->email,
                'address' => $c->address,
                'is_active' => $c->is_active,
                'sales_count' => $c->sales_count,
            ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $customers]);
        }

        return Inertia::render('Sales/Customers/Index', [
            'customers' => $customers,
            'filters' => ['search' => $search],
            'canManage' => $request->user()->can('create', Customer::class),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', Customer::class);

        $companyId = (int) $request->user()->company_id;
        if ($request->filled('customer_code')) {
            $request->merge(['customer_code' => strtoupper(trim((string) $request->input('customer_code')))]);
        }

        $validated = $request->validate([
            'customer_code' => [
                'nullable',
                'string',
                'max:50',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('customers', 'customer_code')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'name' => ['required', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $customer = $this->customerService->create($request->user()->company, $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $customer], 201);
        }

        return back()->with('success', "Pelanggan {$customer->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Customer $customer): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $customer);

        if ($request->filled('customer_code')) {
            $request->merge(['customer_code' => strtoupper(trim((string) $request->input('customer_code')))]);
        }

        $validated = $request->validate([
            'customer_code' => [
                'nullable',
                'string',
                'max:50',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('customers', 'customer_code')
                    ->where(static fn ($q) => $q->where('company_id', $customer->company_id))
                    ->ignore($customer->id),
            ],
            'name' => ['required', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->customerService->update($customer, $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Pelanggan {$updated->name} berhasil diperbarui.");
    }
}
