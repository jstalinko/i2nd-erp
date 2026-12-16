<?php

namespace App\Services\Inventory;

use App\Enums\SerialStatus;
use App\Enums\StockReservationStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Foundation\ActiveContextService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockReservationService
{
    public function __construct(
        private readonly StockLedgerService $ledgerService,
        private readonly ActiveContextService $contextService,
        private readonly ProductCatalogService $catalogService,
    ) {}

    public function reserve(
        Company $company,
        Branch $branch,
        Warehouse $warehouse,
        ProductVariant $variant,
        string $quantity,
        string $referenceType,
        int $referenceId,
        User $actor,
        ?ProductSerial $serial = null,
        ?Carbon $expiresAt = null,
    ): StockReservation {
        $this->contextService->assertUsableForTransaction($company, $branch, $warehouse);
        $this->catalogService->assertVariantUsableForTransaction($variant);

        if (! preg_match('/^\d+(\.\d{1,4})?$/', trim($quantity))) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity reservasi harus berupa angka positif.',
            ]);
        }

        $qtyDecimal = BigDecimal::of(trim($quantity))->toScale(4);
        if (! $qtyDecimal->isPositive()) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantity reservasi harus lebih besar dari 0.',
            ]);
        }

        return DB::transaction(function () use (
            $company,
            $branch,
            $warehouse,
            $variant,
            $qtyDecimal,
            $referenceType,
            $referenceId,
            $actor,
            $serial,
            $expiresAt,
        ): StockReservation {
            $balance = $this->ledgerService->lockOrCreateBalance($warehouse->id, $variant->id);
            $available = BigDecimal::of((string) $balance->quantity)
                ->minus(BigDecimal::of((string) $balance->reserved_quantity));

            if ($available->isLessThan($qtyDecimal)) {
                throw ValidationException::withMessages([
                    'quantity' => "Stok tersedia tidak mencukupi untuk reservasi (tersedia: {$available->toScale(4)}).",
                ]);
            }

            $lockedSerial = null;
            if ($variant->product->isSerialized()) {
                if (! $qtyDecimal->isEqualTo(BigDecimal::one())) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Reservasi produk SERIALIZED harus berjumlah tepat 1 unit per serial.',
                    ]);
                }

                if ($serial === null) {
                    throw ValidationException::withMessages([
                        'product_serial_id' => 'Serial/IMEI wajib dipilih untuk reservasi produk SERIALIZED.',
                    ]);
                }

                /** @var ProductSerial $lockedSerial */
                $lockedSerial = ProductSerial::query()
                    ->whereKey($serial->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedSerial->product_variant_id !== (int) $variant->id
                    || (int) $lockedSerial->warehouse_id !== (int) $warehouse->id
                    || $lockedSerial->status !== SerialStatus::AVAILABLE) {
                    throw ValidationException::withMessages([
                        'product_serial_id' => "Serial {$lockedSerial->imei1} tidak tersedia untuk direservasi pada gudang ini.",
                    ]);
                }

                $lockedSerial->status = SerialStatus::RESERVED;
                $lockedSerial->save();
            }

            // Reservation reduces AVAILABLE stock by increasing reserved_quantity (physical quantity stays intact)
            $balance->reserved_quantity = (string) BigDecimal::of((string) $balance->reserved_quantity)
                ->plus($qtyDecimal)
                ->toScale(4);
            $balance->save();

            return StockReservation::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
                'product_serial_id' => $lockedSerial?->id,
                'reference_type' => trim($referenceType),
                'reference_id' => $referenceId,
                'quantity' => (string) $qtyDecimal,
                'status' => StockReservationStatus::ACTIVE->value,
                'expires_at' => $expiresAt,
                'created_by' => $actor->id,
            ]);
        }, 5);
    }

    public function release(StockReservation $reservation): StockReservation
    {
        return DB::transaction(function () use ($reservation): StockReservation {
            /** @var StockReservation $locked */
            $locked = StockReservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StockReservationStatus::ACTIVE) {
                throw ValidationException::withMessages([
                    'reservation' => 'Hanya reservasi berstatus ACTIVE yang dapat dilepas.',
                ]);
            }

            $balance = $this->ledgerService->lockOrCreateBalance($locked->warehouse_id, $locked->product_variant_id);
            $newReserved = BigDecimal::of((string) $balance->reserved_quantity)
                ->minus(BigDecimal::of((string) $locked->quantity));

            $balance->reserved_quantity = (string) ($newReserved->isNegative() ? BigDecimal::zero() : $newReserved)->toScale(4);
            $balance->save();

            if ($locked->product_serial_id !== null) {
                $serial = ProductSerial::query()->whereKey($locked->product_serial_id)->lockForUpdate()->first();
                if ($serial && $serial->status === SerialStatus::RESERVED) {
                    $serial->status = SerialStatus::AVAILABLE;
                    $serial->save();
                }
            }

            $locked->status = StockReservationStatus::RELEASED;
            $locked->save();

            return $locked->refresh();
        }, 5);
    }
}
