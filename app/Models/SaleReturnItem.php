<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SaleReturnItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'sale_return_id',
        'sale_item_id',
        'quantity',
        'condition',
        'restock_warehouse_id',
        'unit_cost',
        'refund_amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:2',
            'refund_amount' => 'decimal:2',
        ];
    }

    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class);
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    public function restockWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'restock_warehouse_id');
    }

    public function serials(): BelongsToMany
    {
        return $this->belongsToMany(ProductSerial::class, 'sale_return_serials')
            ->withTimestamps();
    }
}
