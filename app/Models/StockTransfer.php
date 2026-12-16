<?php

namespace App\Models;

use App\Enums\StockTransferStatus;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'transfer_number',
        'source_warehouse_id',
        'transit_warehouse_id',
        'destination_warehouse_id',
        'requested_by',
        'approved_by',
        'shipped_by',
        'received_by',
        'status',
        'notes',
        'rejected_reason',
        'requested_at',
        'approved_at',
        'shipped_at',
        'received_at',
        'ship_movement_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StockTransferStatus::class,
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'shipped_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(static function (self $transfer): void {
            $orig = $transfer->getOriginal('status');
            $origEnum = $orig instanceof StockTransferStatus ? $orig : StockTransferStatus::tryFrom((string) $orig);

            if ($origEnum !== null && $origEnum->isShippedOrLater()) {
                throw new DomainException('Transfer stok yang sudah dikirim/posted tidak boleh dihapus.');
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function sourceWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    public function transitWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'transit_warehouse_id');
    }

    public function destinationWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function shipper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipped_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function shipMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'ship_movement_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function discrepancies(): HasMany
    {
        return $this->hasMany(StockTransferDiscrepancy::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'reference_id')
            ->where('reference_type', self::class);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('stock_transfers.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        $branchIds = $user->accessibleBranchIds();

        return $query->where(function (Builder $nested) use ($branchIds): void {
            $nested->whereHas('sourceWarehouse', static fn (Builder $wq) => $wq->whereIn('branch_id', $branchIds))
                ->orWhereHas('destinationWarehouse', static fn (Builder $wq) => $wq->whereIn('branch_id', $branchIds));
        });
    }
}
