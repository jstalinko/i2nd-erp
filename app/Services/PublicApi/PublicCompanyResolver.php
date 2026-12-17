<?php

namespace App\Services\PublicApi;

use App\Enums\WarehouseType;
use App\Models\Company;
use App\Models\CompanyPublicSetting;

class PublicCompanyResolver
{
    public function resolve(): ?Company
    {
        $configuredCode = config('public_api.company_code');

        $query = Company::query()
            ->active()
            ->with('publicSetting');

        if (is_string($configuredCode) && trim($configuredCode) !== '') {
            $company = (clone $query)->where('code', trim($configuredCode))->first();
            if ($company !== null) {
                return $company;
            }
        }

        return $query->orderBy('id')->first();
    }

    /**
     * @return array{
     *     website_title: string,
     *     tagline: ?string,
     *     short_description: ?string,
     *     logo_url: ?string,
     *     currency: string,
     *     timezone: string,
     *     central_phone: ?string,
     *     central_whatsapp: ?string,
     *     central_email: ?string,
     *     central_address: ?string,
     *     social_links: array<string, string>,
     *     show_public_price: bool,
     *     show_sparepart_category: bool,
     *     sellable_warehouse_types: list<string>,
     *     low_stock_threshold: int
     * }
     */
    public function resolvedSettings(Company $company): array
    {
        /** @var CompanyPublicSetting|null $setting */
        $setting = $company->relationLoaded('publicSetting')
            ? $company->publicSetting
            : $company->publicSetting()->first();

        $configuredTypes = $setting?->sellable_warehouse_types;
        if (! is_array($configuredTypes) || $configuredTypes === []) {
            $configuredTypes = config('public_api.inventory.sellable_warehouse_types', [
                WarehouseType::STORE->value,
                WarehouseType::MAIN->value,
            ]);
        }

        // Never allow TRANSIT or RETURN warehouses to be treated as publicly sellable stock
        $sellableTypes = array_values(array_filter(
            array_map(static fn (mixed $v): string => strtoupper(trim((string) $v)), $configuredTypes),
            static fn (string $type): bool => in_array($type, [
                WarehouseType::STORE->value,
                WarehouseType::MAIN->value,
                WarehouseType::SERVICE->value,
            ], true)
        ));

        if ($sellableTypes === []) {
            $sellableTypes = [WarehouseType::STORE->value, WarehouseType::MAIN->value];
        }

        $rawSocial = is_array($setting?->social_links) ? $setting->social_links : [];
        $socialLinks = [];
        foreach ($rawSocial as $key => $val) {
            if (is_string($key) && is_string($val) && trim($val) !== '') {
                $socialLinks[trim($key)] = trim($val);
            }
        }

        return [
            'website_title' => ($setting?->website_title !== null && trim($setting->website_title) !== '')
                ? trim($setting->website_title)
                : $company->name,
            'tagline' => $setting?->tagline,
            'short_description' => $setting?->short_description,
            'logo_url' => $setting?->logoUrl(),
            'currency' => $company->currency_code ?: 'IDR',
            'timezone' => $company->timezone ?: 'Asia/Jakarta',
            'central_phone' => $setting?->central_phone,
            'central_whatsapp' => PublicSlugHelper::normalizeWhatsapp($setting?->central_whatsapp),
            'central_email' => $setting?->central_email,
            'central_address' => $setting?->central_address,
            'social_links' => $socialLinks,
            'show_public_price' => $setting !== null
                ? (bool) $setting->show_public_price
                : (bool) config('public_api.pricing.show_public_price', true),
            'show_sparepart_category' => $setting !== null ? (bool) $setting->show_sparepart_category : false,
            'sellable_warehouse_types' => $sellableTypes,
            'low_stock_threshold' => max(1, (int) ($setting?->low_stock_threshold ?? config('public_api.inventory.default_low_stock_threshold', 3))),
        ];
    }
}
