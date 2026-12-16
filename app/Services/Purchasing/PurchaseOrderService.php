<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly ProductCatalogService $catalogService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, Branch $branch, Warehouse $warehouse, Supplier $supplier, User $actor, array $data): PurchaseOrder
    {
        $this->contextService->assertUsableForTransaction($company, $branch, $warehouse);

        if ((int) $supplier->company_id !== (int) $company->id || ! $supplier->is_active) {
            throw ValidationException::withMessages([
                'supplier_id' => 'Supplier tidak valid atau berstatus nonaktif.',
            ]);
        }

        $items = $data['items'] ?? [];
        if (! is_array($items) || $items === []) {
            throw ValidationException::withMessages([
                'items' => 'Purchase Order harus memiliki minimal satu item.',
            ]);
        }

        return DB::transaction(function () use ($company, $branch, $warehouse, $supplier, $actor, $data, $items): PurchaseOrder {
            $generated = $this->sequenceService->nextNumber($company, 'PURCHASE_ORDER', 'PO', $branch);

            $subtotal = BigDecimal::zero()->toScale(2);
            $discountTotal = BigDecimal::zero()->toScale(2);
            $taxTotal = BigDecimal::zero()->toScale(2);
            $grandTotal = BigDecimal::zero()->toScale(2);

            $preparedItems = [];
            foreach ($items as $idx => $itemData) {
                /** @var ProductVariant|null $variant */
                $variant = ProductVariant::query()->with(['product', 'unit'])->find((int) ($itemData['product_variant_id'] ?? 0));
                if (! $variant || (int) $variant->product->company_id !== (int) $company->id) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.product_variant_id" => 'Varian produk tidak valid untuk perusahaan ini.',
                    ]);
                }

                $this->catalogService->assertVariantUsableForTransaction($variant);

                $qty = BigDecimal::of(trim((string) $itemData['quantity']))->toScale(4);
                if (! $qty->isPositive()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Quantity harus lebih besar dari 0.',
                    ]);
                }

                if ($variant->product->isSerialized() && $qty->stripTrailingZeros()->getScale() > 0) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Quantity produk SERIALIZED harus bilangan bulat.',
                    ]);
                }

                $unitPrice = BigDecimal::of(trim((string) $itemData['unit_price']))->toScale(2);
                $discount = BigDecimal::of(trim((string) ($itemData['discount_amount'] ?? '0')))->toScale(2);
                $tax = BigDecimal::of(trim((string) ($itemData['tax_amount'] ?? '0')))->toScale(2);

                $gross = $qty->multipliedBy($unitPrice)->toScale(2, RoundingMode::HALF_UP);
                if ($discount->isGreaterThan($gross)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.discount_amount" => 'Diskon tidak boleh melebihi subtotal item.',
                    ]);
                }

                $lineTotal = $gross->minus($discount)->plus($tax)->toScale(2);

                $subtotal = $subtotal->plus($gross)->toScale(2);
                $discountTotal = $discountTotal->plus($discount)->toScale(2);
                $taxTotal = $taxTotal->plus($tax)->toScale(2);
                $grandTotal = $grandTotal->plus($lineTotal)->toScale(2);

                $preparedItems[] = [
                    'product_variant_id' => $variant->id,
                    'quantity' => (string) $qty,
                    'unit_price' => (string) $unitPrice,
                    'discount_amount' => (string) $discount,
                    'tax_amount' => (string) $tax,
                    'line_total' => (string) $lineTotal,
                ];
            }

            $po = PurchaseOrder::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'po_number' => $generated->formattedNumber,
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'status' => PurchaseOrderStatus::DRAFT->value,
                'subtotal' => (string) $subtotal,
                'discount_total' => (string) $discountTotal,
                'tax_total' => (string) $taxTotal,
                'grand_total' => (string) $grandTotal,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'created_by' => $actor->id,
            ]);

            foreach ($preparedItems as $item) {
                PurchaseOrderItem::query()->create([
                    'purchase_order_id' => $po->id,
                    ...$item,
                ]);
            }

            return $po->load(['supplier', 'branch', 'warehouse', 'items.variant.product']);
        });
    }

    public function submit(PurchaseOrder $po): PurchaseOrder
    {
        if ($po->status !== PurchaseOrderStatus::DRAFT) {
            throw ValidationException::withMessages([
                'purchase_order' => 'Hanya PO berstatus DRAFT yang dapat diajukan untuk approval.',
            ]);
        }

        $po->status = PurchaseOrderStatus::PENDING_APPROVAL;
        $po->save();

        return $po->refresh();
    }

    /**
     * Approving a PO marks it ready for goods receipt; it NEVER adds stock automatically.
     */
    public function approve(PurchaseOrder $po, User $approver): PurchaseOrder
    {
        if ($po->status !== PurchaseOrderStatus::PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'purchase_order' => 'Hanya PO berstatus PENDING_APPROVAL yang dapat disetujui.',
            ]);
        }

        if ((int) $po->created_by === (int) $approver->id && ! $approver->hasGlobalBranchAccess()) {
            throw ValidationException::withMessages([
                'purchase_order' => 'Pembuat PO tidak dapat menyetujui PO miliknya sendiri (maker-checker).',
            ]);
        }

        $po->forceFill([
            'status' => PurchaseOrderStatus::APPROVED->value,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => null,
        ])->save();

        return $po->refresh();
    }

    public function reject(PurchaseOrder $po, User $approver, string $reason): PurchaseOrder
    {
        if ($po->status !== PurchaseOrderStatus::PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'purchase_order' => 'Hanya PO berstatus PENDING_APPROVAL yang dapat ditolak.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'rejected_reason' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        $po->forceFill([
            'status' => PurchaseOrderStatus::REJECTED->value,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => trim($reason),
        ])->save();

        return $po->refresh();
    }

    public function cancel(PurchaseOrder $po): PurchaseOrder
    {
        if (! in_array($po->status, [PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::PENDING_APPROVAL, PurchaseOrderStatus::APPROVED], true)) {
            throw ValidationException::withMessages([
                'purchase_order' => 'PO yang sudah memiliki penerimaan barang tidak dapat dibatalkan.',
            ]);
        }

        if ($po->goodsReceipts()->exists()) {
            throw ValidationException::withMessages([
                'purchase_order' => 'PO yang sudah memiliki goods receipt tidak dapat dibatalkan.',
            ]);
        }

        $po->status = PurchaseOrderStatus::CANCELLED;
        $po->save();

        return $po->refresh();
    }
}
