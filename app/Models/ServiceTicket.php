<?php

namespace App\Models;

use App\Enums\ServiceTicketStatus;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ServiceTicket extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'ticket_number',
        'customer_id',
        'device_brand',
        'device_model',
        'imei',
        'serial_number',
        'complaint',
        'physical_condition',
        'accessories_notes',
        'assigned_technician_id',
        'status',
        'labor_fee',
        'parts_fee',
        'total_fee',
        'paid_total',
        'qc_passed_at',
        'qc_passed_by',
        'qc_notes',
        'received_at',
        'promised_at',
        'delivered_at',
        'created_by',
        'financial_transaction_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ServiceTicketStatus::class,
            'labor_fee' => 'decimal:2',
            'parts_fee' => 'decimal:2',
            'total_fee' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'qc_passed_at' => 'datetime',
            'received_at' => 'datetime',
            'promised_at' => 'datetime',
            'delivered_at' => 'datetime',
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function qcChecker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qc_passed_by');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'financial_transaction_id');
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(ServiceDiagnosis::class)->orderByDesc('id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(ServicePart::class)->orderBy('id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ServiceStatusHistory::class)->orderBy('id');
    }

    public function warranty(): HasOne
    {
        return $this->hasOne(ServiceWarranty::class);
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

    public function remainingBalance(): string
    {
        $rem = BigDecimal::of((string) $this->total_fee)->minus(BigDecimal::of((string) $this->paid_total));

        return (string) ($rem->isNegative() ? BigDecimal::zero() : $rem)->toScale(2);
    }

    public static function userHasBroadBranchServiceAccess(User $user, ?int $branchId = null): bool
    {
        if ($user->hasGlobalBranchAccess()) {
            return true;
        }

        // Branch managers or supervisors who have approval/sales permissions see all tickets in their branch;
        // pure Technicians only see tickets assigned to them or created by them.
        return $user->hasPermission('sales.return', $branchId)
            || $user->hasPermission('inventory.approve', $branchId)
            || $user->hasPermission('transfer.approve', $branchId);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('service_tickets.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        $branchIds = $user->accessibleBranchIds();
        $query->whereIn('service_tickets.branch_id', $branchIds);

        if (self::userHasBroadBranchServiceAccess($user)) {
            return $query;
        }

        return $query->where(function (Builder $nested) use ($user): void {
            $nested->where('service_tickets.assigned_technician_id', $user->id)
                ->orWhere('service_tickets.created_by', $user->id);
        });
    }
}
