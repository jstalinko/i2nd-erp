<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceDiagnosis extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'service_ticket_id',
        'diagnosis',
        'estimated_labor',
        'estimated_parts',
        'total_estimate',
        'customer_approved_at',
        'approved_notes',
        'notes',
        'diagnosed_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estimated_labor' => 'decimal:2',
            'estimated_parts' => 'decimal:2',
            'total_estimate' => 'decimal:2',
            'customer_approved_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(ServiceTicket::class, 'service_ticket_id');
    }

    public function diagnoser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diagnosed_by');
    }
}
