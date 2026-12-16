<?php

namespace App\Http\Controllers\Foundation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Foundation\UpdateCompanyRequest;
use App\Services\Foundation\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CompanySettingsController extends Controller
{
    public function __construct(
        private readonly CompanyService $companyService,
    ) {}

    public function edit(Request $request): Response|JsonResponse
    {
        $company = $request->user()?->company;

        abort_if($company === null, 403, 'Pengguna belum terhubung ke perusahaan.');

        Gate::authorize('view', $company);

        $payload = [
            'id' => $company->id,
            'code' => $company->code,
            'name' => $company->name,
            'legal_name' => $company->legal_name,
            'tax_number' => $company->tax_number,
            'currency_code' => $company->currency_code,
            'timezone' => $company->timezone,
            'locale' => $company->locale,
            'is_active' => $company->is_active,
            'updated_at' => $company->updated_at?->toIso8601String(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Foundation/Company/Settings', [
            'company' => $payload,
            'canEdit' => $request->user()->can('update', $company),
            'commonTimezones' => [
                'Asia/Jakarta',
                'Asia/Makassar',
                'Asia/Jayapura',
                'UTC',
            ],
            'commonLocales' => [
                ['value' => 'id_ID', 'label' => 'Indonesia (id_ID)'],
                ['value' => 'en_US', 'label' => 'English US (en_US)'],
            ],
            'commonCurrencies' => [
                ['value' => 'IDR', 'label' => 'IDR - Rupiah Indonesia'],
                ['value' => 'USD', 'label' => 'USD - US Dollar'],
            ],
        ]);
    }

    public function update(UpdateCompanyRequest $request): RedirectResponse|JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $updated = $this->companyService->update($company, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return redirect()
            ->route('settings.company.edit')
            ->with('success', 'Pengaturan perusahaan berhasil diperbarui.');
    }
}
