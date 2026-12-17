<?php

namespace App\Http\Controllers\Foundation;

use App\Enums\WarehouseType;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchPublicProfile;
use App\Models\CompanyPublicSetting;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductPublicProfile;
use App\Services\PublicApi\PublicCompanyResolver;
use App\Services\PublicApi\PublicSlugHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PublicWebsiteSettingsController extends Controller
{
    public function __construct(
        private readonly PublicCompanyResolver $companyResolver,
    ) {}

    public function edit(Request $request): Response|JsonResponse
    {
        $company = $request->user()?->company;
        abort_if($company === null, 403, 'Pengguna belum terhubung ke perusahaan.');

        Gate::authorize('view', $company);

        $company->load('publicSetting');
        $resolved = $this->companyResolver->resolvedSettings($company);
        $setting = $company->publicSetting;

        $branches = Branch::query()
            ->forCompany($company->id)
            ->with('publicProfile')
            ->orderBy('code')
            ->get()
            ->map(static function (Branch $branch): array {
                $profile = $branch->publicProfile;

                return [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'city' => $branch->city,
                    'province' => $branch->province,
                    'address' => $branch->address,
                    'phone' => $branch->phone,
                    'is_active' => $branch->is_active,
                    'profile' => [
                        'slug' => $profile?->slug ?? PublicSlugHelper::forBranch($branch),
                        'whatsapp' => $profile?->whatsapp ?? '',
                        'public_phone' => $profile?->public_phone ?? ($branch->phone ?? ''),
                        'latitude' => $profile?->latitude ?? $branch->latitude,
                        'longitude' => $profile?->longitude ?? $branch->longitude,
                        'google_maps_url' => $profile?->google_maps_url ?? ($branch->google_maps_url ?? ''),
                        'opening_hours' => $profile?->opening_hours ?? [
                            'monday' => '09:00-21:00',
                            'tuesday' => '09:00-21:00',
                            'wednesday' => '09:00-21:00',
                            'thursday' => '09:00-21:00',
                            'friday' => '09:00-21:00',
                            'saturday' => '09:00-21:00',
                            'sunday' => '10:00-20:00',
                        ],
                        'is_public' => $profile !== null ? $profile->is_public : true,
                        'sort_order' => $profile?->sort_order ?? 0,
                        'has_profile' => $profile !== null,
                    ],
                ];
            })
            ->values()
            ->all();

        $products = Product::query()
            ->forCompany($company->id)
            ->with(['category:id,code,name', 'brand:id,code,name', 'publicProfile', 'productImages'])
            ->orderBy('name')
            ->get()
            ->map(static function (Product $product): array {
                $profile = $product->publicProfile;

                return [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'product_type' => $product->product_type?->value,
                    'category_name' => $product->category?->name,
                    'brand_name' => $product->brand?->name,
                    'description' => $product->description ?? '',
                    'is_active' => $product->is_active,
                    'profile' => [
                        'slug' => $profile?->slug ?? PublicSlugHelper::forProduct($product),
                        'public_description' => $profile?->public_description ?? '',
                        'specifications' => is_array($profile?->specifications) ? $profile->specifications : [],
                        'is_public' => $profile !== null ? $profile->is_public : true,
                        'is_featured' => $profile !== null ? $profile->is_featured : false,
                        'sort_order' => $profile?->sort_order ?? 0,
                        'has_profile' => $profile !== null,
                    ],
                    'images' => $product->productImages->map(static fn (ProductImage $img): array => [
                        'id' => $img->id,
                        'url' => $img->publicUrl(),
                        'alt_text' => $img->alt_text ?? $product->name,
                        'is_primary' => $img->is_primary,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();

        $payload = [
            'companySetting' => [
                'website_title' => $setting?->website_title ?? $resolved['website_title'],
                'tagline' => $setting?->tagline ?? '',
                'short_description' => $setting?->short_description ?? '',
                'logo_url' => $resolved['logo_url'],
                'central_phone' => $setting?->central_phone ?? '',
                'central_whatsapp' => $setting?->central_whatsapp ?? '',
                'central_email' => $setting?->central_email ?? '',
                'central_address' => $setting?->central_address ?? '',
                'social_links' => [
                    'instagram' => (string) ($resolved['social_links']['instagram'] ?? ''),
                    'tiktok' => (string) ($resolved['social_links']['tiktok'] ?? ''),
                    'facebook' => (string) ($resolved['social_links']['facebook'] ?? ''),
                ],
                'show_public_price' => $resolved['show_public_price'],
                'show_sparepart_category' => $resolved['show_sparepart_category'],
                'sellable_warehouse_types' => $resolved['sellable_warehouse_types'],
                'low_stock_threshold' => $resolved['low_stock_threshold'],
            ],
            'branches' => $branches,
            'products' => $products,
            'warehouseTypeOptions' => [
                ['value' => WarehouseType::STORE->value, 'label' => 'Gudang Toko (STORE)'],
                ['value' => WarehouseType::MAIN->value, 'label' => 'Gudang Utama (MAIN)'],
                ['value' => WarehouseType::SERVICE->value, 'label' => 'Gudang Service (SERVICE)'],
            ],
            'canEdit' => $request->user()->can('update', $company),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Foundation/PublicWebsite/Settings', $payload);
    }

    public function updateCompany(Request $request): RedirectResponse|JsonResponse
    {
        $company = $request->user()?->company;
        abort_if($company === null, 403);
        Gate::authorize('update', $company);

        $validated = $request->validate([
            'website_title' => ['required', 'string', 'max:150'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'central_phone' => ['nullable', 'string', 'max:30'],
            'central_whatsapp' => ['nullable', 'string', 'max:30'],
            'central_email' => ['nullable', 'email', 'max:150'],
            'central_address' => ['nullable', 'string', 'max:1000'],
            'social_links' => ['nullable', 'array'],
            'social_links.instagram' => ['nullable', 'string', 'max:255'],
            'social_links.tiktok' => ['nullable', 'string', 'max:255'],
            'social_links.facebook' => ['nullable', 'string', 'max:255'],
            'show_public_price' => ['required', 'boolean'],
            'show_sparepart_category' => ['required', 'boolean'],
            'sellable_warehouse_types' => ['required', 'array', 'min:1'],
            'sellable_warehouse_types.*' => ['string', Rule::in([
                WarehouseType::STORE->value,
                WarehouseType::MAIN->value,
                WarehouseType::SERVICE->value,
            ])],
            'low_stock_threshold' => ['required', 'integer', 'min:1', 'max:1000'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        $setting = CompanyPublicSetting::query()->firstOrNew(['company_id' => $company->id]);

        if ($request->hasFile('logo')) {
            if ($setting->logo_path && ! str_starts_with($setting->logo_path, 'http')) {
                Storage::disk($setting->logo_disk ?: 'public')->delete($setting->logo_path);
            }
            $ext = strtolower($request->file('logo')->guessExtension() ?: 'png');
            $path = $request->file('logo')->storeAs(
                "public-website/{$company->id}",
                'logo-'.Str::uuid()->toString().'.'.$ext,
                'public'
            );
            $setting->logo_disk = 'public';
            $setting->logo_path = (string) $path;
        }

        $socialLinks = array_filter([
            'instagram' => isset($validated['social_links']['instagram']) ? trim((string) $validated['social_links']['instagram']) : '',
            'tiktok' => isset($validated['social_links']['tiktok']) ? trim((string) $validated['social_links']['tiktok']) : '',
            'facebook' => isset($validated['social_links']['facebook']) ? trim((string) $validated['social_links']['facebook']) : '',
        ], static fn (string $v): bool => $v !== '');

        $setting->fill([
            'website_title' => trim((string) $validated['website_title']),
            'tagline' => isset($validated['tagline']) && trim((string) $validated['tagline']) !== '' ? trim((string) $validated['tagline']) : null,
            'short_description' => isset($validated['short_description']) && trim((string) $validated['short_description']) !== '' ? trim((string) $validated['short_description']) : null,
            'central_phone' => isset($validated['central_phone']) && trim((string) $validated['central_phone']) !== '' ? trim((string) $validated['central_phone']) : null,
            'central_whatsapp' => PublicSlugHelper::normalizeWhatsapp($validated['central_whatsapp'] ?? null),
            'central_email' => isset($validated['central_email']) && trim((string) $validated['central_email']) !== '' ? trim((string) $validated['central_email']) : null,
            'central_address' => isset($validated['central_address']) && trim((string) $validated['central_address']) !== '' ? trim((string) $validated['central_address']) : null,
            'social_links' => $socialLinks,
            'show_public_price' => (bool) $validated['show_public_price'],
            'show_sparepart_category' => (bool) $validated['show_sparepart_category'],
            'sellable_warehouse_types' => array_values(array_unique($validated['sellable_warehouse_types'])),
            'low_stock_threshold' => (int) $validated['low_stock_threshold'],
        ]);
        $setting->save();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $setting]);
        }

        return redirect()
            ->route('settings.public-website.edit')
            ->with('success', 'Konfigurasi website publik berhasil disimpan.');
    }

    public function updateBranchProfile(Request $request, Branch $branch): RedirectResponse|JsonResponse
    {
        $company = $request->user()?->company;
        abort_if($company === null || (int) $branch->company_id !== (int) $company->id, 403);
        Gate::authorize('update', $company);

        $existingProfile = $branch->publicProfile;

        $normalizedSlug = Str::slug((string) $request->input('slug', PublicSlugHelper::forBranch($branch)));
        $request->merge(['slug' => $normalizedSlug]);

        $validated = $request->validate([
            'slug' => [
                'required',
                'string',
                'max:160',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('branch_public_profiles', 'slug')
                    ->where('company_id', $company->id)
                    ->ignore($existingProfile?->id),
            ],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'public_phone' => ['nullable', 'string', 'max:30'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'google_maps_url' => ['nullable', 'url', 'max:500'],
            'opening_hours' => ['nullable', 'array'],
            'opening_hours.*' => ['nullable', 'string', 'max:50'],
            'is_public' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $hours = [];
        if (isset($validated['opening_hours']) && is_array($validated['opening_hours'])) {
            foreach ($validated['opening_hours'] as $day => $time) {
                $clean = trim((string) ($time ?? ''));
                if ($clean !== '') {
                    $hours[(string) $day] = $clean;
                }
            }
        }

        $googleMapsUrl = isset($validated['google_maps_url']) && trim((string) $validated['google_maps_url']) !== ''
            ? trim((string) $validated['google_maps_url'])
            : null;

        $profile = BranchPublicProfile::query()->updateOrCreate(
            ['branch_id' => $branch->id],
            [
                'company_id' => $company->id,
                'slug' => $validated['slug'],
                'whatsapp' => PublicSlugHelper::normalizeWhatsapp($validated['whatsapp'] ?? null),
                'public_phone' => isset($validated['public_phone']) && trim((string) $validated['public_phone']) !== ''
                    ? trim((string) $validated['public_phone'])
                    : null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'google_maps_url' => $googleMapsUrl,
                'opening_hours' => $hours === [] ? null : $hours,
                'is_public' => (bool) $validated['is_public'],
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
            ]
        );

        $branch->forceFill([
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'google_maps_url' => $googleMapsUrl,
        ])->save();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $profile]);
        }

        return redirect()
            ->route('settings.public-website.edit')
            ->with('success', "Profil publik cabang {$branch->name} berhasil diperbarui.");
    }

    public function updateProductProfile(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        $company = $request->user()?->company;
        abort_if($company === null || (int) $product->company_id !== (int) $company->id, 403);
        Gate::authorize('update', $company);

        $existingProfile = $product->publicProfile;

        $normalizedSlug = Str::slug((string) $request->input('slug', PublicSlugHelper::forProduct($product)));
        $request->merge(['slug' => $normalizedSlug]);

        $validated = $request->validate([
            'slug' => [
                'required',
                'string',
                'max:200',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('product_public_profiles', 'slug')
                    ->where('company_id', $company->id)
                    ->ignore($existingProfile?->id),
            ],
            'public_description' => ['nullable', 'string', 'max:5000'],
            'specifications' => ['nullable', 'array'],
            'is_public' => ['required', 'boolean'],
            'is_featured' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $specs = [];
        if (isset($validated['specifications']) && is_array($validated['specifications'])) {
            foreach ($validated['specifications'] as $k => $v) {
                $key = trim((string) $k);
                $val = trim((string) $v);
                if ($key !== '' && $val !== '') {
                    $specs[$key] = $val;
                }
            }
        }

        $profile = ProductPublicProfile::query()->updateOrCreate(
            ['product_id' => $product->id],
            [
                'company_id' => $company->id,
                'slug' => $validated['slug'],
                'public_description' => isset($validated['public_description']) && trim((string) $validated['public_description']) !== ''
                    ? trim((string) $validated['public_description'])
                    : null,
                'specifications' => $specs === [] ? null : $specs,
                'is_public' => (bool) $validated['is_public'],
                'is_featured' => (bool) $validated['is_featured'],
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
            ]
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $profile]);
        }

        return redirect()
            ->route('settings.public-website.edit')
            ->with('success', "Profil publik produk {$product->name} berhasil diperbarui.");
    }

    public function storeProductImage(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        $company = $request->user()?->company;
        abort_if($company === null || (int) $product->company_id !== (int) $company->id, 403);
        Gate::authorize('update', $company);

        $validated = $request->validate([
            'image' => ['required', 'image', 'max:4096'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        $file = $request->file('image');
        $ext = strtolower($file->guessExtension() ?: 'jpg');
        $path = $file->storeAs(
            "product-images/{$company->id}/{$product->id}",
            Str::uuid()->toString().'.'.$ext,
            'public'
        );

        $isPrimary = (bool) ($validated['is_primary'] ?? ! $product->productImages()->exists());

        $image = DB::transaction(static function () use ($company, $product, $path, $validated, $isPrimary): ProductImage {
            if ($isPrimary) {
                ProductImage::query()->where('product_id', $product->id)->update(['is_primary' => false]);
            }

            return ProductImage::query()->create([
                'company_id' => $company->id,
                'product_id' => $product->id,
                'disk' => 'public',
                'path' => (string) $path,
                'alt_text' => isset($validated['alt_text']) && trim((string) $validated['alt_text']) !== ''
                    ? trim((string) $validated['alt_text'])
                    : $product->name,
                'is_primary' => $isPrimary,
                'sort_order' => (int) ProductImage::query()->where('product_id', $product->id)->count(),
            ]);
        });

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $image], 201);
        }

        return redirect()
            ->route('settings.public-website.edit')
            ->with('success', "Foto produk {$product->name} berhasil diunggah.");
    }

    public function destroyProductImage(Request $request, Product $product, ProductImage $image): RedirectResponse|JsonResponse
    {
        $company = $request->user()?->company;
        abort_if(
            $company === null
                || (int) $product->company_id !== (int) $company->id
                || (int) $image->product_id !== (int) $product->id,
            403
        );
        Gate::authorize('update', $company);

        if (! str_starts_with($image->path, 'http')) {
            Storage::disk($image->disk ?: 'public')->delete($image->path);
        }
        $image->delete();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return redirect()
            ->route('settings.public-website.edit')
            ->with('success', 'Foto produk berhasil dihapus.');
    }
}
