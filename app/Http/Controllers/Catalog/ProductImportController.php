<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CommitProductImportRequest;
use App\Http\Requests\Catalog\PreviewProductImportRequest;
use App\Models\Product;
use App\Services\Catalog\ProductImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    public function __construct(
        private readonly ProductImportService $importService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('create', Product::class);

        return Inertia::render('Catalog/Products/Import', [
            'preview' => $request->session()->get('catalog_import_preview'),
            'requiredHeaders' => ProductImportService::ALL_HEADERS,
        ]);
    }

    public function template(): StreamedResponse
    {
        Gate::authorize('create', Product::class);

        $csv = $this->importService->templateCsv();

        return response()->streamDownload(static function () use ($csv): void {
            echo $csv;
        }, 'product-import-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function preview(PreviewProductImportRequest $request): RedirectResponse|JsonResponse
    {
        $content = (string) file_get_contents($request->file('file')->getRealPath());
        $preview = $this->importService->preview($request->user()->company, $request->user(), $content);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $preview]);
        }

        return redirect()
            ->route('catalog.products.import.index')
            ->with('catalog_import_preview', $preview);
    }

    public function commit(CommitProductImportRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        $result = $this->importService->commit(
            $request->user()->company,
            $request->user(),
            (string) $validated['preview_token'],
            (bool) $validated['confirmed']
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $result], 201);
        }

        return redirect()
            ->route('catalog.products.index')
            ->with(
                'success',
                "Import berhasil: {$result['products_created']} produk, {$result['variants_created']} varian, dan {$result['barcodes_created']} barcode ditambahkan."
            );
    }
}
