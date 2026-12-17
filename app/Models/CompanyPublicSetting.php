<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CompanyPublicSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'website_title',
        'tagline',
        'short_description',
        'logo_disk',
        'logo_path',
        'central_phone',
        'central_whatsapp',
        'central_email',
        'central_address',
        'social_links',
        'show_public_price',
        'show_sparepart_category',
        'sellable_warehouse_types',
        'low_stock_threshold',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'sellable_warehouse_types' => 'array',
            'show_public_price' => 'boolean',
            'show_sparepart_category' => 'boolean',
            'low_stock_threshold' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        if (str_starts_with($this->logo_path, 'http://') || str_starts_with($this->logo_path, 'https://')) {
            return $this->logo_path;
        }

        return Storage::disk($this->logo_disk ?: 'public')->url($this->logo_path);
    }
}
