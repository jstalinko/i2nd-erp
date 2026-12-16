<?php

namespace App\Services\Service;

use App\Enums\ServiceTicketStatus;
use App\Enums\StockMovementType;
use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentMethod;
use App\Models\ProductVariant;
use App\Models\ServiceDiagnosis;
use App\Models\ServicePart;
use App\Models\ServiceStatusHistory;
use App\Models\ServiceTicket;
use App\Models\ServiceWarranty;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\JournalPostingService;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use App\Services\Inventory\StockLedgerService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ServiceTicketService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly ProductCatalogService $catalogService,
        private readonly StockLedgerService $ledgerService,
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly JournalPostingService $journalService,
    ) {}

    /**
     * Register a new customer service ticket (customer device is NOT company inventory).
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     */
    public function createTicket(
        Company $company,
        Branch $branch,
        User $actor,
        array $data,
        array $photos = [],
    ): ServiceTicket {
        $this->contextService->assertUsableForTransaction($company, $branch);

        $customer = Customer::query()
            ->forCompany($company->id)
            ->active()
            ->find((int) ($data['customer_id'] ?? 0));

        if (! $customer) {
            throw ValidationException::withMessages([
                'customer_id' => 'Pelanggan tidak ditemukan atau nonaktif.',
            ]);
        }

        $technicianId = null;
        if (! empty($data['assigned_technician_id'])) {
            $technician = User::query()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->find((int) $data['assigned_technician_id']);

            if (! $technician || ! $technician->canAccessBranch($branch)) {
                throw ValidationException::withMessages([
                    'assigned_technician_id' => 'Teknisi tidak valid atau tidak memiliki akses ke cabang ini.',
                ]);
            }
            $technicianId = $technician->id;
        }

        return DB::transaction(function () use ($company, $branch, $actor, $customer, $technicianId, $data, $photos): ServiceTicket {
            $seq = $this->sequenceService->nextNumber($company, 'SERVICE_TICKET', 'SRV', $branch);
            $now = now('UTC');

            $ticket = ServiceTicket::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'ticket_number' => $seq->formattedNumber,
                'customer_id' => $customer->id,
                'device_brand' => isset($data['device_brand']) && trim((string) $data['device_brand']) !== '' ? trim((string) $data['device_brand']) : null,
                'device_model' => trim((string) $data['device_model']),
                'imei' => isset($data['imei']) && trim((string) $data['imei']) !== '' ? trim((string) $data['imei']) : null,
                'serial_number' => isset($data['serial_number']) && trim((string) $data['serial_number']) !== '' ? trim((string) $data['serial_number']) : null,
                'complaint' => trim((string) $data['complaint']),
                'physical_condition' => trim((string) $data['physical_condition']),
                'accessories_notes' => isset($data['accessories_notes']) && trim((string) $data['accessories_notes']) !== '' ? trim((string) $data['accessories_notes']) : null,
                'assigned_technician_id' => $technicianId,
                'status' => ServiceTicketStatus::RECEIVED,
                'labor_fee' => '0.00',
                'parts_fee' => '0.00',
                'total_fee' => '0.00',
                'paid_total' => '0.00',
                'received_at' => $now,
                'promised_at' => ! empty($data['promised_at']) ? Carbon::parse((string) $data['promised_at'])->utc() : null,
                'created_by' => $actor->id,
            ]);

            $this->logStatusHistory($ticket, null, ServiceTicketStatus::RECEIVED, $actor, 'Perangkat diterima di cabang '.$branch->code);

            foreach ($photos as $photo) {
                $this->storeAttachment($ticket, $actor, $photo, 'INTAKE_PHOTO');
            }

            return $ticket->load(['branch', 'customer', 'technician', 'attachments', 'statusHistories']);
        });
    }

    public function storeAttachment(
        ServiceTicket $ticket,
        User $uploader,
        UploadedFile $file,
        string $category = 'INTAKE_PHOTO',
    ): Attachment {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $filename = Str::uuid()->toString().'.'.$ext;
        $directory = "service-attachments/{$ticket->company_id}/{$ticket->id}";
        $path = $file->storeAs($directory, $filename, 'local');

        return Attachment::query()->create([
            'company_id' => $ticket->company_id,
            'branch_id' => $ticket->branch_id,
            'attachable_type' => ServiceTicket::class,
            'attachable_id' => $ticket->id,
            'category' => strtoupper(trim($category)),
            'disk' => 'local',
            'path' => (string) $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size_bytes' => (int) $file->getSize(),
            'uploaded_by' => $uploader->id,
        ]);
    }

    public function assignTechnician(ServiceTicket $ticket, User $technician, User $actor): ServiceTicket
    {
        if ($ticket->status->isTerminal()) {
            throw ValidationException::withMessages([
                'ticket' => 'Teknisi tidak dapat diubah pada tiket yang sudah selesai atau dibatalkan.',
            ]);
        }

        if ((int) $technician->company_id !== (int) $ticket->company_id || ! $technician->is_active || ! $technician->canAccessBranch($ticket->branch_id)) {
            throw ValidationException::withMessages([
                'assigned_technician_id' => 'Teknisi tidak aktif atau tidak memiliki akses ke cabang tiket ini.',
            ]);
        }

        return DB::transaction(function () use ($ticket, $technician, $actor): ServiceTicket {
            $ticket->assigned_technician_id = $technician->id;
            $ticket->save();

            $this->logStatusHistory(
                $ticket,
                $ticket->status,
                $ticket->status,
                $actor,
                "Teknisi ditugaskan: {$technician->name}",
            );

            return $ticket->refresh()->load('technician');
        });
    }

    /**
     * Record technician diagnosis & cost estimate.
     *
     * @param  array{diagnosis: string, estimated_labor: string, estimated_parts: string, notes?: ?string, require_approval?: bool}  $data
     */
    public function recordDiagnosis(ServiceTicket $ticket, User $actor, array $data): ServiceDiagnosis
    {
        if ($ticket->status->isTerminal()) {
            throw ValidationException::withMessages([
                'ticket' => 'Diagnosis tidak dapat ditambahkan pada tiket yang sudah selesai atau dibatalkan.',
            ]);
        }

        $estLabor = BigDecimal::of(trim((string) ($data['estimated_labor'] ?? '0')))->toScale(2, RoundingMode::HALF_UP);
        $estParts = BigDecimal::of(trim((string) ($data['estimated_parts'] ?? '0')))->toScale(2, RoundingMode::HALF_UP);
        if ($estLabor->isNegative() || $estParts->isNegative()) {
            throw ValidationException::withMessages([
                'estimated_labor' => 'Estimasi biaya jasa dan sparepart tidak boleh negatif.',
            ]);
        }

        $totalEst = $estLabor->plus($estParts)->toScale(2);

        return DB::transaction(function () use ($ticket, $actor, $data, $estLabor, $estParts, $totalEst): ServiceDiagnosis {
            $diagnosis = ServiceDiagnosis::query()->create([
                'service_ticket_id' => $ticket->id,
                'diagnosis' => trim((string) $data['diagnosis']),
                'estimated_labor' => (string) $estLabor,
                'estimated_parts' => (string) $estParts,
                'total_estimate' => (string) $totalEst,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'diagnosed_by' => $actor->id,
            ]);

            $ticket->labor_fee = (string) $estLabor;
            $this->recalculateTicketTotals($ticket);

            if ($ticket->status === ServiceTicketStatus::RECEIVED) {
                $this->applyStatusChange($ticket, ServiceTicketStatus::CHECKING, $actor, 'Diagnosis awal dicatat');
            }

            if ((bool) ($data['require_approval'] ?? true) && $ticket->status === ServiceTicketStatus::CHECKING) {
                $this->applyStatusChange($ticket, ServiceTicketStatus::WAITING_APPROVAL, $actor, "Menunggu persetujuan pelanggan (estimasi Rp {$totalEst})");
            }

            return $diagnosis->refresh();
        });
    }

    public function approveDiagnosis(ServiceDiagnosis $diagnosis, User $actor, ?string $notes = null): ServiceDiagnosis
    {
        return DB::transaction(function () use ($diagnosis, $actor, $notes): ServiceDiagnosis {
            $diagnosis->forceFill([
                'customer_approved_at' => now('UTC'),
                'approved_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : 'Disetujui pelanggan',
            ])->save();

            $ticket = $diagnosis->ticket()->lockForUpdate()->firstOrFail();
            if ($ticket->status === ServiceTicketStatus::WAITING_APPROVAL) {
                $this->applyStatusChange($ticket, ServiceTicketStatus::IN_PROGRESS, $actor, 'Pelanggan menyetujui estimasi biaya');
            }

            return $diagnosis->refresh();
        });
    }

    /**
     * Add a PLANNED sparepart line (does NOT deduct stock until explicitly issued).
     *
     * @param  array{product_variant_id: int, warehouse_id: int, quantity: string, unit_price?: ?string}  $data
     */
    public function addPlannedPart(ServiceTicket $ticket, User $actor, array $data): ServicePart
    {
        if ($ticket->status->isTerminal()) {
            throw ValidationException::withMessages([
                'ticket' => 'Sparepart tidak dapat ditambahkan pada tiket yang sudah selesai atau dibatalkan.',
            ]);
        }

        /** @var ProductVariant|null $variant */
        $variant = ProductVariant::query()->with(['product', 'unit'])->find((int) ($data['product_variant_id'] ?? 0));
        if (! $variant || (int) $variant->product->company_id !== (int) $ticket->company_id) {
            throw ValidationException::withMessages([
                'product_variant_id' => 'Varian sparepart tidak valid untuk perusahaan ini.',
            ]);
        }

        $this->catalogService->assertVariantUsableForTransaction($variant);

        if ($variant->product->isSerialized()) {
            throw ValidationException::withMessages([
                'product_variant_id' => 'Sparepart service harus berupa produk quantity (non-serialized).',
            ]);
        }

        $warehouse = Warehouse::query()
            ->where('branch_id', $ticket->branch_id)
            ->where('is_active', true)
            ->find((int) ($data['warehouse_id'] ?? 0));

        if (! $warehouse) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Gudang sparepart harus aktif dan berada pada cabang tiket ini.',
            ]);
        }

        $qty = BigDecimal::of(trim((string) ($data['quantity'] ?? '0')))->toScale(4);
        if (! $qty->isPositive()) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity sparepart harus lebih besar dari 0.',
            ]);
        }

        $unitPrice = isset($data['unit_price']) && trim((string) $data['unit_price']) !== ''
            ? BigDecimal::of(trim((string) $data['unit_price']))->toScale(2, RoundingMode::HALF_UP)
            : BigDecimal::of((string) $variant->default_selling_price)->toScale(2, RoundingMode::HALF_UP);

        $lineTotal = $qty->multipliedBy($unitPrice)->toScale(2, RoundingMode::HALF_UP);

        return ServicePart::query()->create([
            'service_ticket_id' => $ticket->id,
            'product_variant_id' => $variant->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => (string) $qty,
            'unit_cost' => '0.00',
            'unit_price' => (string) $unitPrice,
            'line_total' => (string) $lineTotal,
            'issue_status' => ServicePart::STATUS_PLANNED,
        ]);
    }

    /**
     * Confirm & issue sparepart usage: deducts inventory EXACTLY ONCE via StockLedgerService (SERVICE_ISSUE).
     */
    public function issuePart(ServicePart $part, User $actor): ServicePart
    {
        return DB::transaction(function () use ($part, $actor): ServicePart {
            /** @var ServicePart $lockedPart */
            $lockedPart = ServicePart::query()
                ->whereKey($part->id)
                ->with(['ticket.company', 'ticket.branch'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPart->issue_status !== ServicePart::STATUS_PLANNED || $lockedPart->stock_movement_id !== null) {
                throw ValidationException::withMessages([
                    'service_part' => 'Sparepart ini sudah dikonfirmasi / di-issue sebelumnya (stok hanya dikurangi sekali).',
                ]);
            }

            if ($lockedPart->ticket->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'ticket' => 'Tidak dapat mengeluarkan sparepart untuk tiket yang sudah selesai atau dibatalkan.',
                ]);
            }

            $movement = $this->ledgerService->postMovement(
                company: $lockedPart->ticket->company,
                branch: $lockedPart->ticket->branch,
                actor: $actor,
                type: StockMovementType::SERVICE_ISSUE,
                items: [[
                    'product_variant_id' => $lockedPart->product_variant_id,
                    'from_warehouse_id' => $lockedPart->warehouse_id,
                    'to_warehouse_id' => null,
                    'quantity' => (string) $lockedPart->quantity,
                ]],
                referenceType: ServiceTicket::class,
                referenceId: $lockedPart->ticket->id,
                notes: "Pemakaian sparepart tiket {$lockedPart->ticket->ticket_number}",
            );

            $mItem = $movement->items->first();
            $snapshotCost = $mItem && $mItem->unit_cost !== null ? (string) $mItem->unit_cost : '0.00';

            $lockedPart->forceFill([
                'issue_status' => ServicePart::STATUS_ISSUED,
                'unit_cost' => $snapshotCost,
                'issued_at' => now('UTC'),
                'issued_by' => $actor->id,
                'stock_movement_id' => $movement->id,
            ])->save();

            $this->recalculateTicketTotals($lockedPart->ticket);

            return $lockedPart->refresh();
        });
    }

    /**
     * Return an unused issued sparepart back to its warehouse (SERVICE_RETURN).
     */
    public function returnPart(ServicePart $part, User $actor): ServicePart
    {
        return DB::transaction(function () use ($part, $actor): ServicePart {
            /** @var ServicePart $lockedPart */
            $lockedPart = ServicePart::query()
                ->whereKey($part->id)
                ->with(['ticket.company', 'ticket.branch'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPart->issue_status !== ServicePart::STATUS_ISSUED || $lockedPart->return_movement_id !== null) {
                throw ValidationException::withMessages([
                    'service_part' => 'Hanya sparepart berstatus ISSUED yang dapat dikembalikan.',
                ]);
            }

            if ($lockedPart->ticket->status === ServiceTicketStatus::DELIVERED) {
                throw ValidationException::withMessages([
                    'ticket' => 'Sparepart tidak dapat dikembalikan setelah perangkat diserahkan ke pelanggan.',
                ]);
            }

            $movement = $this->ledgerService->postMovement(
                company: $lockedPart->ticket->company,
                branch: $lockedPart->ticket->branch,
                actor: $actor,
                type: StockMovementType::SERVICE_RETURN,
                items: [[
                    'product_variant_id' => $lockedPart->product_variant_id,
                    'from_warehouse_id' => null,
                    'to_warehouse_id' => $lockedPart->warehouse_id,
                    'quantity' => (string) $lockedPart->quantity,
                    'unit_cost' => (string) $lockedPart->unit_cost,
                ]],
                referenceType: ServiceTicket::class,
                referenceId: $lockedPart->ticket->id,
                notes: "Pengembalian sparepart tiket {$lockedPart->ticket->ticket_number}",
            );

            $lockedPart->forceFill([
                'issue_status' => ServicePart::STATUS_RETURNED,
                'return_movement_id' => $movement->id,
            ])->save();

            $this->recalculateTicketTotals($lockedPart->ticket);

            return $lockedPart->refresh();
        });
    }

    /**
     * Transition ticket status with strict state-machine validation, QC gate, configurable warranty, and COGS posting.
     *
     * @param  array{warranty_days?: int, warranty_terms?: string}|null  $warrantyConfig
     */
    public function transitionStatus(
        ServiceTicket $ticket,
        ServiceTicketStatus $nextStatus,
        User $actor,
        ?string $notes = null,
        ?array $warrantyConfig = null,
    ): ServiceTicket {
        return DB::transaction(function () use ($ticket, $nextStatus, $actor, $notes, $warrantyConfig): ServiceTicket {
            /** @var ServiceTicket $locked */
            $locked = ServiceTicket::query()
                ->whereKey($ticket->id)
                ->with(['company', 'branch', 'parts'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->status->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => "Transisi status tiket dari {$locked->status->value} ke {$nextStatus->value} tidak valid.",
                ]);
            }

            $now = now('UTC');

            if ($nextStatus === ServiceTicketStatus::COMPLETED) {
                // Passing Quality Control
                $locked->qc_passed_at = $now;
                $locked->qc_passed_by = $actor->id;
                $locked->qc_notes = $notes !== null && trim($notes) !== '' ? trim($notes) : 'Lulus Quality Control';
            }

            if ($nextStatus === ServiceTicketStatus::DELIVERED) {
                if ($locked->qc_passed_at === null) {
                    throw ValidationException::withMessages([
                        'status' => 'Perangkat harus melewati Quality Control (QC) sebelum diserahkan ke pelanggan.',
                    ]);
                }

                $locked->delivered_at = $now;

                // Create configurable service warranty
                $warrantyDays = isset($warrantyConfig['warranty_days'])
                    ? max(0, (int) $warrantyConfig['warranty_days'])
                    : (int) config('erp.service.default_warranty_days', 30);

                $terms = isset($warrantyConfig['warranty_terms']) && trim((string) $warrantyConfig['warranty_terms']) !== ''
                    ? trim((string) $warrantyConfig['warranty_terms'])
                    : (string) config('erp.service.default_warranty_terms', 'Garansi service standar.');

                if ($warrantyDays > 0 && ! $locked->warranty()->exists()) {
                    $startDate = $now->toDateString();
                    $endDate = $now->copy()->addDays($warrantyDays)->toDateString();

                    ServiceWarranty::query()->create([
                        'service_ticket_id' => $locked->id,
                        'warranty_days' => $warrantyDays,
                        'warranty_start' => $startDate,
                        'warranty_end' => $endDate,
                        'terms' => $terms,
                        'status' => ServiceWarranty::STATUS_ACTIVE,
                    ]);
                }

                // Post balanced COGS journal for issued spareparts (once)
                if ($locked->financial_transaction_id === null) {
                    $partsCogs = BigDecimal::zero()->toScale(2);
                    foreach ($locked->parts as $part) {
                        if ($part->issue_status === ServicePart::STATUS_ISSUED) {
                            $cost = BigDecimal::of((string) $part->quantity)
                                ->multipliedBy(BigDecimal::of((string) $part->unit_cost))
                                ->toScale(2, RoundingMode::HALF_UP);
                            $partsCogs = $partsCogs->plus($cost)->toScale(2);
                        }
                    }

                    if ($partsCogs->isPositive()) {
                        $finance = $this->financeBootstrap->ensureForCompany($locked->company);
                        $accounts = $finance['accounts'];

                        $journal = $this->journalService->postBalancedJournal(
                            company: $locked->company,
                            branch: $locked->branch,
                            actor: $actor,
                            description: "HPP Sparepart Service {$locked->ticket_number}",
                            lines: [
                                [
                                    'account_id' => $accounts[CoreFinanceBootstrapService::ACC_SERVICE_PARTS_COGS]->id,
                                    'debit' => (string) $partsCogs,
                                    'description' => "HPP Sparepart {$locked->ticket_number}",
                                ],
                                [
                                    'account_id' => $accounts[CoreFinanceBootstrapService::ACC_INVENTORY]->id,
                                    'credit' => (string) $partsCogs,
                                    'description' => "Persediaan Sparepart {$locked->ticket_number}",
                                ],
                            ],
                            sourceType: ServiceTicket::class,
                            sourceId: $locked->id,
                            transactionDate: $now,
                        );

                        $locked->financial_transaction_id = $journal->id;
                    }
                }
            }

            $this->applyStatusChange($locked, $nextStatus, $actor, $notes);

            return $locked->refresh()->load(['warranty', 'statusHistories', 'journal.lines.account']);
        });
    }

    /**
     * Record a service payment via unified Finance `payments` + `payment_allocations`,
     * posting separated Service Labor Revenue (4103) and Service Parts Revenue (4104).
     *
     * @param  array{payment_method_id: int, financial_account_id?: ?int, amount: string, notes?: ?string}  $data
     */
    public function recordPayment(ServiceTicket $ticket, User $actor, array $data): Payment
    {
        return DB::transaction(function () use ($ticket, $actor, $data): Payment {
            /** @var ServiceTicket $locked */
            $locked = ServiceTicket::query()
                ->whereKey($ticket->id)
                ->with(['company', 'branch'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === ServiceTicketStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'ticket' => 'Tidak dapat menerima pembayaran untuk tiket yang dibatalkan.',
                ]);
            }

            $finance = $this->financeBootstrap->ensureForCompany($locked->company);
            $accounts = $finance['accounts'];

            $method = PaymentMethod::query()
                ->forCompany($locked->company_id)
                ->where('is_active', true)
                ->find((int) ($data['payment_method_id'] ?? 0));

            if (! $method) {
                throw ValidationException::withMessages([
                    'payment_method_id' => 'Metode pembayaran tidak valid.',
                ]);
            }

            $finAccount = ! empty($data['financial_account_id'])
                ? FinancialAccount::query()->forCompany($locked->company_id)->where('is_active', true)->find((int) $data['financial_account_id'])
                : $this->financeBootstrap->defaultFinancialAccountForMethod($locked->company, $method);

            if (! $finAccount) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'Akun kas/bank tidak valid.',
                ]);
            }

            $amount = BigDecimal::of(trim((string) ($data['amount'] ?? '0')))->toScale(2, RoundingMode::HALF_UP);
            if (! $amount->isPositive()) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran harus lebih besar dari 0.',
                ]);
            }

            $remaining = BigDecimal::of($locked->remainingBalance())->toScale(2);
            if ($amount->isGreaterThan($remaining)) {
                throw ValidationException::withMessages([
                    'amount' => "Nominal pembayaran ({$amount}) melebihi sisa tagihan service ({$remaining}).",
                ]);
            }

            $now = now('UTC');
            $paySeq = $this->sequenceService->nextNumber($locked->company, 'PAYMENT', 'PAY', $locked->branch);

            $payment = Payment::query()->create([
                'company_id' => $locked->company_id,
                'branch_id' => $locked->branch_id,
                'payment_number' => $paySeq->formattedNumber,
                'direction' => Payment::DIRECTION_IN,
                'payment_method_id' => $method->id,
                'financial_account_id' => $finAccount->id,
                'amount' => (string) $amount,
                'paid_at' => $now,
                'status' => 'POSTED',
                'reference_type' => ServiceTicket::class,
                'reference_id' => $locked->id,
                'created_by' => $actor->id,
            ]);

            PaymentAllocation::query()->create([
                'payment_id' => $payment->id,
                'allocatable_type' => ServiceTicket::class,
                'allocatable_id' => $locked->id,
                'amount' => (string) $amount,
            ]);

            // Allocate payment revenue separately: Labor (4103) first, then Spareparts (4104)
            $previousPaid = BigDecimal::of((string) $locked->paid_total)->toScale(2);
            $laborFee = BigDecimal::of((string) $locked->labor_fee)->toScale(2);

            $laborRemaining = $laborFee->minus($previousPaid);
            if ($laborRemaining->isNegative()) {
                $laborRemaining = BigDecimal::zero()->toScale(2);
            }

            $laborPortion = $amount->isGreaterThan($laborRemaining) ? $laborRemaining : $amount;
            $partsPortion = $amount->minus($laborPortion)->toScale(2);

            $journalLines = [[
                'account_id' => $finAccount->account_id,
                'debit' => (string) $amount,
                'description' => "Pembayaran Service {$locked->ticket_number} ({$method->name})",
            ]];

            if ($laborPortion->isPositive()) {
                $journalLines[] = [
                    'account_id' => $accounts[CoreFinanceBootstrapService::ACC_SERVICE_LABOR_REVENUE]->id,
                    'credit' => (string) $laborPortion,
                    'description' => "Pendapatan Jasa Service {$locked->ticket_number}",
                ];
            }

            if ($partsPortion->isPositive()) {
                $journalLines[] = [
                    'account_id' => $accounts[CoreFinanceBootstrapService::ACC_SERVICE_PARTS_REVENUE]->id,
                    'credit' => (string) $partsPortion,
                    'description' => "Pendapatan Sparepart Service {$locked->ticket_number}",
                ];
            }

            $this->journalService->postBalancedJournal(
                company: $locked->company,
                branch: $locked->branch,
                actor: $actor,
                description: "Pembayaran Service {$locked->ticket_number} ({$payment->payment_number})",
                lines: $journalLines,
                sourceType: Payment::class,
                sourceId: $payment->id,
                transactionDate: $now,
            );

            $locked->paid_total = (string) $previousPaid->plus($amount)->toScale(2);
            $locked->save();

            return $payment->load(['paymentMethod', 'financialAccount']);
        });
    }

    private function recalculateTicketTotals(ServiceTicket $ticket): void
    {
        $issuedPartsTotal = ServicePart::query()
            ->where('service_ticket_id', $ticket->id)
            ->where('issue_status', ServicePart::STATUS_ISSUED)
            ->pluck('line_total')
            ->reduce(
                static fn (BigDecimal $carry, $line): BigDecimal => $carry->plus(BigDecimal::of((string) $line)),
                BigDecimal::zero()
            )
            ->toScale(2);

        $laborFee = BigDecimal::of((string) $ticket->labor_fee)->toScale(2);
        $totalFee = $laborFee->plus($issuedPartsTotal)->toScale(2);

        $ticket->forceFill([
            'parts_fee' => (string) $issuedPartsTotal,
            'total_fee' => (string) $totalFee,
        ])->save();
    }

    private function applyStatusChange(ServiceTicket $ticket, ServiceTicketStatus $nextStatus, User $actor, ?string $notes = null): void
    {
        $from = $ticket->status;
        $ticket->status = $nextStatus;
        $ticket->save();

        $this->logStatusHistory($ticket, $from, $nextStatus, $actor, $notes);
    }

    private function logStatusHistory(
        ServiceTicket $ticket,
        ?ServiceTicketStatus $from,
        ServiceTicketStatus $to,
        User $actor,
        ?string $notes = null,
    ): void {
        ServiceStatusHistory::query()->create([
            'service_ticket_id' => $ticket->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'changed_by' => $actor->id,
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            'created_at' => now('UTC'),
        ]);
    }
}
