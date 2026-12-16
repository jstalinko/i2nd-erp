<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransferItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_transfer_id',
        'product_variant_id',
        'quantity',
        'received_quantity',
        'discrepancy_quantity',
        'unit_cost',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'received_quantity' => 'decimal:4',
            'discrepancy_quantity' => 'decimal:4',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function serials(): BelongsToMany
    {
        return $this->belongsToMany(ProductSerial::class, 'stock_transfer_serials')
            ->withPivot(['status', 'received_at', 'discrepancy_notes'])
            ->withTimestamps();
    }

    public function discrepancies(): HasMany
    {
        return $this->hasMany(StockTransferDiscrepancy::class);
    }

    /**
     * Quantity still physically sitting in transit (not yet received and not yet written off as approved discrepancy).
     */
    public function remainingTransitQuantity(): string
    {
        $qty = BigDecimal::of((string) $this->quantity);
        $received = BigDecimal::of((string) $this->received_quantity);
        $disc = BigDecimal::of((string) $this->discrepancy_quantity);
        $rem = $qty->minus($received)->minus($disc);

        return (string) ($rem->isNegative() ? BigDecimal::zero() : $rem)->toScale(4);
    }
}
