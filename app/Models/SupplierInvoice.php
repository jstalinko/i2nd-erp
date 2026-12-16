<?php

namespace App\Models;

use App\Enums\SupplierInvoiceStatus;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierInvoice extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'supplier_id',
        'purchase_order_id',
        'goods_receipt_id',
        'invoice_number',
        'invoice_date',
        'due_date',
        'total',
        'credit_note_total',
        'paid_total',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'total' => 'decimal:2',
            'credit_note_total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'status' => SupplierInvoiceStatus::class,
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function outstandingBalance(): string
    {
        $balance = BigDecimal::of((string) $this->total)
            ->minus(BigDecimal::of((string) $this->credit_note_total))
            ->minus(BigDecimal::of((string) $this->paid_total));

        return (string) ($balance->isNegative() ? BigDecimal::zero() : $balance)->toScale(2);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('supplier_invoices.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        return $query->whereIn('supplier_invoices.branch_id', $user->accessibleBranchIds());
    }
}
