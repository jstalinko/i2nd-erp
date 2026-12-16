<?php

namespace App\Http\Controllers\Service;

use App\Enums\ProductType;
use App\Enums\ServiceTicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use App\Models\ProductVariant;
use App\Models\ServiceDiagnosis;
use App\Models\ServicePart;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Service\ServiceTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceTicketController extends Controller
{
    public function __construct(
        private readonly ServiceTicketService $serviceTicketService,
        private readonly CoreFinanceBootstrapService $financeBootstrap,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', ServiceTicket::class);

        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        $tickets = ServiceTicket::query()
            ->accessibleBy($user)
            ->with(['branch:id,code,name', 'customer:id,name,phone', 'technician:id,name'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('ticket_number', 'like', "%{$search}%")
                        ->orWhere('device_model', 'like', "%{$search}%")
                        ->orWhere('imei', 'like', "%{$search}%")
                        ->orWhereHas('customer', static fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '', static fn ($q) => $q->where('status', $status))
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $tickets->through(static fn (ServiceTicket $t): array => [
            'id' => $t->id,
            'ticket_number' => $t->ticket_number,
            'branch_code' => $t->branch?->code,
            'customer_name' => $t->customer?->name,
            'customer_phone' => $t->customer?->phone,
            'device' => trim(($t->device_brand ? "{$t->device_brand} " : '').$t->device_model),
            'imei' => $t->imei,
            'technician_name' => $t->technician?->name,
            'status' => $t->status->value,
            'status_label' => $t->status->label(),
            'total_fee' => (string) $t->total_fee,
            'paid_total' => (string) $t->paid_total,
            'remaining_balance' => $t->remainingBalance(),
            'received_at' => $t->received_at?->toIso8601String(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        $branches = Branch::query()
            ->accessibleBy($user)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        return Inertia::render('Service/Tickets/Index', [
            'tickets' => $transformed,
            'branches' => $branches,
            'filters' => ['search' => $search, 'status' => $status, 'branch_id' => $branchId],
            'canCreate' => $user->can('create', ServiceTicket::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', ServiceTicket::class);

        $user = $request->user();
        $companyId = (int) $user->company_id;

        $branches = Branch::query()
            ->accessibleBy($user)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $customers = Customer::query()
            ->forCompany($companyId)
            ->active()
            ->orderBy('name')
            ->get(['id', 'customer_code', 'name', 'phone']);

        $technicians = User::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return Inertia::render('Service/Tickets/Create', [
            'branches' => $branches,
            'customers' => $customers,
            'technicians' => $technicians,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', ServiceTicket::class);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
            'device_brand' => ['nullable', 'string', 'max:100'],
            'device_model' => ['required', 'string', 'max:150'],
            'imei' => ['nullable', 'string', 'max:60'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'complaint' => ['required', 'string', 'max:2000'],
            'physical_condition' => ['required', 'string', 'max:2000'],
            'accessories_notes' => ['nullable', 'string', 'max:1000'],
            'assigned_technician_id' => ['nullable', 'integer'],
            'promised_at' => ['nullable', 'date'],
            'photos' => ['sometimes', 'array', 'max:5'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $request->user();
        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);

        if ((int) $branch->company_id !== (int) $user->company_id || ! $user->canAccessBranch($branch)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }

        if (! $user->hasPermission('service.manage', $branch)) {
            abort(403, 'Anda tidak memiliki izin mengelola service pada cabang ini.');
        }

        $photos = $request->file('photos', []);
        if (! is_array($photos)) {
            $photos = [$photos];
        }

        $ticket = $this->serviceTicketService->createTicket(
            company: $user->company,
            branch: $branch,
            actor: $user,
            data: $validated,
            photos: $photos,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $ticket], 201);
        }

        return redirect()
            ->route('service.tickets.show', $ticket)
            ->with('success', "Tiket service {$ticket->ticket_number} berhasil dibuat.");
    }

    public function show(Request $request, ServiceTicket $ticket): Response|JsonResponse
    {
        Gate::authorize('view', $ticket);

        $user = $request->user();
        $this->financeBootstrap->ensureForCompany($user->company);

        $ticket->load([
            'branch:id,code,name',
            'customer:id,customer_code,name,phone',
            'technician:id,name',
            'creator:id,name',
            'qcChecker:id,name',
            'diagnoses.diagnoser:id,name',
            'parts.variant.product:id,name,product_type',
            'parts.warehouse:id,code,name',
            'parts.stockMovement:id,movement_number',
            'parts.returnMovement:id,movement_number',
            'statusHistories.changer:id,name',
            'warranty',
            'attachments.uploader:id,name',
            'paymentAllocations.payment.paymentMethod:id,code,name',
            'paymentAllocations.payment.financialAccount:id,name,account_kind',
            'journal.lines.account:id,code,name',
        ]);

        $payload = [
            'id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'status' => $ticket->status->value,
            'status_label' => $ticket->status->label(),
            'allowed_transitions' => array_map(
                static fn (ServiceTicketStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                $ticket->status->allowedTransitions()
            ),
            'branch' => ['id' => $ticket->branch->id, 'code' => $ticket->branch->code, 'name' => $ticket->branch->name],
            'customer' => [
                'id' => $ticket->customer->id,
                'name' => $ticket->customer->name,
                'phone' => $ticket->customer->phone,
            ],
            'device_brand' => $ticket->device_brand,
            'device_model' => $ticket->device_model,
            'imei' => $ticket->imei,
            'serial_number' => $ticket->serial_number,
            'complaint' => $ticket->complaint,
            'physical_condition' => $ticket->physical_condition,
            'accessories_notes' => $ticket->accessories_notes,
            'assigned_technician_id' => $ticket->assigned_technician_id,
            'technician_name' => $ticket->technician?->name,
            'creator_name' => $ticket->creator?->name,
            'labor_fee' => (string) $ticket->labor_fee,
            'parts_fee' => (string) $ticket->parts_fee,
            'total_fee' => (string) $ticket->total_fee,
            'paid_total' => (string) $ticket->paid_total,
            'remaining_balance' => $ticket->remainingBalance(),
            'qc_passed_at' => $ticket->qc_passed_at?->toIso8601String(),
            'qc_checker_name' => $ticket->qcChecker?->name,
            'qc_notes' => $ticket->qc_notes,
            'received_at' => $ticket->received_at?->toIso8601String(),
            'promised_at' => $ticket->promised_at?->toIso8601String(),
            'delivered_at' => $ticket->delivered_at?->toIso8601String(),
            'diagnoses' => $ticket->diagnoses->map(static fn (ServiceDiagnosis $d): array => [
                'id' => $d->id,
                'diagnosis' => $d->diagnosis,
                'estimated_labor' => (string) $d->estimated_labor,
                'estimated_parts' => (string) $d->estimated_parts,
                'total_estimate' => (string) $d->total_estimate,
                'customer_approved_at' => $d->customer_approved_at?->toIso8601String(),
                'approved_notes' => $d->approved_notes,
                'notes' => $d->notes,
                'diagnosed_by' => $d->diagnoser?->name,
                'created_at' => $d->created_at?->toIso8601String(),
            ])->all(),
            'parts' => $ticket->parts->map(static fn (ServicePart $p): array => [
                'id' => $p->id,
                'product_name' => $p->variant?->product?->name,
                'variant_sku' => $p->variant?->sku,
                'warehouse' => $p->warehouse ? "{$p->warehouse->code} — {$p->warehouse->name}" : null,
                'quantity' => (string) $p->quantity,
                'unit_cost' => (string) $p->unit_cost,
                'unit_price' => (string) $p->unit_price,
                'line_total' => (string) $p->line_total,
                'issue_status' => $p->issue_status,
                'issued_at' => $p->issued_at?->toIso8601String(),
                'stock_movement_number' => $p->stockMovement?->movement_number,
                'return_movement_number' => $p->returnMovement?->movement_number,
            ])->all(),
            'status_histories' => $ticket->statusHistories->map(static fn ($h): array => [
                'id' => $h->id,
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'changed_by' => $h->changer?->name,
                'notes' => $h->notes,
                'created_at' => $h->created_at?->toIso8601String(),
            ])->all(),
            'warranty' => $ticket->warranty ? [
                'warranty_days' => $ticket->warranty->warranty_days,
                'warranty_start' => $ticket->warranty->warranty_start?->toDateString(),
                'warranty_end' => $ticket->warranty->warranty_end?->toDateString(),
                'terms' => $ticket->warranty->terms,
                'status' => $ticket->warranty->status,
            ] : null,
            'attachments' => $ticket->attachments->map(static fn (Attachment $a): array => [
                'id' => $a->id,
                'category' => $a->category,
                'original_name' => $a->original_name,
                'mime_type' => $a->mime_type,
                'size_bytes' => $a->size_bytes,
                'uploaded_by' => $a->uploader?->name,
                'url' => route('service.tickets.attachments.show', ['ticket' => $ticket->id, 'attachment' => $a->id]),
                'created_at' => $a->created_at?->toIso8601String(),
            ])->all(),
            'payments' => $ticket->paymentAllocations->map(static fn ($a): array => [
                'id' => $a->id,
                'payment_number' => $a->payment?->payment_number,
                'method_name' => $a->payment?->paymentMethod?->name,
                'account_name' => $a->payment?->financialAccount?->name,
                'amount' => (string) $a->amount,
                'paid_at' => $a->payment?->paid_at?->toIso8601String(),
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        $branchWarehouses = Warehouse::query()
            ->where('branch_id', $ticket->branch_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'type']);

        $sparepartVariants = ProductVariant::query()
            ->where('is_active', true)
            ->whereHas('product', static fn ($q) => $q->where('company_id', $ticket->company_id)->where('is_active', true)->where('product_type', ProductType::QUANTITY->value))
            ->with('product:id,name')
            ->orderBy('sku')
            ->limit(200)
            ->get(['id', 'product_id', 'sku', 'variant_name', 'default_selling_price'])
            ->map(static fn (ProductVariant $v): array => [
                'id' => $v->id,
                'sku' => $v->sku,
                'name' => $v->product->name.($v->variant_name ? " ({$v->variant_name})" : ''),
                'default_selling_price' => (string) $v->default_selling_price,
            ])->all();

        $technicians = User::query()
            ->where('company_id', $ticket->company_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $paymentMethods = PaymentMethod::query()
            ->forCompany($ticket->company_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        $financialAccounts = FinancialAccount::query()
            ->forCompany($ticket->company_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'account_kind', 'account_id']);

        return Inertia::render('Service/Tickets/Show', [
            'ticket' => $payload,
            'warehouses' => $branchWarehouses,
            'sparepartVariants' => $sparepartVariants,
            'technicians' => $technicians,
            'paymentMethods' => $paymentMethods,
            'financialAccounts' => $financialAccounts,
            'defaultWarrantyDays' => (int) config('erp.service.default_warranty_days', 30),
            'defaultWarrantyTerms' => (string) config('erp.service.default_warranty_terms', ''),
            'canManage' => $user->can('manage', $ticket),
        ]);
    }

    public function uploadAttachment(Request $request, ServiceTicket $ticket): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $validated = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'category' => ['nullable', 'string', 'in:INTAKE_PHOTO,QC_PHOTO,GENERAL'],
        ]);

        $attachment = $this->serviceTicketService->storeAttachment(
            ticket: $ticket,
            uploader: $request->user(),
            file: $request->file('photo'),
            category: (string) ($validated['category'] ?? 'INTAKE_PHOTO'),
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $attachment], 201);
        }

        return back()->with('success', 'Foto lampiran berhasil diunggah.');
    }

    public function showAttachment(Request $request, ServiceTicket $ticket, Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $ticket);

        if ($attachment->attachable_type !== ServiceTicket::class || (int) $attachment->attachable_id !== (int) $ticket->id) {
            abort(404);
        }

        if (! Storage::disk($attachment->disk)->exists($attachment->path)) {
            abort(404);
        }

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
        ]);
    }

    public function assignTechnician(Request $request, ServiceTicket $ticket): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $validated = $request->validate([
            'assigned_technician_id' => ['required', 'integer'],
        ]);

        $technician = User::query()->findOrFail((int) $validated['assigned_technician_id']);
        $updated = $this->serviceTicketService->assignTechnician($ticket, $technician, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Teknisi {$technician->name} berhasil ditugaskan.");
    }

    public function storeDiagnosis(Request $request, ServiceTicket $ticket): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $validated = $request->validate([
            'diagnosis' => ['required', 'string', 'max:2000'],
            'estimated_labor' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'estimated_parts' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'require_approval' => ['sometimes', 'boolean'],
        ]);

        $diagnosis = $this->serviceTicketService->recordDiagnosis($ticket, $request->user(), $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $diagnosis], 201);
        }

        return back()->with('success', 'Diagnosis & estimasi biaya berhasil dicatat.');
    }

    public function approveDiagnosis(Request $request, ServiceTicket $ticket, ServiceDiagnosis $diagnosis): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        if ((int) $diagnosis->service_ticket_id !== (int) $ticket->id) {
            abort(404);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $approved = $this->serviceTicketService->approveDiagnosis($diagnosis, $request->user(), $validated['notes'] ?? null);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $approved]);
        }

        return back()->with('success', 'Persetujuan pelanggan berhasil dicatat.');
    }

    public function addPart(Request $request, ServiceTicket $ticket): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $validated = $request->validate([
            'product_variant_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'unit_price' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $part = $this->serviceTicketService->addPlannedPart($ticket, $request->user(), $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $part], 201);
        }

        return back()->with('success', 'Sparepart ditambahkan ke daftar rencana (belum memotong stok).');
    }

    public function issuePart(Request $request, ServiceTicket $ticket, ServicePart $part): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        if ((int) $part->service_ticket_id !== (int) $ticket->id) {
            abort(404);
        }

        $issued = $this->serviceTicketService->issuePart($part, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $issued]);
        }

        return back()->with('success', 'Pemakaian sparepart dikonfirmasi & stok gudang telah dikurangi.');
    }

    public function returnPart(Request $request, ServiceTicket $ticket, ServicePart $part): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        if ((int) $part->service_ticket_id !== (int) $ticket->id) {
            abort(404);
        }

        $returned = $this->serviceTicketService->returnPart($part, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $returned]);
        }

        return back()->with('success', 'Sparepart dikembalikan ke gudang.');
    }

    public function transitionStatus(Request $request, ServiceTicket $ticket): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', ServiceTicketStatus::values())],
            'notes' => ['nullable', 'string', 'max:500'],
            'warranty_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'warranty_terms' => ['nullable', 'string', 'max:1000'],
        ]);

        $nextStatus = ServiceTicketStatus::from((string) $validated['status']);
        $updated = $this->serviceTicketService->transitionStatus(
            ticket: $ticket,
            nextStatus: $nextStatus,
            actor: $request->user(),
            notes: $validated['notes'] ?? null,
            warrantyConfig: [
                'warranty_days' => $validated['warranty_days'] ?? null,
                'warranty_terms' => $validated['warranty_terms'] ?? null,
            ],
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Status tiket diperbarui ke {$updated->status->label()}.");
    }

    public function recordPayment(Request $request, ServiceTicket $ticket): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', $ticket);

        $validated = $request->validate([
            'payment_method_id' => ['required', 'integer'],
            'financial_account_id' => ['nullable', 'integer'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = $this->serviceTicketService->recordPayment($ticket, $request->user(), $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payment], 201);
        }

        return back()->with('success', "Pembayaran {$payment->payment_number} berhasil dicatat.");
    }
}
