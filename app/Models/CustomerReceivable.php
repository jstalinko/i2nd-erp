<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerReceivable extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'customer_id',
        'sale_id',
        'due_date',
        'total',
        'paid_total',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function outstandingBalance(): string
    {
        $rem = BigDecimal::of((string) $this->total)->minus(BigDecimal::of((string) $this->paid_total));

        return (string) ($rem->isNegative() ? BigDecimal::zero() : $rem)->toScale(2);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('customer_receivables.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        return $query->whereIn('customer_receivables.branch_id', $user->accessibleBranchIds());
    }
}
