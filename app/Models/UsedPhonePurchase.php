<?php

namespace App\Models;

use App\Enums\UsedPhonePurchaseStatus;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class UsedPhonePurchase extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'purchase_number',
        'customer_id',
        'purchase_date',
        'status',
        'offered_total',
        'subtotal',
        'total',
        'notes',
        'rejected_reason',
        'created_by',
        'approved_by',
        'approved_at',
        'posted_by',
        'posted_at',
        'stock_movement_id',
        'financial_transaction_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => UsedPhonePurchaseStatus::class,
            'purchase_date' => 'date',
            'offered_total' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $purchase): void {
            $orig = $purchase->getOriginal('status');
            $origEnum = $orig instanceof UsedPhonePurchaseStatus ? $orig : UsedPhonePurchaseStatus::tryFrom((string) $orig);
            if ($origEnum === UsedPhonePurchaseStatus::POSTED) {
                throw new DomainException('Pembelian HP bekas yang sudah POSTED bersifat immutable.');
            }
        });

        static::deleting(static function (self $purchase): void {
            $orig = $purchase->getOriginal('status');
            $origEnum = $orig instanceof UsedPhonePurchaseStatus ? $orig : UsedPhonePurchaseStatus::tryFrom((string) $orig);
            if ($origEnum === UsedPhonePurchaseStatus::POSTED) {
                throw new DomainException('Pembelian HP bekas yang sudah POSTED tidak boleh dihapus.');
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'financial_transaction_id');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(UsedPhoneInspection::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(UsedPhoneItem::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderByDesc('id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'allocatable_id')
            ->where('allocatable_type', self::class);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('used_phone_purchases.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        return $query->whereIn('used_phone_purchases.branch_id', $user->accessibleBranchIds());
    }
}
