<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\SupplierInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SupplierInvoiceController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('permission', 'purchases.view');

        $invoices = SupplierInvoice::query()
            ->accessibleBy($request->user())
            ->with(['branch:id,code', 'supplier:id,code,name', 'purchaseOrder:id,po_number', 'goodsReceipt:id,receipt_number'])
            ->orderByDesc('id')
            ->paginate(20);

        $transformed = $invoices->through(static fn (SupplierInvoice $inv): array => [
            'id' => $inv->id,
            'invoice_number' => $inv->invoice_number,
            'invoice_date' => $inv->invoice_date?->toDateString(),
            'due_date' => $inv->due_date?->toDateString(),
            'branch_code' => $inv->branch?->code,
            'supplier_name' => $inv->supplier?->name,
            'po_number' => $inv->purchaseOrder?->po_number,
            'receipt_number' => $inv->goodsReceipt?->receipt_number,
            'total' => (string) $inv->total,
            'credit_note_total' => (string) $inv->credit_note_total,
            'paid_total' => (string) $inv->paid_total,
            'outstanding' => $inv->outstandingBalance(),
            'status' => $inv->status->value,
            'status_label' => $inv->status->label(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Purchasing/Payables/Index', [
            'invoices' => $transformed,
        ]);
    }
}
