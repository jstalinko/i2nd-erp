<?php

namespace App\Models;

use App\Enums\ProductType;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'category_id',
        'brand_id',
        'sku',
        'name',
        'product_type',
        'description',
        'images',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_type' => ProductType::class,
            'images' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function activeVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->where('is_active', true);
    }

    public function barcodes(): HasManyThrough
    {
        return $this->hasManyThrough(ProductBarcode::class, ProductVariant::class);
    }

    public function publicProfile(): HasOne
    {
        return $this->hasOne(ProductPublicProfile::class);
    }

    public function productImages(): HasMany
    {
        return $this->hasMany(ProductImage::class)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function placeholderImageUrl(): string
    {
        $label = Str::limit(trim($this->name) !== '' ? trim($this->name) : 'Product', 32, '');

        return 'https://placehold.co/600x450/f1f5f9/334155.png?text='.rawurlencode($label);
    }

    /**
     * Resolve all optional product image URLs (from products.images JSON column + product_images table).
     *
     * @return list<array{id: int|null, url: string, alt_text: string, is_primary: bool, variant_id: int|null, is_placeholder: bool}>
     */
    public function resolvedPublicImages(): array
    {
        $items = [];
        $seen = [];

        $columnImages = is_array($this->images) ? $this->images : [];
        foreach ($columnImages as $entry) {
            $raw = is_array($entry) ? ($entry['url'] ?? $entry['path'] ?? null) : $entry;
            if (! is_string($raw) || trim($raw) === '') {
                continue;
            }
            $trimmed = trim($raw);
            if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
                $url = $trimmed;
            } elseif (str_starts_with($trimmed, '/')) {
                $url = url($trimmed);
            } else {
                $url = Storage::disk('public')->url($trimmed);
            }

            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;

            $items[] = [
                'id' => null,
                'url' => $url,
                'alt_text' => is_array($entry) && is_string($entry['alt_text'] ?? null) && trim($entry['alt_text']) !== ''
                    ? trim($entry['alt_text'])
                    : $this->name,
                'is_primary' => $items === [],
                'variant_id' => null,
                'is_placeholder' => false,
            ];
        }

        if ($this->relationLoaded('productImages')) {
            foreach ($this->productImages as $img) {
                $url = $img->publicUrl();
                if (isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;

                $items[] = [
                    'id' => $img->id,
                    'url' => $url,
                    'alt_text' => $img->alt_text ?? $this->name,
                    'is_primary' => $items === [] || $img->is_primary,
                    'variant_id' => $img->product_variant_id,
                    'is_placeholder' => false,
                ];
            }
        }

        if ($items === []) {
            $items[] = [
                'id' => null,
                'url' => $this->placeholderImageUrl(),
                'alt_text' => $this->name,
                'is_primary' => true,
                'variant_id' => null,
                'is_placeholder' => true,
            ];
        }

        return $items;
    }

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where('company_id', $companyId);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isSerialized(): bool
    {
        return $this->product_type === ProductType::SERIALIZED;
    }

    public function isQuantity(): bool
    {
        return $this->product_type === ProductType::QUANTITY;
    }

    public function hasActiveVariant(): bool
    {
        if ($this->relationLoaded('variants')) {
            return $this->variants->contains('is_active', true);
        }

        return $this->activeVariants()->exists();
    }
}
