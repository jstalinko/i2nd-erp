<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovementSerial extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_movement_item_id',
        'product_serial_id',
    ];

    public function movementItem(): BelongsTo
    {
        return $this->belongsTo(StockMovementItem::class, 'stock_movement_item_id');
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }
}
