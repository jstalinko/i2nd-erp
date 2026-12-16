<?php

namespace App\Services\UsedPhone;

use App\Enums\ProductCondition;
use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\UsedPhonePurchaseStatus;
use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentMethod;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\SerialIdentifier;
use App\Models\UsedPhoneInspection;
use App\Models\UsedPhoneItem;
use App\Models\UsedPhonePurchase;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UsedPhonePurchaseService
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
     * Create a Used Phone Purchase with inspection details & pricing.
     * Does NOT add to inventory until accepted, paid, and posted.
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     */
    public function create(
        Company $company,
        Branch $branch,
        User $actor,
        array $data,
        array $photos = [],
    ): UsedPhonePurchase {
        $this->contextService->assertUsableForTransaction($company, $branch);

        $customer = Customer::query()
            ->forCompany($company->id)
            ->active()
            ->find((int) ($data['customer_id'] ?? 0));

        if (! $customer) {
            throw ValidationException::withMessages([
                'customer_id' => 'Pelanggan penjual tidak ditemukan atau nonaktif.',
            ]);
        }

        $itemsInput = $data['items'] ?? [];
        if (! is_array($itemsInput) || $itemsInput === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu unit HP bekas harus dicatat.',
            ]);
        }

        $allowedGrades = config('erp.used_phone.condition_grades', ['LIKE_NEW', 'GOOD', 'FAIR', 'DEFECTIVE']);

        return DB::transaction(function () use ($company, $branch, $actor, $customer, $data, $itemsInput, $allowedGrades, $photos): UsedPhonePurchase {
            $seenIdentifiers = [];
            $offeredTotal = BigDecimal::zero()->toScale(2);
            $agreedTotal = BigDecimal::zero()->toScale(2);
            $hasFailedInspection = false;
            $prepared = [];

            foreach ($itemsInput as $idx => $entry) {
                /** @var ProductVariant|null $variant */
                $variant = ProductVariant::query()->with('product')->find((int) ($entry['product_variant_id'] ?? 0));
                if (! $variant || (int) $variant->product->company_id !== (int) $company->id) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.product_variant_id" => 'Varian produk tidak valid untuk perusahaan ini.',
                    ]);
                }

                $this->catalogService->assertVariantUsableForTransaction($variant);

                if (! $variant->product->isSerialized()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.product_variant_id" => 'Pembelian HP bekas harus menggunakan produk bertipe SERIALIZED (IMEI).',
                    ]);
                }

                $warehouse = Warehouse::query()
                    ->where('branch_id', $branch->id)
                    ->where('is_active', true)
                    ->find((int) ($entry['target_warehouse_id'] ?? 0));

                if (! $warehouse) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.target_warehouse_id" => 'Gudang tujuan harus aktif dan berada pada cabang ini.',
                    ]);
                }

                $imei1 = $this->normalizeIdentifier($entry['imei1'] ?? null, "items.{$idx}.imei1", true);
                $imei2 = $this->normalizeIdentifier($entry['imei2'] ?? null, "items.{$idx}.imei2", false);
                $sn = $this->normalizeIdentifier($entry['serial_number'] ?? null, "items.{$idx}.serial_number", false);

                if ($imei2 !== null && $imei1 === $imei2) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.imei2" => 'IMEI2 tidak boleh sama dengan IMEI1.',
                    ]);
                }

                foreach (array_filter([$imei1, $imei2, $sn]) as $ident) {
                    if (in_array($ident, $seenIdentifiers, true)) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.imei1" => "IMEI/Serial {$ident} duplikat dalam transaksi ini.",
                        ]);
                    }
                    $seenIdentifiers[] = $ident;
                    $this->assertIdentifierNotDuplicate($company->id, $ident, "items.{$idx}.imei1");
                }

                $grade = strtoupper(trim((string) ($entry['condition_grade'] ?? '')));
                if (! in_array($grade, $allowedGrades, true)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.condition_grade" => 'Grade kondisi tidak valid ('.implode(', ', $allowedGrades).').',
                    ]);
                }

                $result = strtoupper(trim((string) ($entry['inspection_result'] ?? UsedPhoneInspection::RESULT_PASS)));
                if (! in_array($result, [
                    UsedPhoneInspection::RESULT_PASS,
                    UsedPhoneInspection::RESULT_PASS_WITH_NOTES,
                    UsedPhoneInspection::RESULT_FAIL,
                ], true)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.inspection_result" => 'Hasil inspeksi harus PASS, PASS_WITH_NOTES, atau FAIL.',
                    ]);
                }

                if ($result === UsedPhoneInspection::RESULT_FAIL) {
                    $hasFailedInspection = true;
                }

                $offeredPrice = BigDecimal::of(trim((string) ($entry['offered_price'] ?? $entry['agreed_price'] ?? '0')))->toScale(2, RoundingMode::HALF_UP);
                $agreedPrice = BigDecimal::of(trim((string) ($entry['agreed_price'] ?? '0')))->toScale(2, RoundingMode::HALF_UP);
                if (! $agreedPrice->isPositive()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.agreed_price" => 'Harga disepakati harus lebih besar dari 0.',
                    ]);
                }

                $offeredTotal = $offeredTotal->plus($offeredPrice)->toScale(2);
                $agreedTotal = $agreedTotal->plus($agreedPrice)->toScale(2);

                $prepared[] = [
                    'product_variant_id' => $variant->id,
                    'target_warehouse_id' => $warehouse->id,
                    'imei1' => $imei1,
                    'imei2' => $imei2,
                    'serial_number' => $sn,
                    'brand' => trim((string) ($entry['brand'] ?? $variant->product->name)),
                    'model' => trim((string) ($entry['model'] ?? $variant->variant_name ?? $variant->sku)),
                    'storage' => isset($entry['storage']) && trim((string) $entry['storage']) !== '' ? trim((string) $entry['storage']) : null,
                    'color' => isset($entry['color']) && trim((string) $entry['color']) !== '' ? trim((string) $entry['color']) : null,
                    'condition_grade' => $grade,
                    'functional_test' => is_array($entry['functional_test'] ?? null) ? $entry['functional_test'] : null,
                    'cosmetic_notes' => isset($entry['cosmetic_notes']) && trim((string) $entry['cosmetic_notes']) !== '' ? trim((string) $entry['cosmetic_notes']) : null,
                    'inspection_result' => $result,
                    'offered_price' => (string) $offeredPrice,
                    'agreed_price' => (string) $agreedPrice,
                ];
            }

            $maxWithoutApproval = BigDecimal::of((string) config('erp.used_phone.max_price_without_approval', '5000000.00'))->toScale(2);
            $status = (! $hasFailedInspection && $agreedTotal->isGreaterThan($maxWithoutApproval))
                ? UsedPhonePurchaseStatus::PENDING_APPROVAL
                : UsedPhonePurchaseStatus::INSPECTED;

            $seq = $this->sequenceService->nextNumber($company, 'USED_PHONE_PURCHASE', 'UPH', $branch);
            $now = now('UTC');

            $purchase = UsedPhonePurchase::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'purchase_number' => $seq->formattedNumber,
                'customer_id' => $customer->id,
                'purchase_date' => $data['purchase_date'] ?? $now->toDateString(),
                'status' => $status,
                'offered_total' => (string) $offeredTotal,
                'subtotal' => (string) $agreedTotal,
                'total' => (string) $agreedTotal,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'created_by' => $actor->id,
            ]);

            foreach ($prepared as $row) {
                $inspection = UsedPhoneInspection::query()->create([
                    'used_phone_purchase_id' => $purchase->id,
                    'imei1' => $row['imei1'],
                    'imei2' => $row['imei2'],
                    'serial_number' => $row['serial_number'],
                    'brand' => $row['brand'],
                    'model' => $row['model'],
                    'storage' => $row['storage'],
                    'color' => $row['color'],
                    'condition_grade' => $row['condition_grade'],
                    'functional_test' => $row['functional_test'],
                    'cosmetic_notes' => $row['cosmetic_notes'],
                    'inspection_result' => $row['inspection_result'],
                    'inspected_by' => $actor->id,
                    'inspected_at' => $now,
                ]);

                UsedPhoneItem::query()->create([
                    'used_phone_purchase_id' => $purchase->id,
                    'used_phone_inspection_id' => $inspection->id,
                    'product_variant_id' => $row['product_variant_id'],
                    'product_serial_id' => null,
                    'offered_price' => $row['offered_price'],
                    'agreed_price' => $row['agreed_price'],
                    'target_warehouse_id' => $row['target_warehouse_id'],
                ]);
            }

            foreach ($photos as $photo) {
                $this->storeAttachment($purchase, $actor, $photo, 'DEVICE_PHOTO');
            }

            return $purchase->load(['customer', 'branch', 'inspections', 'items.variant.product', 'attachments']);
        });
    }

    public function storeAttachment(
        UsedPhonePurchase $purchase,
        User $uploader,
        UploadedFile $file,
        string $category = 'DEVICE_PHOTO',
    ): Attachment {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $filename = Str::uuid()->toString().'.'.$ext;
        $directory = "used-phone-attachments/{$purchase->company_id}/{$purchase->id}";
        $path = $file->storeAs($directory, $filename, 'local');

        return Attachment::query()->create([
            'company_id' => $purchase->company_id,
            'branch_id' => $purchase->branch_id,
            'attachable_type' => UsedPhonePurchase::class,
            'attachable_id' => $purchase->id,
            'category' => strtoupper(trim($category)),
            'disk' => 'local',
            'path' => (string) $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size_bytes' => (int) $file->getSize(),
            'uploaded_by' => $uploader->id,
        ]);
    }

    public function approve(UsedPhonePurchase $purchase, User $approver): UsedPhonePurchase
    {
        if (! in_array($purchase->status, [UsedPhonePurchaseStatus::INSPECTED, UsedPhonePurchaseStatus::PENDING_APPROVAL], true)) {
            throw ValidationException::withMessages([
                'purchase' => 'Hanya transaksi berstatus INSPECTED atau PENDING_APPROVAL yang dapat disetujui.',
            ]);
        }

        $purchase->loadMissing('inspections');
        if ($purchase->inspections->contains('inspection_result', UsedPhoneInspection::RESULT_FAIL)) {
            throw ValidationException::withMessages([
                'purchase' => 'Transaksi dengan hasil inspeksi FAIL tidak dapat disetujui.',
            ]);
        }

        $purchase->forceFill([
            'status' => UsedPhonePurchaseStatus::APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => null,
        ])->save();

        return $purchase->refresh();
    }

    public function reject(UsedPhonePurchase $purchase, User $actor, string $reason): UsedPhonePurchase
    {
        if ($purchase->status->isTerminal()) {
            throw ValidationException::withMessages([
                'purchase' => 'Transaksi yang sudah selesai/ditolak tidak dapat ditolak lagi.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        $purchase->forceFill([
            'status' => UsedPhonePurchaseStatus::REJECTED,
            'approved_by' => $actor->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => trim($reason),
        ])->save();

        return $purchase->refresh();
    }

    /**
     * Pay seller & post stock receipt (creates USED ProductSerial in RECEIVED QC status or AVAILABLE).
     *
     * @param  array{payment_method_id: int, financial_account_id?: ?int}  $paymentData
     */
    public function postAndPay(UsedPhonePurchase $purchase, User $actor, array $paymentData): UsedPhonePurchase
    {
        return DB::transaction(function () use ($purchase, $actor, $paymentData): UsedPhonePurchase {
            /** @var UsedPhonePurchase $locked */
            $locked = UsedPhonePurchase::query()
                ->whereKey($purchase->id)
                ->with(['company', 'branch', 'inspections', 'items.inspection', 'items.variant.product'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === UsedPhonePurchaseStatus::POSTED || $locked->stock_movement_id !== null) {
                throw ValidationException::withMessages([
                    'purchase' => 'Pembelian HP bekas ini sudah diposting sebelumnya.',
                ]);
            }

            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'purchase' => 'Transaksi yang ditolak atau dibatalkan tidak dapat diposting.',
                ]);
            }

            if ($locked->inspections->contains('inspection_result', UsedPhoneInspection::RESULT_FAIL)) {
                throw ValidationException::withMessages([
                    'purchase' => 'Transaksi dengan hasil inspeksi FAIL tidak dapat diposting.',
                ]);
            }

            $maxWithoutApproval = BigDecimal::of((string) config('erp.used_phone.max_price_without_approval', '5000000.00'))->toScale(2);
            $totalDecimal = BigDecimal::of((string) $locked->total)->toScale(2);

            if ($totalDecimal->isGreaterThan($maxWithoutApproval) && $locked->status !== UsedPhonePurchaseStatus::APPROVED) {
                throw ValidationException::withMessages([
                    'purchase' => "Total pembelian ({$totalDecimal}) melebihi batas ({$maxWithoutApproval}) dan memerlukan approval terlebih dahulu.",
                ]);
            }

            $finance = $this->financeBootstrap->ensureForCompany($locked->company);
            $accounts = $finance['accounts'];

            $method = PaymentMethod::query()
                ->forCompany($locked->company_id)
                ->where('is_active', true)
                ->find((int) ($paymentData['payment_method_id'] ?? 0));

            if (! $method) {
                throw ValidationException::withMessages([
                    'payment_method_id' => 'Metode pembayaran tidak valid.',
                ]);
            }

            $finAccount = ! empty($paymentData['financial_account_id'])
                ? FinancialAccount::query()->forCompany($locked->company_id)->where('is_active', true)->find((int) $paymentData['financial_account_id'])
                : $this->financeBootstrap->defaultFinancialAccountForMethod($locked->company, $method);

            if (! $finAccount) {
                throw ValidationException::withMessages([
                    'financial_account_id' => 'Akun kas/bank pembayaran tidak valid.',
                ]);
            }

            $requireQc = (bool) config('erp.used_phone.require_qc_before_available', true);
            $initialSerialStatus = $requireQc ? SerialStatus::RECEIVED->value : SerialStatus::AVAILABLE->value;

            $movementItems = [];
            foreach ($locked->items as $item) {
                $insp = $item->inspection;
                $movementItems[] = [
                    'product_variant_id' => $item->product_variant_id,
                    'from_warehouse_id' => null,
                    'to_warehouse_id' => $item->target_warehouse_id,
                    'quantity' => '1',
                    'unit_cost' => (string) $item->agreed_price,
                    'new_serials' => [[
                        'imei1' => $insp->imei1,
                        'imei2' => $insp->imei2,
                        'serial_number' => $insp->serial_number,
                        'condition' => ProductCondition::USED->value,
                        'unit_cost' => (string) $item->agreed_price,
                        'status' => $initialSerialStatus,
                    ]],
                ];
            }

            $movement = $this->ledgerService->postMovement(
                company: $locked->company,
                branch: $locked->branch,
                actor: $actor,
                type: StockMovementType::USED_PURCHASE,
                items: $movementItems,
                referenceType: UsedPhonePurchase::class,
                referenceId: $locked->id,
                notes: "Pembelian HP Bekas {$locked->purchase_number}",
            );

            $now = now('UTC');

            // Link newly created ProductSerials back to UsedPhoneItems
            foreach ($locked->items as $item) {
                $serial = ProductSerial::query()
                    ->where('company_id', $locked->company_id)
                    ->where('imei1', $item->inspection->imei1)
                    ->firstOrFail();

                $item->forceFill([
                    'product_serial_id' => $serial->id,
                    'qc_released_at' => $requireQc ? null : $now,
                    'qc_released_by' => $requireQc ? null : $actor->id,
                ])->save();
            }

            // Record unified Finance Payment (OUT) + PaymentAllocation
            $paySeq = $this->sequenceService->nextNumber($locked->company, 'PAYMENT', 'PAY', $locked->branch);
            $payment = Payment::query()->create([
                'company_id' => $locked->company_id,
                'branch_id' => $locked->branch_id,
                'payment_number' => $paySeq->formattedNumber,
                'direction' => Payment::DIRECTION_OUT,
                'payment_method_id' => $method->id,
                'financial_account_id' => $finAccount->id,
                'amount' => (string) $totalDecimal,
                'paid_at' => $now,
                'status' => 'POSTED',
                'reference_type' => UsedPhonePurchase::class,
                'reference_id' => $locked->id,
                'created_by' => $actor->id,
            ]);

            PaymentAllocation::query()->create([
                'payment_id' => $payment->id,
                'allocatable_type' => UsedPhonePurchase::class,
                'allocatable_id' => $locked->id,
                'amount' => (string) $totalDecimal,
            ]);

            // Balanced Double-Entry Journal: Debit Inventory (1301), Credit Cash/Bank
            $journal = $this->journalService->postBalancedJournal(
                company: $locked->company,
                branch: $locked->branch,
                actor: $actor,
                description: "Pembelian HP Bekas {$locked->purchase_number} ({$payment->payment_number})",
                lines: [
                    [
                        'account_id' => $accounts[CoreFinanceBootstrapService::ACC_INVENTORY]->id,
                        'debit' => (string) $totalDecimal,
                        'description' => "Persediaan HP Bekas {$locked->purchase_number}",
                    ],
                    [
                        'account_id' => $finAccount->account_id,
                        'credit' => (string) $totalDecimal,
                        'description' => "Pembayaran {$method->name} {$locked->purchase_number}",
                    ],
                ],
                sourceType: UsedPhonePurchase::class,
                sourceId: $locked->id,
                transactionDate: $now,
            );

            $locked->forceFill([
                'status' => UsedPhonePurchaseStatus::POSTED,
                'posted_by' => $actor->id,
                'posted_at' => $now,
                'stock_movement_id' => $movement->id,
                'financial_transaction_id' => $journal->id,
            ])->save();

            return $locked->refresh()->load(['items.serial', 'movement', 'journal.lines.account', 'paymentAllocations.payment']);
        });
    }

    /**
     * Release a posted used phone unit from QC (RECEIVED) to saleable stock (AVAILABLE).
     */
    public function releaseToAvailable(UsedPhonePurchase $purchase, UsedPhoneItem $item, User $actor): UsedPhoneItem
    {
        if ($purchase->status !== UsedPhonePurchaseStatus::POSTED || $item->product_serial_id === null) {
            throw ValidationException::withMessages([
                'item' => 'Unit hanya dapat dirilis ke AVAILABLE setelah pembelian berstatus POSTED.',
            ]);
        }

        return DB::transaction(function () use ($item, $actor): UsedPhoneItem {
            /** @var ProductSerial $serial */
            $serial = ProductSerial::query()->whereKey($item->product_serial_id)->lockForUpdate()->firstOrFail();

            if ($serial->status === SerialStatus::AVAILABLE) {
                throw ValidationException::withMessages([
                    'item' => 'Unit ini sudah berstatus AVAILABLE untuk dijual.',
                ]);
            }

            if (! $serial->status->canTransitionTo(SerialStatus::AVAILABLE)) {
                throw ValidationException::withMessages([
                    'item' => "Unit berstatus {$serial->status->value} tidak dapat langsung dirilis ke AVAILABLE.",
                ]);
            }

            $serial->forceFill(['status' => SerialStatus::AVAILABLE->value])->save();

            $item->forceFill([
                'qc_released_at' => now('UTC'),
                'qc_released_by' => $actor->id,
            ])->save();

            return $item->refresh()->load('serial');
        });
    }

    private function normalizeIdentifier(mixed $raw, string $field, bool $required): ?string
    {
        $val = strtoupper(trim((string) ($raw ?? '')));
        if ($val === '') {
            if ($required) {
                throw ValidationException::withMessages([$field => 'IMEI1 wajib diisi.']);
            }

            return null;
        }

        if (! preg_match('/^[A-Z0-9-]{8,40}$/', $val)) {
            throw ValidationException::withMessages([$field => 'Format IMEI/Serial tidak valid (8-40 karakter alfanumerik).']);
        }

        return $val;
    }

    private function assertIdentifierNotDuplicate(int $companyId, string $identifier, string $field): void
    {
        if (SerialIdentifier::query()->where('identifier_value', $identifier)->exists()) {
            throw ValidationException::withMessages([
                $field => "IMEI/Serial {$identifier} sudah terdaftar di inventori.",
            ]);
        }

        $existsInOpenInspection = UsedPhoneInspection::query()
            ->where(function ($q) use ($identifier): void {
                $q->where('imei1', $identifier)
                    ->orWhere('imei2', $identifier)
                    ->orWhere('serial_number', $identifier);
            })
            ->whereHas('purchase', static fn ($pq) => $pq
                ->where('company_id', $companyId)
                ->whereNotIn('status', [UsedPhonePurchaseStatus::REJECTED->value, UsedPhonePurchaseStatus::CANCELLED->value])
            )
            ->exists();

        if ($existsInOpenInspection) {
            throw ValidationException::withMessages([
                $field => "IMEI/Serial {$identifier} sedang diproses pada pembelian HP bekas lain.",
            ]);
        }
    }
}
