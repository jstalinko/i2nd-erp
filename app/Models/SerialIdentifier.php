<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerialIdentifier extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_serial_id',
        'identifier_type',
        'identifier_value',
    ];

    public function serial(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }
}
