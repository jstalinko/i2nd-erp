<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceWarranty extends Model
{
    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_EXPIRED = 'EXPIRED';

    public const STATUS_CLAIMED = 'CLAIMED';

    public const STATUS_VOID = 'VOID';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_ticket_id',
        'warranty_days',
        'warranty_start',
        'warranty_end',
        'terms',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'warranty_days' => 'integer',
            'warranty_start' => 'date',
            'warranty_end' => 'date',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(ServiceTicket::class, 'service_ticket_id');
    }
}
