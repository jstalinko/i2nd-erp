<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SaleItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'sale_id',
        'product_variant_id',
        'quantity',
        'returned_quantity',
        'unit_price',
        'discount_amount',
        'tax_amount',
        'unit_cost',
        'line_total',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'returned_quantity' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function serials(): BelongsToMany
    {
        return $this->belongsToMany(ProductSerial::class, 'sale_item_serials')
            ->withPivot(['active_serial_key'])
            ->withTimestamps();
    }

    public function returnableQuantity(): string
    {
        $rem = BigDecimal::of((string) $this->quantity)
            ->minus(BigDecimal::of((string) $this->returned_quantity));

        return (string) ($rem->isNegative() ? BigDecimal::zero() : $rem)->toScale(4);
    }
}
