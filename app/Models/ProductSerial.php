<?php

namespace App\Models;

use App\Enums\ProductCondition;
use App\Enums\SerialStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductSerial extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'product_variant_id',
        'imei1',
        'imei2',
        'serial_number',
        'warehouse_id',
        'status',
        'condition',
        'unit_cost',
        'received_at',
        'sold_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SerialStatus::class,
            'condition' => ProductCondition::class,
            'unit_cost' => 'decimal:2',
            'received_at' => 'datetime',
            'sold_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function identifiers(): HasMany
    {
        return $this->hasMany(SerialIdentifier::class);
    }

    public function movementItems(): BelongsToMany
    {
        return $this->belongsToMany(StockMovementItem::class, 'stock_movement_serials')
            ->withTimestamps();
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('product_serials.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        $accessibleWarehouseIds = Warehouse::query()
            ->accessibleBy($user)
            ->pluck('warehouses.id')
            ->all();

        $accessibleBranchIds = $user->accessibleBranchIds();

        return $query->where(function (Builder $scoped) use ($accessibleWarehouseIds, $accessibleBranchIds): void {
            if ($accessibleWarehouseIds !== []) {
                $scoped->whereIn('product_serials.warehouse_id', $accessibleWarehouseIds);
            }

            if ($accessibleBranchIds !== []) {
                $scoped->orWhereHas('movementItems.movement', static function (Builder $mq) use ($accessibleBranchIds): void {
                    $mq->whereIn('branch_id', $accessibleBranchIds);
                });
            }

            if ($accessibleWarehouseIds === [] && $accessibleBranchIds === []) {
                $scoped->whereRaw('1 = 0');
            }
        });
    }
}
