<?php

namespace App\Models;

use App\Enums\StockMovementType;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StockMovement extends Model
{
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_POSTED = 'POSTED';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'movement_number',
        'movement_type',
        'reference_type',
        'reference_id',
        'reversed_movement_id',
        'status',
        'notes',
        'posted_at',
        'posted_by',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'movement_type' => StockMovementType::class,
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $movement): void {
            if ($movement->getOriginal('status') === self::STATUS_POSTED) {
                throw new DomainException('Stock movement yang sudah POSTED bersifat immutable dan tidak boleh diubah.');
            }
        });

        static::deleting(static function (self $movement): void {
            if ($movement->getOriginal('status') === self::STATUS_POSTED) {
                throw new DomainException('Stock movement yang sudah POSTED tidak boleh dihapus; gunakan reversal.');
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockMovementItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversedMovement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_movement_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversed_movement_id');
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('stock_movements.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        return $query->whereIn('stock_movements.branch_id', $user->accessibleBranchIds());
    }
}
