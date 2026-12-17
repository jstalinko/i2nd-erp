<?php

namespace App\Models;

use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'code',
        'name',
        'address',
        'city',
        'province',
        'postal_code',
        'phone',
        'latitude',
        'longitude',
        'google_maps_url',
        'work_start_time',
        'work_end_time',
        'attendance_radius_meters',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'attendance_radius_meters' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function documentSequences(): HasMany
    {
        return $this->hasMany(DocumentSequence::class);
    }

    public function userAccesses(): HasMany
    {
        return $this->hasMany(UserBranchAccess::class);
    }

    public function publicProfile(): HasOne
    {
        return $this->hasOne(BranchPublicProfile::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('company_id', $companyId);
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if (! $user->is_active || $user->company_id === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('branches.company_id', $user->company_id);

        if ($user->hasGlobalBranchAccess()) {
            return $query;
        }

        return $query->whereIn('branches.id', $user->accessibleBranchIds());
    }

    public function hasDocuments(): bool
    {
        return $this->documentSequences()
            ->where('current_number', '>', 0)
            ->exists();
    }

    public function resolvedGoogleMapsUrl(): ?string
    {
        if ($this->google_maps_url !== null && trim($this->google_maps_url) !== '') {
            return trim($this->google_maps_url);
        }

        if ($this->latitude !== null && $this->longitude !== null) {
            return sprintf('https://www.google.com/maps?q=%s,%s', $this->latitude, $this->longitude);
        }

        return null;
    }
}
