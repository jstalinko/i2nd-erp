<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchPublicProfile extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'branch_id',
        'slug',
        'whatsapp',
        'public_phone',
        'latitude',
        'longitude',
        'google_maps_url',
        'opening_hours',
        'is_public',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'opening_hours' => 'array',
            'is_public' => 'boolean',
            'sort_order' => 'integer',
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

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_public', true);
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
