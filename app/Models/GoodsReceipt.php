<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsReceipt extends Model
{
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_POSTED = 'POSTED';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'warehouse_id',
        'purchase_order_id',
        'receipt_number',
        'received_at',
        'status',
        'notes',
        'received_by',
        'posted_at',
        'stock_movement_id',
        'total_cost',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'posted_at' => 'datetime',
            'total_cost' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $receipt): void {
            if ($receipt->getOriginal('status') === self::STATUS_POSTED) {
                throw new DomainException('Goods receipt yang sudah POSTED bersifat immutable.');
            }
        });

        static::deleting(static function (self $receipt): void {
            if ($receipt->getOriginal('status') === self::STATUS_POSTED) {
                throw new DomainException('Goods receipt yang sudah POSTED tidak boleh dihapus.');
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

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function supplierInvoice(): HasOne
    {
        return $this->hasOne(SupplierInvoice::class);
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

        $query->where('goods_receipts.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        return $query->whereIn('goods_receipts.branch_id', $user->accessibleBranchIds());
    }
}
