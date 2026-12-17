<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PublicApi\PublicCompanyResolver;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class PublicConfigController extends Controller
{
    public function __construct(
        private readonly PublicCompanyResolver $companyResolver,
    ) {}

    public function __invoke(): JsonResponse
    {
        $company = $this->companyResolver->resolve();
        if ($company === null) {
            return ApiResponse::error('Store configuration not found', 404);
        }

        $settings = $this->companyResolver->resolvedSettings($company);

        return ApiResponse::success([
            'company_name' => $company->name,
            'website_title' => $settings['website_title'],
            'tagline' => $settings['tagline'],
            'short_description' => $settings['short_description'],
            'logo_url' => $settings['logo_url'],
            'currency' => $settings['currency'],
            'timezone' => $settings['timezone'],
            'contact' => [
                'phone' => $settings['central_phone'],
                'whatsapp' => $settings['central_whatsapp'],
                'email' => $settings['central_email'],
                'address' => $settings['central_address'],
            ],
            'social_links' => $settings['social_links'] === [] ? (object) [] : $settings['social_links'],
            'display' => [
                'show_price' => $settings['show_public_price'],
                'show_exact_stock' => false,
            ],
        ]);
    }
}
