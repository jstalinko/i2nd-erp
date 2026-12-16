<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Governance\AuditLoggerService;
use App\Services\Reports\ConsolidatedReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConsolidatedReportController extends Controller
{
    public function __construct(
        private readonly ConsolidatedReportService $reportService,
        private readonly AuditLoggerService $auditLogger,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        $user = $request->user();
        if (! $user->is_active || $user->company_id === null || ! (
            $user->hasPermission('dashboard.view')
            || $user->hasPermission('sales.view')
            || $user->hasPermission('inventory.view')
            || $user->hasPermission('finance.view')
            || $user->hasPermission('reports.export')
        )) {
            abort(403);
        }

        $today = now('UTC')->toDateString();
        $dateFrom = (string) $request->query('date_from', now('UTC')->startOfMonth()->toDateString());
        $dateTo = (string) $request->query('date_to', $today);
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        if ($branchId !== null && ! $user->hasGlobalBranchAccess() && ! $user->canAccessBranch($branchId)) {
            abort(403, 'Anda tidak memiliki akses laporan ke cabang tersebut.');
        }

        $reports = $this->reportService->operationalReports($user, $dateFrom, $dateTo, $branchId);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'filters' => ['date_from' => $dateFrom, 'date_to' => $dateTo, 'branch_id' => $branchId],
                'reports' => $reports,
            ]);
        }

        $branches = Branch::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Reports/Index', [
            'reports' => $reports,
            'branches' => $branches,
            'filters' => ['date_from' => $dateFrom, 'date_to' => $dateTo, 'branch_id' => $branchId],
            'canExport' => $user->hasPermission('reports.export', $branchId),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        if (! $user->is_active || $user->company_id === null || ! $user->hasPermission('reports.export', $branchId)) {
            abort(403, 'Anda tidak memiliki izin mengekspor laporan.');
        }

        if ($branchId !== null && ! $user->hasGlobalBranchAccess() && ! $user->canAccessBranch($branchId)) {
            abort(403, 'Anda tidak memiliki akses ekspor ke cabang tersebut.');
        }

        $dataset = (string) $request->query('dataset', 'sales_by_imei');
        $today = now('UTC')->toDateString();
        $dateFrom = (string) $request->query('date_from', now('UTC')->startOfMonth()->toDateString());
        $dateTo = (string) $request->query('date_to', $today);

        $reports = $this->reportService->operationalReports($user, $dateFrom, $dateTo, $branchId);

        [$headers, $rows] = match ($dataset) {
            'inventory_valuation' => [
                ['Branch', 'Warehouse', 'SKU', 'Product', 'Quantity', 'Avg Unit Cost', 'Valuation'],
                array_map(static fn ($r): array => [
                    $r['branch_code'], $r['warehouse_code'], $r['sku'], $r['product_name'], $r['quantity'], $r['avg_unit_cost'], $r['valuation'],
                ], $reports['inventory']['valuation']),
            ],
            'service_by_technician' => [
                ['Technician', 'Total Tickets', 'Delivered', 'Total Revenue'],
                array_map(static fn ($r): array => [
                    $r['technician'], $r['tickets'], $r['delivered'], $r['revenue'],
                ], $reports['service']['by_technician']),
            ],
            default => [
                ['Invoice', 'Date', 'Branch', 'IMEI1', 'Product', 'Unit Price', 'Unit Cost'],
                array_map(static fn ($r): array => [
                    $r['invoice_number'], $r['sale_date'], $r['branch_code'], $r['imei1'], $r['product_name'], $r['unit_price'], $r['unit_cost'],
                ], $reports['sales']['by_imei']),
            ],
        };

        // Audit every sensitive report export!
        $this->auditLogger->log(
            companyId: (int) $user->company_id,
            module: 'reports',
            action: 'report.exported',
            subjectType: 'ConsolidatedReport',
            subjectId: null,
            actor: $user,
            branchId: $branchId,
            newValues: [
                'dataset' => $dataset,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'rows_count' => count($rows),
            ],
            request: $request,
        );

        $filename = "report-{$dataset}-{$dateFrom}-to-{$dateTo}.csv";

        return response()->streamDownload(static function () use ($headers, $rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
