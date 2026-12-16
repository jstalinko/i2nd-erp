<?php

namespace App\Services\Reports;

use App\Enums\PurchaseOrderStatus;
use App\Enums\SerialStatus;
use App\Enums\StockTransferStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\ProductSerial;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\ServicePart;
use App\Models\ServiceTicket;
use App\Models\StockBalance;
use App\Models\StockOpname;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\Finance\FinancialReportService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class ConsolidatedReportService
{
    public function __construct(
        private readonly FinancialReportService $financeReports,
    ) {}

    /**
     * Owner & Operational Dashboard metrics reconciled strictly to source documents,
     * clearly separating posted/final figures vs unposted/pending items.
     *
     * @return array<string, mixed>
     */
    public function ownerDashboard(User $user, string $dateFrom, string $dateTo, ?int $branchId = null): array
    {
        $branchIds = $this->financeReports->resolveScopedBranchIds($user, $branchId);
        $today = now('UTC')->toDateString();

        // 1. Sales Today & Period (POSTED only)
        $salesPeriod = Sale::query()
            ->where('company_id', $user->company_id)
            ->where('status', Sale::STATUS_POSTED)
            ->whereDate('sale_date', '>=', $dateFrom)
            ->whereDate('sale_date', '<=', $dateTo)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->get(['id', 'branch_id', 'sale_date', 'grand_total', 'discount_total']);

        $salesTodayTotal = BigDecimal::zero()->toScale(2);
        $salesPeriodTotal = BigDecimal::zero()->toScale(2);
        foreach ($salesPeriod as $s) {
            $amt = BigDecimal::of((string) $s->grand_total)->toScale(2);
            $salesPeriodTotal = $salesPeriodTotal->plus($amt)->toScale(2);
            if ($s->sale_date?->toDateString() === $today) {
                $salesTodayTotal = $salesTodayTotal->plus($amt)->toScale(2);
            }
        }

        // 2. Gross Profit (from posted sales items)
        $grossProfitData = $this->financeReports->grossProfitByBranchAndProduct($user, $dateFrom, $dateTo, $branchId);
        $grossProfitTotal = BigDecimal::zero()->toScale(2);
        foreach ($grossProfitData['by_branch'] as $b) {
            $grossProfitTotal = $grossProfitTotal->plus(BigDecimal::of($b['gross_profit']))->toScale(2);
        }

        // 3. Purchase Value (posted GoodsReceipts in period) + Pending Draft/Submitted POs (unposted indicator)
        $purchaseReceipts = GoodsReceipt::query()
            ->where('company_id', $user->company_id)
            ->whereDate('received_at', '>=', $dateFrom)
            ->whereDate('received_at', '<=', $dateTo)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->pluck('total_cost');

        $purchaseValue = $purchaseReceipts->reduce(
            static fn (BigDecimal $c, $v): BigDecimal => $c->plus(BigDecimal::of((string) $v)),
            BigDecimal::zero()
        )->toScale(2);

        $unpostedPoCount = PurchaseOrder::query()
            ->where('company_id', $user->company_id)
            ->whereIn('status', [PurchaseOrderStatus::DRAFT->value, PurchaseOrderStatus::PENDING_APPROVAL->value, PurchaseOrderStatus::APPROVED->value])
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->count();

        // 4. Inventory Valuation & Low Stock & Stock in Transit
        $balances = StockBalance::query()
            ->whereHas('warehouse.branch', function ($q) use ($user, $branchIds): void {
                $q->where('company_id', $user->company_id)
                    ->when($branchIds !== null, static fn ($bq) => $bq->whereIn('id', $branchIds));
            })
            ->with('warehouse:id,branch_id,type')
            ->get();

        $inventoryValue = BigDecimal::zero()->toScale(2);
        $lowStockCount = 0;
        $transitQty = BigDecimal::zero()->toScale(4);

        foreach ($balances as $bal) {
            $qty = BigDecimal::of((string) $bal->quantity)->toScale(4);
            $cost = BigDecimal::of((string) $bal->avg_unit_cost)->toScale(2);
            $inventoryValue = $inventoryValue->plus($qty->multipliedBy($cost)->toScale(2, RoundingMode::HALF_UP))->toScale(2);

            if ($bal->warehouse?->type === WarehouseType::TRANSIT) {
                $transitQty = $transitQty->plus($qty)->toScale(4);
            } elseif ($bal->low_stock_threshold !== null && $qty->isLessThanOrEqualTo(BigDecimal::of((string) $bal->low_stock_threshold))) {
                $lowStockCount++;
            }
        }

        $inTransitTransfersCount = StockTransfer::query()
            ->where('company_id', $user->company_id)
            ->whereIn('status', [StockTransferStatus::IN_TRANSIT->value, StockTransferStatus::PARTIALLY_RECEIVED->value])
            ->when($branchIds !== null, static fn ($q) => $q->whereHas('sourceWarehouse', static fn ($wq) => $wq->whereIn('branch_id', $branchIds)))
            ->count();

        // 5. Service Ticket Status Summary
        $serviceByStatus = ServiceTicket::query()
            ->where('company_id', $user->company_id)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        // 6. AP / AR Due Summary
        $apAging = $this->financeReports->apAging($user, $dateTo, $branchId);
        $arAging = $this->financeReports->arAging($user, $dateTo, $branchId);

        // 7. Cash / Bank Summary
        $cashFlow = $this->financeReports->cashFlow($user, $dateFrom, $dateTo, $branchId);

        // 8. Branch Comparison
        $branches = Branch::query()
            ->accessibleBy($user)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('id', $branchIds))
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $gpByBranchCode = collect($grossProfitData['by_branch'])->keyBy('branch_code');
        $branchComparison = $branches->map(static function (Branch $b) use ($salesPeriod, $gpByBranchCode): array {
            $bSales = $salesPeriod->where('branch_id', $b->id);
            $rev = $bSales->reduce(
                static fn (BigDecimal $c, $s): BigDecimal => $c->plus(BigDecimal::of((string) $s->grand_total)),
                BigDecimal::zero()
            )->toScale(2);
            $gp = $gpByBranchCode->get($b->code)['gross_profit'] ?? '0.00';

            return [
                'branch_id' => $b->id,
                'branch_code' => $b->code,
                'branch_name' => $b->name,
                'invoices_count' => $bSales->count(),
                'sales_total' => (string) $rev,
                'gross_profit' => (string) $gp,
            ];
        })->all();

        // Unposted / pending indicators
        $pendingReturnsCount = SaleReturn::query()
            ->where('company_id', $user->company_id)
            ->whereIn('status', [SaleReturn::STATUS_PENDING_APPROVAL, SaleReturn::STATUS_APPROVED])
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->count();

        return [
            'sales_today' => (string) $salesTodayTotal,
            'sales_period' => (string) $salesPeriodTotal,
            'invoices_period_count' => $salesPeriod->count(),
            'gross_profit' => (string) $grossProfitTotal,
            'purchase_value' => (string) $purchaseValue,
            'inventory_value' => (string) $inventoryValue,
            'low_stock_count' => $lowStockCount,
            'stock_in_transit_qty' => (string) $transitQty,
            'in_transit_transfers_count' => $inTransitTransfersCount,
            'service_status_summary' => $serviceByStatus,
            'ap_outstanding' => $apAging['summary']['total_outstanding'],
            'ar_outstanding' => $arAging['summary']['total_outstanding'],
            'cash_net_flow' => $cashFlow['net_cash_flow'],
            'cash_inflow' => $cashFlow['total_inflow'],
            'cash_outflow' => $cashFlow['total_outflow'],
            'branch_comparison' => $branchComparison,
            'unposted_indicators' => [
                'open_purchase_orders' => $unpostedPoCount,
                'pending_sale_returns' => $pendingReturnsCount,
                'in_transit_transfers' => $inTransitTransfersCount,
            ],
        ];
    }

    /**
     * Consolidated Operational Reports across Sales, Inventory, Purchasing, and Service.
     *
     * @return array<string, mixed>
     */
    public function operationalReports(User $user, string $dateFrom, string $dateTo, ?int $branchId = null): array
    {
        $branchIds = $this->financeReports->resolveScopedBranchIds($user, $branchId);

        // SALES REPORTS
        $sales = Sale::query()
            ->where('company_id', $user->company_id)
            ->where('status', Sale::STATUS_POSTED)
            ->whereDate('sale_date', '>=', $dateFrom)
            ->whereDate('sale_date', '<=', $dateTo)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->with(['branch:id,code,name', 'cashier:id,name', 'items.variant.product.brand:id,name', 'items.serials:id,imei1', 'paymentAllocations.payment.paymentMethod:id,name'])
            ->get();

        $salesByCashier = [];
        $salesByBrand = [];
        $salesByImei = [];
        $paymentMix = [];
        $totalDiscount = BigDecimal::zero()->toScale(2);

        foreach ($sales as $sale) {
            $totalDiscount = $totalDiscount->plus(BigDecimal::of((string) $sale->discount_total))->toScale(2);
            $cKey = (string) ($sale->cashier_id ?? 0);
            if (! isset($salesByCashier[$cKey])) {
                $salesByCashier[$cKey] = ['cashier' => $sale->cashier?->name ?? '-', 'count' => 0, 'total' => BigDecimal::zero()->toScale(2)];
            }
            $salesByCashier[$cKey]['count']++;
            $salesByCashier[$cKey]['total'] = $salesByCashier[$cKey]['total']->plus(BigDecimal::of((string) $sale->grand_total))->toScale(2);

            foreach ($sale->paymentAllocations as $alloc) {
                $mName = $alloc->payment?->paymentMethod?->name ?? 'Unknown';
                if (! isset($paymentMix[$mName])) {
                    $paymentMix[$mName] = BigDecimal::zero()->toScale(2);
                }
                $paymentMix[$mName] = $paymentMix[$mName]->plus(BigDecimal::of((string) $alloc->amount))->toScale(2);
            }

            foreach ($sale->items as $item) {
                $bName = $item->variant?->product?->brand?->name ?? 'Tanpa Brand';
                if (! isset($salesByBrand[$bName])) {
                    $salesByBrand[$bName] = ['brand' => $bName, 'qty' => BigDecimal::zero()->toScale(4), 'revenue' => BigDecimal::zero()->toScale(2)];
                }
                $salesByBrand[$bName]['qty'] = $salesByBrand[$bName]['qty']->plus(BigDecimal::of((string) $item->quantity))->toScale(4);
                $salesByBrand[$bName]['revenue'] = $salesByBrand[$bName]['revenue']->plus(BigDecimal::of((string) $item->line_total))->toScale(2);

                foreach ($item->serials as $s) {
                    $salesByImei[] = [
                        'invoice_number' => $sale->invoice_number,
                        'sale_date' => $sale->sale_date?->toDateString(),
                        'branch_code' => $sale->branch?->code,
                        'imei1' => $s->imei1,
                        'product_name' => $item->variant?->product?->name,
                        'unit_price' => (string) $item->unit_price,
                        'unit_cost' => (string) $item->unit_cost,
                    ];
                }
            }
        }

        $returnsTotal = SaleReturn::query()
            ->where('company_id', $user->company_id)
            ->where('status', SaleReturn::STATUS_POSTED)
            ->whereDate('posted_at', '>=', $dateFrom)
            ->whereDate('posted_at', '<=', $dateTo)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->pluck('refund_total')
            ->reduce(static fn (BigDecimal $c, $v): BigDecimal => $c->plus(BigDecimal::of((string) $v)), BigDecimal::zero())
            ->toScale(2);

        // INVENTORY REPORTS
        $stockBalances = StockBalance::query()
            ->whereHas('warehouse.branch', function ($q) use ($user, $branchIds): void {
                $q->where('company_id', $user->company_id)
                    ->when($branchIds !== null, static fn ($bq) => $bq->whereIn('id', $branchIds));
            })
            ->with(['warehouse.branch:id,code', 'variant.product:id,name'])
            ->get();

        $lowStockItems = [];
        $inventoryValuation = [];
        foreach ($stockBalances as $bal) {
            $qty = BigDecimal::of((string) $bal->quantity)->toScale(4);
            $val = $qty->multipliedBy(BigDecimal::of((string) $bal->avg_unit_cost))->toScale(2, RoundingMode::HALF_UP);
            $row = [
                'branch_code' => $bal->warehouse?->branch?->code,
                'warehouse_code' => $bal->warehouse?->code,
                'warehouse_type' => $bal->warehouse?->type?->value,
                'sku' => $bal->variant?->sku,
                'product_name' => $bal->variant?->product?->name,
                'quantity' => (string) $qty,
                'avg_unit_cost' => (string) $bal->avg_unit_cost,
                'valuation' => (string) $val,
                'low_stock_threshold' => $bal->low_stock_threshold !== null ? (string) $bal->low_stock_threshold : null,
            ];
            $inventoryValuation[] = $row;
            if ($bal->low_stock_threshold !== null && $qty->isLessThanOrEqualTo(BigDecimal::of((string) $bal->low_stock_threshold))) {
                $lowStockItems[] = $row;
            }
        }

        // Stock Aging for AVAILABLE serials
        $serialAging = ProductSerial::query()
            ->where('company_id', $user->company_id)
            ->where('status', SerialStatus::AVAILABLE->value)
            ->whereHas('warehouse', static fn ($q) => $q->when($branchIds !== null, static fn ($bq) => $bq->whereIn('branch_id', $branchIds)))
            ->with(['variant.product:id,name', 'warehouse:id,code'])
            ->limit(100)
            ->get()
            ->map(static fn (ProductSerial $s): array => [
                'imei1' => $s->imei1,
                'product_name' => $s->variant?->product?->name,
                'warehouse_code' => $s->warehouse?->code,
                'condition' => $s->condition->value,
                'received_at' => $s->received_at?->toDateString(),
                'age_days' => $s->received_at ? (int) $s->received_at->diffInDays(now('UTC')) : 0,
                'unit_cost' => (string) $s->unit_cost,
            ])->all();

        $opnameVariances = StockOpname::query()
            ->where('company_id', $user->company_id)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->withCount('items')
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'opname_number', 'status', 'created_at'])
            ->map(static fn ($o): array => [
                'opname_number' => $o->opname_number,
                'status' => $o->status->value,
                'items_count' => $o->items_count,
                'created_at' => $o->created_at?->toDateString(),
            ])->all();

        // PURCHASING REPORTS
        $outstandingPos = PurchaseOrder::query()
            ->where('company_id', $user->company_id)
            ->whereIn('status', [PurchaseOrderStatus::APPROVED->value, PurchaseOrderStatus::PARTIALLY_RECEIVED->value])
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->with(['branch:id,code', 'supplier:id,name'])
            ->get()
            ->map(static fn (PurchaseOrder $po): array => [
                'po_number' => $po->po_number,
                'branch_code' => $po->branch?->code,
                'supplier_name' => $po->supplier?->name,
                'status' => $po->status->value,
                'grand_total' => (string) $po->grand_total,
            ])->all();

        // SERVICE REPORTS
        $tickets = ServiceTicket::query()
            ->where('company_id', $user->company_id)
            ->whereDate('received_at', '>=', $dateFrom)
            ->whereDate('received_at', '<=', $dateTo)
            ->when($branchIds !== null, static fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->with(['branch:id,code', 'technician:id,name', 'parts'])
            ->get();

        $serviceByTech = [];
        $serviceLaborRev = BigDecimal::zero()->toScale(2);
        $servicePartsRev = BigDecimal::zero()->toScale(2);
        $servicePartsCost = BigDecimal::zero()->toScale(2);
        $turnaroundHours = [];

        foreach ($tickets as $t) {
            $tName = $t->technician?->name ?? 'Unassigned';
            if (! isset($serviceByTech[$tName])) {
                $serviceByTech[$tName] = ['technician' => $tName, 'tickets' => 0, 'delivered' => 0, 'revenue' => BigDecimal::zero()->toScale(2)];
            }
            $serviceByTech[$tName]['tickets']++;
            if ($t->delivered_at !== null) {
                $serviceByTech[$tName]['delivered']++;
                $turnaroundHours[] = round($t->received_at->diffInMinutes($t->delivered_at) / 60, 1);
            }
            $serviceByTech[$tName]['revenue'] = $serviceByTech[$tName]['revenue']->plus(BigDecimal::of((string) $t->total_fee))->toScale(2);
            $serviceLaborRev = $serviceLaborRev->plus(BigDecimal::of((string) $t->labor_fee))->toScale(2);
            $servicePartsRev = $servicePartsRev->plus(BigDecimal::of((string) $t->parts_fee))->toScale(2);

            foreach ($t->parts as $p) {
                if ($p->issue_status === ServicePart::STATUS_ISSUED) {
                    $servicePartsCost = $servicePartsCost->plus(
                        BigDecimal::of((string) $p->quantity)->multipliedBy(BigDecimal::of((string) $p->unit_cost))->toScale(2, RoundingMode::HALF_UP)
                    )->toScale(2);
                }
            }
        }

        $avgTurnaroundHours = $turnaroundHours !== [] ? round(array_sum($turnaroundHours) / count($turnaroundHours), 1) : 0.0;
        $serviceMargin = $serviceLaborRev->plus($servicePartsRev)->minus($servicePartsCost)->toScale(2);

        return [
            'sales' => [
                'by_cashier' => array_values(array_map(static fn ($r): array => [...$r, 'total' => (string) $r['total']], $salesByCashier)),
                'by_brand' => array_values(array_map(static fn ($r): array => [...$r, 'qty' => (string) $r['qty'], 'revenue' => (string) $r['revenue']], $salesByBrand)),
                'by_imei' => $salesByImei,
                'payment_mix' => array_map(static fn (BigDecimal $v): string => (string) $v, $paymentMix),
                'total_discount' => (string) $totalDiscount,
                'total_returns' => (string) $returnsTotal,
            ],
            'inventory' => [
                'valuation' => $inventoryValuation,
                'low_stock' => $lowStockItems,
                'serial_aging' => $serialAging,
                'opname_variances' => $opnameVariances,
            ],
            'purchasing' => [
                'outstanding_pos' => $outstandingPos,
                'ap_aging' => $this->financeReports->apAging($user, $dateTo, $branchId),
            ],
            'service' => [
                'by_technician' => array_values(array_map(static fn ($r): array => [...$r, 'revenue' => (string) $r['revenue']], $serviceByTech)),
                'avg_turnaround_hours' => $avgTurnaroundHours,
                'labor_revenue' => (string) $serviceLaborRev,
                'parts_revenue' => (string) $servicePartsRev,
                'parts_cost' => (string) $servicePartsCost,
                'service_margin' => (string) $serviceMargin,
            ],
        ];
    }
}
