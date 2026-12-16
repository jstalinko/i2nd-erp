<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Services\Purchasing\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierService $supplierService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Supplier::class);

        $search = trim((string) $request->query('search', ''));
        $suppliers = Supplier::query()
            ->forCompany((int) $request->user()->company_id)
            ->withCount('purchaseOrders')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('code')
            ->get()
            ->map(static fn (Supplier $s): array => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'phone' => $s->phone,
                'email' => $s->email,
                'address' => $s->address,
                'tax_number' => $s->tax_number,
                'payment_terms_days' => $s->payment_terms_days,
                'is_active' => $s->is_active,
                'purchase_orders_count' => $s->purchase_orders_count,
            ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $suppliers]);
        }

        return Inertia::render('Purchasing/Suppliers/Index', [
            'suppliers' => $suppliers,
            'filters' => ['search' => $search],
            'canManage' => $request->user()->can('create', Supplier::class),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', Supplier::class);

        $companyId = (int) $request->user()->company_id;
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('suppliers', 'code')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'name' => ['required', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $supplier = $this->supplierService->create($request->user()->company, $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $supplier], 201);
        }

        return back()->with('success', "Supplier {$supplier->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $supplier);

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('suppliers', 'code')
                    ->where(static fn ($q) => $q->where('company_id', $supplier->company_id))
                    ->ignore($supplier->id),
            ],
            'name' => ['required', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->supplierService->update($supplier, $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Supplier {$updated->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Supplier $supplier): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $supplier);

        $name = $supplier->name;
        $this->supplierService->delete($supplier);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Supplier {$name} berhasil dihapus.");
    }
}
