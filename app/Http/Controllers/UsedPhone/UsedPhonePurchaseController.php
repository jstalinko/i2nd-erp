<?php

namespace App\Http\Controllers\UsedPhone;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\ProductVariant;
use App\Models\UsedPhoneItem;
use App\Models\UsedPhonePurchase;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\UsedPhone\UsedPhonePurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UsedPhonePurchaseController extends Controller
{
    public function __construct(
        private readonly UsedPhonePurchaseService $purchaseService,
        private readonly CoreFinanceBootstrapService $financeBootstrap,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', UsedPhonePurchase::class);

        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $purchases = UsedPhonePurchase::query()
            ->accessibleBy($user)
            ->with(['branch:id,code,name', 'customer:id,name,phone', 'creator:id,name'])
            ->withCount('items')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('purchase_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', static fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('inspections', static fn ($iq) => $iq->where('imei1', 'like', "%{$search}%")->orWhere('model', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '', static fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $purchases->through(static fn (UsedPhonePurchase $p): array => [
            'id' => $p->id,
            'purchase_number' => $p->purchase_number,
            'purchase_date' => $p->purchase_date?->toDateString(),
            'branch_code' => $p->branch?->code,
            'customer_name' => $p->customer?->name,
            'customer_phone' => $p->customer?->phone,
            'status' => $p->status->value,
            'status_label' => $p->status->label(),
            'offered_total' => (string) $p->offered_total,
            'total' => (string) $p->total,
            'items_count' => $p->items_count,
            'created_by' => $p->creator?->name,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('UsedPhones/Index', [
            'purchases' => $transformed,
            'filters' => ['search' => $search, 'status' => $status],
            'canCreate' => $user->can('create', UsedPhonePurchase::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', UsedPhonePurchase::class);

        $user = $request->user();
        $companyId = (int) $user->company_id;

        $branches = Branch::query()
            ->accessibleBy($user)
            ->where('is_active', true)
            ->with(['warehouses' => static fn ($q) => $q->where('is_active', true)->orderBy('name')->select(['id', 'branch_id', 'code', 'name', 'type'])])
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $customers = Customer::query()
            ->forCompany($companyId)
            ->active()
            ->orderBy('name')
            ->get(['id', 'customer_code', 'name', 'phone']);

        $serializedVariants = ProductVariant::query()
            ->where('is_active', true)
            ->whereHas('product', static fn ($q) => $q->where('company_id', $companyId)->where('is_active', true)->where('product_type', ProductType::SERIALIZED->value))
            ->with('product:id,name')
            ->orderBy('sku')
            ->limit(250)
            ->get(['id', 'product_id', 'sku', 'variant_name', 'default_selling_price'])
            ->map(static fn (ProductVariant $v): array => [
                'id' => $v->id,
                'sku' => $v->sku,
                'name' => $v->product->name.($v->variant_name ? " ({$v->variant_name})" : ''),
                'default_selling_price' => (string) $v->default_selling_price,
            ])->all();

        return Inertia::render('UsedPhones/Create', [
            'branches' => $branches,
            'customers' => $customers,
            'serializedVariants' => $serializedVariants,
            'conditionGrades' => config('erp.used_phone.condition_grades', ['LIKE_NEW', 'GOOD', 'FAIR', 'DEFECTIVE']),
            'maxPriceWithoutApproval' => (string) config('erp.used_phone.max_price_without_approval', '5000000.00'),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', UsedPhonePurchase::class);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
            'purchase_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer'],
            'items.*.target_warehouse_id' => ['required', 'integer'],
            'items.*.imei1' => ['required', 'string', 'max:40'],
            'items.*.imei2' => ['nullable', 'string', 'max:40'],
            'items.*.serial_number' => ['nullable', 'string', 'max:100'],
            'items.*.brand' => ['required', 'string', 'max:100'],
            'items.*.model' => ['required', 'string', 'max:150'],
            'items.*.storage' => ['nullable', 'string', 'max:50'],
            'items.*.color' => ['nullable', 'string', 'max:60'],
            'items.*.condition_grade' => ['required', 'string', 'max:30'],
            'items.*.functional_test' => ['nullable', 'array'],
            'items.*.cosmetic_notes' => ['nullable', 'string', 'max:1000'],
            'items.*.inspection_result' => ['required', 'string', 'in:PASS,PASS_WITH_NOTES,FAIL'],
            'items.*.offered_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.agreed_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'photos' => ['sometimes', 'array', 'max:5'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $request->user();
        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);

        if ((int) $branch->company_id !== (int) $user->company_id || ! $user->canAccessBranch($branch)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }

        $photos = $request->file('photos', []);
        if (! is_array($photos)) {
            $photos = [$photos];
        }

        $purchase = $this->purchaseService->create(
            company: $user->company,
            branch: $branch,
            actor: $user,
            data: $validated,
            photos: $photos,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $purchase], 201);
        }

        return redirect()
            ->route('used-phones.show', $purchase)
            ->with('success', "Pembelian HP bekas {$purchase->purchase_number} berhasil dicatat.");
    }

    public function show(Request $request, UsedPhonePurchase $purchase): Response|JsonResponse
    {
        Gate::authorize('view', $purchase);

        $user = $request->user();
        $this->financeBootstrap->ensureForCompany($user->company);

        $purchase->load([
            'branch:id,code,name',
            'customer:id,customer_code,name,phone',
            'creator:id,name',
            'approver:id,name',
            'poster:id,name',
            'movement:id,movement_number',
            'journal.lines.account:id,code,name',
            'paymentAllocations.payment.paymentMethod:id,code,name',
            'paymentAllocations.payment.financialAccount:id,name,account_kind',
            'items.inspection.inspector:id,name',
            'items.variant.product:id,name',
            'items.serial:id,imei1,imei2,serial_number,status,condition,unit_cost',
            'items.targetWarehouse:id,code,name',
            'items.qcReleaser:id,name',
            'attachments.uploader:id,name',
        ]);

        $payload = [
            'id' => $purchase->id,
            'purchase_number' => $purchase->purchase_number,
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'status' => $purchase->status->value,
            'status_label' => $purchase->status->label(),
            'offered_total' => (string) $purchase->offered_total,
            'subtotal' => (string) $purchase->subtotal,
            'total' => (string) $purchase->total,
            'notes' => $purchase->notes,
            'rejected_reason' => $purchase->rejected_reason,
            'branch' => ['code' => $purchase->branch->code, 'name' => $purchase->branch->name],
            'customer' => ['name' => $purchase->customer->name, 'phone' => $purchase->customer->phone],
            'created_by' => $purchase->creator?->name,
            'approved_by' => $purchase->approver?->name,
            'approved_at' => $purchase->approved_at?->toIso8601String(),
            'posted_by' => $purchase->poster?->name,
            'posted_at' => $purchase->posted_at?->toIso8601String(),
            'movement' => $purchase->movement ? ['id' => $purchase->movement->id, 'movement_number' => $purchase->movement->movement_number] : null,
            'journal' => $purchase->journal ? [
                'id' => $purchase->journal->id,
                'transaction_number' => $purchase->journal->transaction_number,
                'lines' => $purchase->journal->lines->map(static fn ($l): array => [
                    'id' => $l->id,
                    'account_code' => $l->account?->code,
                    'account_name' => $l->account?->name,
                    'debit' => (string) $l->debit,
                    'credit' => (string) $l->credit,
                ])->all(),
            ] : null,
            'payments' => $purchase->paymentAllocations->map(static fn ($a): array => [
                'id' => $a->id,
                'payment_number' => $a->payment?->payment_number,
                'method_name' => $a->payment?->paymentMethod?->name,
                'account_name' => $a->payment?->financialAccount?->name,
                'amount' => (string) $a->amount,
                'paid_at' => $a->payment?->paid_at?->toIso8601String(),
            ])->all(),
            'items' => $purchase->items->map(static fn (UsedPhoneItem $item): array => [
                'id' => $item->id,
                'product_name' => $item->variant?->product?->name,
                'variant_sku' => $item->variant?->sku,
                'target_warehouse' => $item->targetWarehouse ? "{$item->targetWarehouse->code} — {$item->targetWarehouse->name}" : null,
                'offered_price' => (string) $item->offered_price,
                'agreed_price' => (string) $item->agreed_price,
                'qc_released_at' => $item->qc_released_at?->toIso8601String(),
                'qc_releaser' => $item->qcReleaser?->name,
                'inspection' => $item->inspection ? [
                    'imei1' => $item->inspection->imei1,
                    'imei2' => $item->inspection->imei2,
                    'serial_number' => $item->inspection->serial_number,
                    'brand' => $item->inspection->brand,
                    'model' => $item->inspection->model,
                    'storage' => $item->inspection->storage,
                    'color' => $item->inspection->color,
                    'condition_grade' => $item->inspection->condition_grade,
                    'functional_test' => $item->inspection->functional_test,
                    'cosmetic_notes' => $item->inspection->cosmetic_notes,
                    'inspection_result' => $item->inspection->inspection_result,
                    'inspector' => $item->inspection->inspector?->name,
                    'inspected_at' => $item->inspection->inspected_at?->toIso8601String(),
                ] : null,
                'serial' => $item->serial ? [
                    'id' => $item->serial->id,
                    'imei1' => $item->serial->imei1,
                    'status' => $item->serial->status->value,
                    'condition' => $item->serial->condition->value,
                    'unit_cost' => (string) $item->serial->unit_cost,
                ] : null,
            ])->all(),
            'attachments' => $purchase->attachments->map(static fn (Attachment $a): array => [
                'id' => $a->id,
                'category' => $a->category,
                'original_name' => $a->original_name,
                'url' => route('used-phones.attachments.show', ['purchase' => $purchase->id, 'attachment' => $a->id]),
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        $paymentMethods = PaymentMethod::query()
            ->forCompany($purchase->company_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        return Inertia::render('UsedPhones/Show', [
            'purchase' => $payload,
            'paymentMethods' => $paymentMethods,
            'maxPriceWithoutApproval' => (string) config('erp.used_phone.max_price_without_approval', '5000000.00'),
            'canApprove' => $user->can('approve', $purchase),
            'canPost' => $user->can('post', $purchase),
        ]);
    }

    public function approve(Request $request, UsedPhonePurchase $purchase): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $purchase);

        $approved = $this->purchaseService->approve($purchase, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $approved]);
        }

        return back()->with('success', "Harga pembelian HP bekas {$approved->purchase_number} berhasil disetujui.");
    }

    public function reject(Request $request, UsedPhonePurchase $purchase): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', $purchase);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $rejected = $this->purchaseService->reject($purchase, $request->user(), (string) $validated['reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $rejected]);
        }

        return back()->with('success', "Transaksi pembelian HP bekas {$rejected->purchase_number} ditolak.");
    }

    public function postAndPay(Request $request, UsedPhonePurchase $purchase): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', $purchase);

        $validated = $request->validate([
            'payment_method_id' => ['required', 'integer'],
            'financial_account_id' => ['nullable', 'integer'],
        ]);

        $posted = $this->purchaseService->postAndPay($purchase, $request->user(), $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $posted]);
        }

        return back()->with('success', "Pembelian {$posted->purchase_number} dibayar & diposting ke stok (status QC/RECEIVED).");
    }

    public function releaseQc(Request $request, UsedPhonePurchase $purchase, UsedPhoneItem $item): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $purchase);

        if ((int) $item->used_phone_purchase_id !== (int) $purchase->id) {
            abort(404);
        }

        $released = $this->purchaseService->releaseToAvailable($purchase, $item, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $released]);
        }

        return back()->with('success', "Unit IMEI {$released->serial?->imei1} lulus QC dan kini AVAILABLE untuk dijual.");
    }

    public function uploadAttachment(Request $request, UsedPhonePurchase $purchase): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', $purchase);

        $validated = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'category' => ['nullable', 'string', 'in:DEVICE_PHOTO,DOCUMENT_PHOTO'],
        ]);

        $attachment = $this->purchaseService->storeAttachment(
            purchase: $purchase,
            uploader: $request->user(),
            file: $request->file('photo'),
            category: (string) ($validated['category'] ?? 'DEVICE_PHOTO'),
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $attachment], 201);
        }

        return back()->with('success', 'Foto lampiran berhasil diunggah.');
    }

    public function showAttachment(Request $request, UsedPhonePurchase $purchase, Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $purchase);

        if ($attachment->attachable_type !== UsedPhonePurchase::class || (int) $attachment->attachable_id !== (int) $purchase->id) {
            abort(404);
        }

        if (! Storage::disk($attachment->disk)->exists($attachment->path)) {
            abort(404);
        }

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
        ]);
    }
}
