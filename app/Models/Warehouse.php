<?php

namespace App\Models;

use App\Enums\WarehouseType;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'type',
        'address',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => WarehouseType::class,
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function userAccesses(): HasMany
    {
        return $this->hasMany(UserBranchAccess::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasGlobalBranchAccess()) {
            return $query->whereHas('branch', function (Builder $branchQuery) use ($user): void {
                $branchQuery->where('company_id', $user->company_id);
            });
        }

        $accesses = $user->activeBranchAccesses();

        if ($accesses->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $outer) use ($accesses, $user): void {
            foreach ($accesses as $access) {
                $outer->orWhere(function (Builder $scoped) use ($access, $user): void {
                    $scoped->where('warehouses.branch_id', $access->branch_id)
                        ->whereHas('branch', function (Builder $branchQuery) use ($user): void {
                            $branchQuery->where('company_id', $user->company_id);
                        });

                    if ($access->warehouse_id !== null) {
                        $scoped->where('warehouses.id', $access->warehouse_id);
                    }
                });
            }
        });
    }
}
