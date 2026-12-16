<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsedPhoneItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'used_phone_purchase_id',
        'used_phone_inspection_id',
        'product_variant_id',
        'product_serial_id',
        'offered_price',
        'agreed_price',
        'target_warehouse_id',
        'qc_released_at',
        'qc_released_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offered_price' => 'decimal:2',
            'agreed_price' => 'decimal:2',
            'qc_released_at' => 'datetime',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(UsedPhonePurchase::class, 'used_phone_purchase_id');
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(UsedPhoneInspection::class, 'used_phone_inspection_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }

    public function targetWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'target_warehouse_id');
    }

    public function qcReleaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qc_released_by');
    }
}
