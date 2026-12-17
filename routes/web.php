<?php

use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Catalog\BrandController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductBarcodeController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\ProductImportController;
use App\Http\Controllers\Catalog\ProductVariantController;
use App\Http\Controllers\Catalog\UnitController;
use App\Http\Controllers\Finance\AccountController;
use App\Http\Controllers\Finance\ExpenseController;
use App\Http\Controllers\Finance\FinancialReportController;
use App\Http\Controllers\Finance\JournalController;
use App\Http\Controllers\Finance\PaymentSettlementController;
use App\Http\Controllers\Foundation\ActiveContextController;
use App\Http\Controllers\Foundation\AuthSessionController;
use App\Http\Controllers\Foundation\BranchController;
use App\Http\Controllers\Foundation\CompanySettingsController;
use App\Http\Controllers\Foundation\DashboardController;
use App\Http\Controllers\Foundation\PublicWebsiteSettingsController;
use App\Http\Controllers\Foundation\WarehouseController;
use App\Http\Controllers\Governance\ApprovalController;
use App\Http\Controllers\Governance\AuditLogController;
use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\Identity\AccountSettingsController;
use App\Http\Controllers\Identity\PasswordResetController;
use App\Http\Controllers\Identity\RoleController;
use App\Http\Controllers\Identity\SessionController;
use App\Http\Controllers\Identity\UserController;
use App\Http\Controllers\Inventory\ProductSerialController;
use App\Http\Controllers\Inventory\StockAdjustmentController;
use App\Http\Controllers\Inventory\StockBalanceController;
use App\Http\Controllers\Inventory\StockMovementController;
use App\Http\Controllers\Inventory\StockOpnameController;
use App\Http\Controllers\Inventory\StockReservationController;
use App\Http\Controllers\Inventory\StockTransferController;
use App\Http\Controllers\Purchasing\GoodsReceiptController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\PurchaseReturnController;
use App\Http\Controllers\Purchasing\SupplierController;
use App\Http\Controllers\Purchasing\SupplierInvoiceController;
use App\Http\Controllers\Reports\ConsolidatedReportController;
use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\PosController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Sales\SaleReturnController;
use App\Http\Controllers\Service\ServiceTicketController;
use App\Http\Controllers\UsedPhone\UsedPhonePurchaseController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthCheckController::class)->name('health');

