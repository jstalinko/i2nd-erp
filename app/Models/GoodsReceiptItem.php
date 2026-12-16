<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class GoodsReceiptItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'goods_receipt_id',
        'purchase_order_item_id',
        'product_variant_id',
        'qty_expected',
        'qty_received',
        'returned_qty',
        'unit_cost',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_expected' => 'decimal:4',
            'qty_received' => 'decimal:4',
            'returned_qty' => 'decimal:4',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function serials(): BelongsToMany
    {
        return $this->belongsToMany(ProductSerial::class, 'goods_receipt_serials')
            ->withTimestamps();
    }

    public function returnableQuantity(): string
    {
        $remaining = BigDecimal::of((string) $this->qty_received)
            ->minus(BigDecimal::of((string) $this->returned_qty));

        return (string) ($remaining->isNegative() ? BigDecimal::zero() : $remaining)->toScale(4);
    }
}