Route::get('/', [DashboardController::class, 'home'])->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthSessionController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [AuthSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');
    Route::post('/context/switch', [ActiveContextController::class, 'update'])->name('context.switch');

    Route::get('/attendances', [AttendanceController::class, 'index'])->name('attendances.index');
    Route::get('/attendances/export', [AttendanceController::class, 'export'])->name('attendances.export');
    Route::post('/attendances/clock-in', [AttendanceController::class, 'clockIn'])->name('attendances.clock-in');
    Route::post('/attendances/clock-out', [AttendanceController::class, 'clockOut'])->name('attendances.clock-out');
    Route::get('/attendances/{attendance}/photo/{type}', [AttendanceController::class, 'photo'])
        ->whereIn('type', ['clock-in', 'clock-out'])
        ->name('attendances.photo');

    Route::get('/account/sessions', [SessionController::class, 'index'])->name('account.sessions.index');
    Route::put('/account/profile', [AccountSettingsController::class, 'updateProfile'])->name('account.profile.update');
    Route::put('/account/password', [AccountSettingsController::class, 'updatePassword'])->name('account.password.update');
    Route::post('/account/sessions/logout-others', [SessionController::class, 'destroyOthers'])->name('account.sessions.logout-others');

    Route::get('/settings/company', [CompanySettingsController::class, 'edit'])->name('settings.company.edit');
    Route::put('/settings/company', [CompanySettingsController::class, 'update'])->name('settings.company.update');

    Route::get('/settings/public-website', [PublicWebsiteSettingsController::class, 'edit'])->name('settings.public-website.edit');
    Route::post('/settings/public-website/company', [PublicWebsiteSettingsController::class, 'updateCompany'])->name('settings.public-website.company.update');
    Route::put('/settings/public-website/branches/{branch}', [PublicWebsiteSettingsController::class, 'updateBranchProfile'])->name('settings.public-website.branches.update');
    Route::put('/settings/public-website/products/{product}', [PublicWebsiteSettingsController::class, 'updateProductProfile'])->name('settings.public-website.products.update');
    Route::post('/settings/public-website/products/{product}/images', [PublicWebsiteSettingsController::class, 'storeProductImage'])->name('settings.public-website.products.images.store');
    Route::delete('/settings/public-website/products/{product}/images/{image}', [PublicWebsiteSettingsController::class, 'destroyProductImage'])->name('settings.public-website.products.images.destroy');

    Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
    Route::get('/branches/export', [BranchController::class, 'export'])->name('branches.export');
    Route::get('/branches/create', [BranchController::class, 'create'])->name('branches.create');
    Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
    Route::get('/branches/{branch}', [BranchController::class, 'show'])->name('branches.show');
    Route::get('/branches/{branch}/edit', [BranchController::class, 'edit'])->name('branches.edit');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
    Route::patch('/branches/{branch}/status', [BranchController::class, 'toggleStatus'])->name('branches.status');

    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::get('/warehouses/export', [WarehouseController::class, 'export'])->name('warehouses.export');
    Route::get('/warehouses/create', [WarehouseController::class, 'create'])->name('warehouses.create');
    Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show'])->name('warehouses.show');
    Route::get('/warehouses/{warehouse}/edit', [WarehouseController::class, 'edit'])->name('warehouses.edit');
    Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
    Route::patch('/warehouses/{warehouse}/status', [WarehouseController::class, 'toggleStatus'])->name('warehouses.status');

    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');

    Route::prefix('/catalog')->name('catalog.')->group(function (): void {
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
        Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
        Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
        Route::delete('/brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');

        Route::get('/units', [UnitController::class, 'index'])->name('units.index');
        Route::post('/units', [UnitController::class, 'store'])->name('units.store');
        Route::put('/units/{unit}', [UnitController::class, 'update'])->name('units.update');
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');

        Route::get('/products/import', [ProductImportController::class, 'index'])->name('products.import.index');
        Route::get('/products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
        Route::post('/products/import/preview', [ProductImportController::class, 'preview'])->name('products.import.preview');
        Route::post('/products/import/commit', [ProductImportController::class, 'commit'])->name('products.import.commit');

        Route::get('/barcodes/lookup', [ProductController::class, 'lookupBarcode'])->name('barcodes.lookup');

        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::patch('/products/{product}/status', [ProductController::class, 'toggleStatus'])->name('products.status');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

        Route::post('/products/{product}/variants', [ProductVariantController::class, 'store'])->name('products.variants.store');
        Route::put('/products/{product}/variants/{variant}', [ProductVariantController::class, 'update'])->name('products.variants.update');
        Route::delete('/products/{product}/variants/{variant}', [ProductVariantController::class, 'destroy'])->name('products.variants.destroy');

        Route::post('/products/{product}/variants/{variant}/barcodes', [ProductBarcodeController::class, 'store'])->name('products.variants.barcodes.store');
        Route::patch('/products/{product}/variants/{variant}/barcodes/{barcode}/primary', [ProductBarcodeController::class, 'setPrimary'])->name('products.variants.barcodes.primary');
        Route::delete('/products/{product}/variants/{variant}/barcodes/{barcode}', [ProductBarcodeController::class, 'destroy'])->name('products.variants.barcodes.destroy');
    });

    Route::prefix('/inventory')->name('inventory.')->group(function (): void {
        Route::get('/balances', [StockBalanceController::class, 'index'])->name('balances.index');
        Route::patch('/balances/threshold', [StockBalanceController::class, 'updateThreshold'])->name('balances.threshold');
        Route::get('/balances/reconcile', [StockBalanceController::class, 'reconcile'])->name('balances.reconcile');

        Route::get('/serials/scan', [ProductSerialController::class, 'scan'])->name('serials.scan');
        Route::get('/serials', [ProductSerialController::class, 'index'])->name('serials.index');
        Route::get('/serials/{serial}', [ProductSerialController::class, 'show'])->name('serials.show');

        Route::get('/movements', [StockMovementController::class, 'index'])->name('movements.index');
        Route::get('/movements/create', [StockMovementController::class, 'create'])->name('movements.create');
        Route::post('/movements', [StockMovementController::class, 'store'])->name('movements.store');
        Route::get('/movements/{movement}', [StockMovementController::class, 'show'])->name('movements.show');
        Route::post('/movements/{movement}/reverse', [StockMovementController::class, 'reverse'])->name('movements.reverse');

        Route::get('/reservations', [StockReservationController::class, 'index'])->name('reservations.index');
        Route::post('/reservations', [StockReservationController::class, 'store'])->name('reservations.store');
        Route::post('/reservations/{reservation}/release', [StockReservationController::class, 'release'])->name('reservations.release');

        Route::get('/opnames', [StockOpnameController::class, 'index'])->name('opnames.index');
        Route::post('/opnames', [StockOpnameController::class, 'store'])->name('opnames.store');
        Route::get('/opnames/{opname}', [StockOpnameController::class, 'show'])->name('opnames.show');
        Route::put('/opnames/{opname}/counts', [StockOpnameController::class, 'recordCounts'])->name('opnames.counts');
        Route::post('/opnames/{opname}/submit', [StockOpnameController::class, 'submit'])->name('opnames.submit');
        Route::post('/opnames/{opname}/approve', [StockOpnameController::class, 'approve'])->name('opnames.approve');

        Route::get('/adjustments', [StockAdjustmentController::class, 'index'])->name('adjustments.index');
        Route::post('/adjustments', [StockAdjustmentController::class, 'store'])->name('adjustments.store');
        Route::get('/adjustments/{adjustment}', [StockAdjustmentController::class, 'show'])->name('adjustments.show');
        Route::post('/adjustments/{adjustment}/submit', [StockAdjustmentController::class, 'submit'])->name('adjustments.submit');
        Route::post('/adjustments/{adjustment}/approve', [StockAdjustmentController::class, 'approve'])->name('adjustments.approve');
        Route::post('/adjustments/{adjustment}/reject', [StockAdjustmentController::class, 'reject'])->name('adjustments.reject');
        Route::post('/adjustments/{adjustment}/post', [StockAdjustmentController::class, 'post'])->name('adjustments.post');

        Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
        Route::get('/transfers/create', [StockTransferController::class, 'create'])->name('transfers.create');
        Route::get('/transfers/source-stock', [StockTransferController::class, 'sourceStock'])->name('transfers.source-stock');
        Route::post('/transfers', [StockTransferController::class, 'store'])->name('transfers.store');
        Route::get('/transfers/{transfer}', [StockTransferController::class, 'show'])->name('transfers.show');
        Route::post('/transfers/{transfer}/submit', [StockTransferController::class, 'submit'])->name('transfers.submit');
        Route::post('/transfers/{transfer}/approve', [StockTransferController::class, 'approve'])->name('transfers.approve');
        Route::post('/transfers/{transfer}/reject', [StockTransferController::class, 'reject'])->name('transfers.reject');
        Route::post('/transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('transfers.cancel');
        Route::post('/transfers/{transfer}/ship', [StockTransferController::class, 'ship'])->name('transfers.ship');
        Route::post('/transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('transfers.receive');
        Route::post('/transfers/{transfer}/discrepancies', [StockTransferController::class, 'reportDiscrepancy'])->name('transfers.discrepancies.store');
        Route::post('/transfers/{transfer}/discrepancies/{discrepancy}/approve', [StockTransferController::class, 'approveDiscrepancy'])->name('transfers.discrepancies.approve');
        Route::post('/transfers/{transfer}/discrepancies/{discrepancy}/reject', [StockTransferController::class, 'rejectDiscrepancy'])->name('transfers.discrepancies.reject');
    });

    Route::prefix('/purchasing')->name('purchasing.')->group(function (): void {
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

        Route::get('/orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [PurchaseOrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [PurchaseOrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/submit', [PurchaseOrderController::class, 'submit'])->name('orders.submit');
        Route::post('/orders/{order}/approve', [PurchaseOrderController::class, 'approve'])->name('orders.approve');
        Route::post('/orders/{order}/reject', [PurchaseOrderController::class, 'reject'])->name('orders.reject');
        Route::post('/orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('/orders/{order}/receipts', [GoodsReceiptController::class, 'store'])->name('orders.receipts.store');

        Route::get('/receipts', [GoodsReceiptController::class, 'index'])->name('receipts.index');
        Route::get('/receipts/{receipt}', [GoodsReceiptController::class, 'show'])->name('receipts.show');
        Route::post('/receipts/{receipt}/returns', [PurchaseReturnController::class, 'store'])->name('receipts.returns.store');

        Route::get('/returns', [PurchaseReturnController::class, 'index'])->name('returns.index');
        Route::get('/returns/{purchaseReturn}', [PurchaseReturnController::class, 'show'])->name('returns.show');

        Route::get('/payables', [SupplierInvoiceController::class, 'index'])->name('payables.index');
    });

    Route::prefix('/sales')->name('sales.')->group(function (): void {
        Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
        Route::get('/pos/scan', [PosController::class, 'scan'])->name('pos.scan');
        Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');

        Route::get('/returns', [SaleReturnController::class, 'index'])->name('returns.index');
        Route::get('/returns/{saleReturn}', [SaleReturnController::class, 'show'])->name('returns.show');
        Route::post('/returns/{saleReturn}/approve', [SaleReturnController::class, 'approve'])->name('returns.approve');
        Route::post('/returns/{saleReturn}/reject', [SaleReturnController::class, 'reject'])->name('returns.reject');
        Route::post('/returns/{saleReturn}/post', [SaleReturnController::class, 'post'])->name('returns.post');

        Route::get('/', [SaleController::class, 'index'])->name('index');
        Route::get('/{sale}', [SaleController::class, 'show'])->name('show');
        Route::get('/{sale}/receipt', [SaleController::class, 'receipt'])->name('receipt');
        Route::post('/{sale}/returns', [SaleReturnController::class, 'store'])->name('returns.store');
    });

    Route::prefix('/service')->name('service.')->group(function (): void {
        Route::get('/tickets', [ServiceTicketController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/create', [ServiceTicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [ServiceTicketController::class, 'store'])->name('tickets.store');
        Route::get('/tickets/{ticket}', [ServiceTicketController::class, 'show'])->name('tickets.show');
        Route::post('/tickets/{ticket}/attachments', [ServiceTicketController::class, 'uploadAttachment'])->name('tickets.attachments.store');
        Route::get('/tickets/{ticket}/attachments/{attachment}', [ServiceTicketController::class, 'showAttachment'])->name('tickets.attachments.show');
        Route::post('/tickets/{ticket}/assign', [ServiceTicketController::class, 'assignTechnician'])->name('tickets.assign');
        Route::post('/tickets/{ticket}/diagnoses', [ServiceTicketController::class, 'storeDiagnosis'])->name('tickets.diagnoses.store');
        Route::post('/tickets/{ticket}/diagnoses/{diagnosis}/approve', [ServiceTicketController::class, 'approveDiagnosis'])->name('tickets.diagnoses.approve');
        Route::post('/tickets/{ticket}/parts', [ServiceTicketController::class, 'addPart'])->name('tickets.parts.store');
        Route::post('/tickets/{ticket}/parts/{part}/issue', [ServiceTicketController::class, 'issuePart'])->name('tickets.parts.issue');
        Route::post('/tickets/{ticket}/parts/{part}/return', [ServiceTicketController::class, 'returnPart'])->name('tickets.parts.return');
        Route::post('/tickets/{ticket}/status', [ServiceTicketController::class, 'transitionStatus'])->name('tickets.status');
        Route::post('/tickets/{ticket}/payments', [ServiceTicketController::class, 'recordPayment'])->name('tickets.payments.store');
    });

    Route::prefix('/used-phones')->name('used-phones.')->group(function (): void {
        Route::get('/', [UsedPhonePurchaseController::class, 'index'])->name('index');
        Route::get('/create', [UsedPhonePurchaseController::class, 'create'])->name('create');
        Route::post('/', [UsedPhonePurchaseController::class, 'store'])->name('store');
        Route::get('/{purchase}', [UsedPhonePurchaseController::class, 'show'])->name('show');
        Route::post('/{purchase}/approve', [UsedPhonePurchaseController::class, 'approve'])->name('approve');
        Route::post('/{purchase}/reject', [UsedPhonePurchaseController::class, 'reject'])->name('reject');
        Route::post('/{purchase}/post', [UsedPhonePurchaseController::class, 'postAndPay'])->name('post');
        Route::post('/{purchase}/items/{item}/release-qc', [UsedPhonePurchaseController::class, 'releaseQc'])->name('items.release-qc');
        Route::post('/{purchase}/attachments', [UsedPhonePurchaseController::class, 'uploadAttachment'])->name('attachments.store');
        Route::get('/{purchase}/attachments/{attachment}', [UsedPhonePurchaseController::class, 'showAttachment'])->name('attachments.show');
    });

    Route::prefix('/finance')->name('finance.')->group(function (): void {
        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts', [AccountController::class, 'storeAccount'])->name('accounts.store');
        Route::post('/financial-accounts', [AccountController::class, 'storeFinancialAccount'])->name('financial-accounts.store');

        Route::get('/journals', [JournalController::class, 'index'])->name('journals.index');
        Route::post('/journals', [JournalController::class, 'store'])->name('journals.store');
        Route::post('/journals/{journal}/reverse', [JournalController::class, 'reverse'])->name('journals.reverse');
        Route::post('/periods', [JournalController::class, 'storePeriod'])->name('periods.store');
        Route::post('/periods/{period}/close', [JournalController::class, 'closePeriod'])->name('periods.close');
        Route::post('/periods/{period}/reopen', [JournalController::class, 'reopenPeriod'])->name('periods.reopen');

        Route::get('/settlements', [PaymentSettlementController::class, 'index'])->name('settlements.index');
        Route::post('/settlements', [PaymentSettlementController::class, 'store'])->name('settlements.store');

        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('/expenses/categories', [ExpenseController::class, 'storeCategory'])->name('expenses.categories.store');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::post('/expenses/{expense}/approve', [ExpenseController::class, 'approve'])->name('expenses.approve');
        Route::post('/expenses/{expense}/reject', [ExpenseController::class, 'reject'])->name('expenses.reject');
        Route::post('/expenses/{expense}/post', [ExpenseController::class, 'post'])->name('expenses.post');

        Route::get('/reports', [FinancialReportController::class, 'index'])->name('reports.index');
    });

    Route::prefix('/governance')->name('governance.')->group(function (): void {
        Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('/approvals/policies', [ApprovalController::class, 'storePolicy'])->name('approvals.policies.store');
        Route::post('/approvals/requests', [ApprovalController::class, 'submitRequest'])->name('approvals.requests.store');
        Route::post('/approvals/requests/{approvalRequest}/approve', [ApprovalController::class, 'approveStep'])->name('approvals.requests.approve');
        Route::post('/approvals/requests/{approvalRequest}/reject', [ApprovalController::class, 'rejectStep'])->name('approvals.requests.reject');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });

    Route::prefix('/reports')->name('reports.')->group(function (): void {
        Route::get('/', [ConsolidatedReportController::class, 'index'])->name('index');
        Route::get('/export', [ConsolidatedReportController::class, 'exportCsv'])->name('export');
    });
});
