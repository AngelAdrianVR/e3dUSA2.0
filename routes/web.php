<?php

use App\Http\Controllers\AppLayoutController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\BillingDashboardController;
use App\Http\Controllers\BonusController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchNoteController;
use App\Http\Controllers\BranchPriceHistoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\DesignAuthorizationController;
use App\Http\Controllers\DesignCategoryController;
use App\Http\Controllers\DesignOrderController;
use App\Http\Controllers\DiagramController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\FavoredProductController;
use App\Http\Controllers\FavoredStockRequestController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePaymentController;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\MediaLibraryController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PmsTaskController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductExchangeController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectTaskController;
use App\Http\Controllers\ProductFamilyController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\ProductionCostController;
use App\Http\Controllers\ProductionTaskController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\RequisitionController;
use App\Http\Controllers\RequisitionShipmentController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SalesAnalysisController;
use App\Http\Controllers\SampleTrackingController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\ShippingRateController;
use App\Http\Controllers\SparePartController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\StockProjectionController;
use App\Http\Controllers\StockRepositionController;
use App\Http\Controllers\StorageController;
use App\Http\Controllers\SupplierBankAccountController;
use App\Http\Controllers\SupplierContactController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierProductController;
use App\Http\Controllers\UserController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;



// Estado de carga de la aplicación
Route::get('/inicio', function () {
    return Inertia::render('Auth/Inicio');
})->name('inicio');

// Rutas de autenticación
Route::get('/', function () {
    return Inertia::render('Auth/Inicio', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});
Route::get('/dashboard/production-stats', [DashboardController::class, 'getProductionStats'])->name('dashboard.production-stats')->middleware('auth');
Route::get('/performance/hall-of-fame', [PerformanceController::class, 'hallOfFame'])->name('performance.hall-of-fame')->middleware('auth');

// Diagrama visual del proceso de venta y operativo (documentación interna)
Route::get('/diagrama', [DiagramController::class, 'index'])->middleware('auth')->name('diagram.index');

// importar archivos de ruta
Route::middleware('auth')->group(function () {
    require __DIR__ . '/web/payrolls.php';
    require __DIR__ . '/web/attendances.php';
    require __DIR__ . '/web/overtime_requests.php';
    require __DIR__ . '/web/users.php';
    require __DIR__ . '/web/vacation-logs.php';
    require __DIR__ . '/web/salary-increases.php';
    require __DIR__ . '/web/authorized-devices.php';
});

/**
 * =================================================================
 * RUTA PARA EL BUSCADOR GLOBAL
 * =================================================================
 * Esta ruta recibe un término de búsqueda y devuelve una colección
 * de resultados agrupados por modelo.
 */
Route::get('/global-search', [AppLayoutController::class, 'globalSearch'])->middleware('auth')->name('global.search');


// Rutas de Notificaciones (Añade la nueva ruta en este bloque)
Route::get('/notifications', [NotificationController::class, 'index'])->middleware('auth')->name('notifications.index');
Route::get('/notifications/dropdown', [NotificationController::class, 'dropdown'])->middleware('auth')->name('notifications.dropdown');
Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->middleware('auth')->name('notifications.read');
Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->middleware('auth')->name('notifications.read-all');

// ---> NUEVA RUTA PARA MARCAR VARIAS ESPECÍFICAS (ESTILO FACEBOOK) <---
Route::post('/notifications/read-selected', [NotificationController::class, 'readSelected'])->middleware('auth')->name('notifications.read-selected');

Route::delete('/notifications/destroy-all', [NotificationController::class, 'destroyAll'])->middleware('auth')->name('notifications.destroy-all');
Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->middleware('auth')->name('notifications.destroy');
Route::post('/notifications/destroy-selected', [NotificationController::class, 'destroySelected'])->middleware('auth')->name('notifications.destroy-selected');
Route::post('/notifications/send-test', [NotificationController::class, 'sendTest'])->middleware('auth')->name('notifications.send-test');


// Rutas de Biblioteca de medios
// routes/web.php
Route::post('/media-library', [MediaLibraryController::class, 'index'])->middleware('auth')->name('media-library.index');
Route::get('/media-library', [MediaLibraryController::class, 'index'])->middleware('auth')->name('media-library.index.get'); // También es buena idea tener una ruta GET para la carga inicial
Route::post('/media-library/store', [MediaLibraryController::class, 'store'])->name('media-library.store');
Route::post('/media-library/massive-delete', [MediaLibraryController::class, 'massiveDelete'])->name('media-library.massive-delete');
Route::delete('/media-library/{media}', [MediaLibraryController::class, 'destroy'])->name('media-library.destroy');


// ------- Products Routes ---------
Route::resource('catalog-products', ProductController::class)->middleware('auth');
Route::post('catalog-products/massive-delete', [ProductController::class, 'massiveDelete'])->middleware('auth')->name('catalog-products.massive-delete');
Route::post('catalog-products-get-matches', [ProductController::class, 'getMatches'])->middleware('auth')->name('catalog-products.get-matches');
Route::get('catalog-products-search-raw-materials', [ProductController::class, 'searchRawMaterial'])->middleware('auth')->name('catalog-products.search-raw-material');
Route::get('products-get-media/{product}', [ProductController::class, 'getProductMedia'])->middleware('auth')->name('products.get-media');
Route::get('products-mark-as-obsolet/{product}', [ProductController::class, 'markAsObsolet'])->middleware('auth')->name('catalog-products.obsolet');
Route::post('catalog-products/massive-obsolet', [ProductController::class, 'massiveObsolet'])->middleware('auth')->name('catalog-products.massive-obsolet');
Route::post('catalog-products/detach-variants', [ProductController::class, 'detachVariants'])->middleware('auth')->name('catalog-products.detach-variants');
Route::get('products-find-similar', [ProductController::class, 'findSimilar'])->middleware('auth')->name('catalog-products.find-similar');
Route::post('products/{product}/stock-movement', [ProductController::class, 'handleStockMovement'])->middleware('auth')->name('products.stock-movement');
Route::get('catalog-products/{catalog_product}/stock-movements', [ProductController::class, 'stockMovements'])->middleware('auth')->name('catalog-products.stock-movements');
Route::post('products/{product}/stock-shortages/{stockShortage}/resolve', [ProductController::class, 'resolveStockShortage'])->middleware('auth')->name('products.stock-shortage.resolve');
Route::post('products/{product}/stock-shortages/{stockShortage}/substitute', [ProductController::class, 'substituteStockShortage'])->middleware('auth')->name('products.stock-shortage.substitute');
Route::post('products-fetch-products', [ProductController::class, 'fetchProducts'])->middleware('auth')->name('products.fetch-products');
Route::post('catalog-products/QR-search-catalog-product', [ProductController::class, 'QRSearchCatalogProduct'])->middleware('auth')->name('catalog-products.QR-search-catalog-product');
Route::put('/products/{product}/simple-update', [ProductController::class, 'simpleUpdate'])->middleware('auth')->name('products.simple-update');
Route::put('products/{product}/update-stock-limits', [ProductController::class, 'updateStockLimits'])->middleware('auth')->name('products.update-stock-limits');
Route::get('catalog-products-prices-report', [ProductController::class, 'pricesReport'])->name('catalog-products.prices-report');
Route::get('catalog-products-export-excel', [ProductController::class, 'exportExcel'])->name('catalog-products.export-excel');
Route::get('catalog-products-export-excel-abc', [ProductController::class, 'exportExcelABC'])->name('catalog-products.export-excel-abc');
Route::get('products-fetch-products-list', [ProductController::class, 'fetchProductsList'])->name('products.fetch-products-list');
Route::post('products/massive-update', [ProductController::class, 'massiveUpdate'])->name('products.massive-update');
Route::post('catalog-products-search-parents', [ProductController::class, 'searchParents'])->middleware('auth')->name('catalog-products.search-parents'); // Ruta para buscar productos padres desde el modal al crear/editar un producto
// --- Categoría "Muestras y regalos" ---
Route::post('catalog-products/muestra', [ProductController::class, 'storeMuestra'])->middleware('auth')->name('catalog-products.store-muestra');
Route::put('catalog-products/{catalog_product}/muestra', [ProductController::class, 'updateMuestra'])->middleware('auth')->name('catalog-products.update-muestra');


// ------- product families Routes ---------
Route::resource('product-families', ProductFamilyController::class)->except('show')->middleware('auth');


//------------------ production-cost routes ----------------
Route::resource('production-costs', ProductionCostController::class)->except(['create', 'edit', 'show', 'destroy'])->middleware('auth');
Route::post('production-costs/massive-delete', [ProductionCostController::class, 'massiveDelete'])->middleware('auth')->name('production-costs.massive-delete');


// ------- brands Routes ---------
Route::resource('brands', BrandController::class)->except(['create', 'edit', 'show', 'destroy'])->middleware('auth');


// ------- CRM(branches sucursales Routes)  ---------
Route::resource('branches', BranchController::class)->middleware('auth');
Route::get('branches-report', [BranchController::class, 'report'])->middleware('auth')->name('branches.report');
Route::get('branches-export', [BranchController::class, 'export'])->middleware('auth')->name('branches.export');
Route::post('branches-get-matches', [BranchController::class, 'getMatches'])->middleware('auth')->name('branches.get-matches');
Route::post('branches/massive-delete', [BranchController::class, 'massiveDelete'])->middleware('auth')->name('branches.massive-delete');
Route::get('branches/{branch}/deletion-preview', [BranchController::class, 'deletionPreview'])->middleware('auth')->name('branches.deletion-preview');
Route::post('branches/deletion-preview', [BranchController::class, 'massiveDeletionPreview'])->middleware('auth')->name('branches.massive-deletion-preview');
Route::get('branches/{branch}/fetch-products', [BranchController::class, 'fetchBranchProducts'])->middleware('auth')->name('branches.fetch-products');
Route::get('branches/{branch}/matrix-data', [BranchController::class, 'getMatrixData'])->middleware('auth')->name('branches.matrix-data');
Route::put('branches/{branch}/duplicate-contacts/approve', [BranchController::class, 'approveDuplicateContacts'])->middleware('auth')->name('branches.duplicate-contacts.approve');
Route::put('branches/{branch}/duplicate-contacts/reject', [BranchController::class, 'rejectDuplicateContacts'])->middleware('auth')->name('branches.duplicate-contacts.reject');
Route::post('branches/{branch}/csf', [BranchController::class, 'uploadCsf'])->middleware('auth')->name('branches.csf.store');
Route::post('/branches/{branch}/add-products', [BranchController::class, 'addProducts'])->middleware('auth')->name('branches.add-products');
Route::delete('/branches/{branch}/products/{product}', [BranchController::class, 'removeProduct'])->middleware('auth')->name('branches.products.remove');
Route::post('/branches/quick-store-branch', [BranchController::class, 'quickStoreBranch'])->name('branches.quick-store');
Route::post('/branches/{branch}/quick-store-contact', [BranchController::class, 'quickStoreContact'])->name('branches.quick-store.contact');
Route::get('branches/{branch}/sales-analytics', [BranchController::class, 'getSalesAnalytics'])->middleware('auth')->name('branches.sales-analytics');
Route::get('/branches/{branch}/check-validity', [BranchController::class, 'checkSaleValidity'])->name('branches.check-validity');

// --- Grupos de clientes/sucursales ---
Route::get('branches-groups', [BranchController::class, 'groupsIndex'])->middleware('auth')->name('branches.groups.index');
Route::get('branches-search-group', [BranchController::class, 'searchForGroup'])->middleware('auth')->name('branches.groups.search');
Route::post('branches/{branch}/group', [BranchController::class, 'addToGroup'])->middleware('auth')->name('branches.groups.add');
Route::delete('branches/{branch}/group', [BranchController::class, 'removeFromGroup'])->middleware('auth')->name('branches.groups.remove');

// --- Sucursales hijas (matriz) ---
Route::get('branches/{branch}/child-candidates', [BranchController::class, 'searchChildCandidates'])->middleware('auth')->name('branches.children.candidates');
Route::post('branches/{branch}/children', [BranchController::class, 'addChildren'])->middleware('auth')->name('branches.children.add');

// --- Datos fiscales propios del cliente ---
Route::patch('branches/{branch}/fiscal', [BranchController::class, 'updateFiscalData'])->middleware('auth')->name('branches.fiscal.update');

// --- Vendedor asignado al cliente ---
Route::patch('branches/{branch}/account-manager', [BranchController::class, 'updateAccountManager'])->middleware('auth')->name('branches.account-manager.update');


// ------- CRM(Notas importantes de clientes Routes)  ---------
Route::get('/branches/{branch}/notes', [BranchNoteController::class, 'index'])->name('branch-notes.index');
Route::prefix('branch-notes')->name('branch-notes.')->group(function () {
    Route::post('/', [BranchNoteController::class, 'store'])->middleware('auth')->name('store');
    Route::put('/{branchNote}', [BranchNoteController::class, 'update'])->middleware('auth')->name('update');
    Route::delete('/{branchNote}', [BranchNoteController::class, 'destroy'])->middleware('auth')->name('destroy');
});


// --- Grupo de rutas para el Módulo de Análisis de Ventas ---
// Ruta para la vista principal del dashboard (Inertia)
Route::get('/sales-analysis', [SalesAnalysisController::class, 'index'])
    ->middleware('auth')
    ->name('sales-analysis.index');

// Vista imprimible (sin layout) del top de productos más vendidos
Route::get('/sales-analysis/products-print', [SalesAnalysisController::class, 'printTopSellingProducts'])
    ->middleware('auth')
    ->name('sales-analysis.products-print');

// --- Grupo de rutas para la API del dashboard ---
Route::middleware(['auth'])->prefix('api/sales-analysis')->as('api.sales-analysis.')->group(function () {
    // Rutas que ya tenías (con URI corregida)
    Route::get('/top-products', [SalesAnalysisController::class, 'getTopProducts'])->name('top-products');
    Route::get('/product-sales/{product}', [SalesAnalysisController::class, 'getProductSales'])->name('product-sales');
    Route::get('/top-customers', [SalesAnalysisController::class, 'getTopCustomers'])->name('top-customers');
    Route::get('/sales-metrics', [SalesAnalysisController::class, 'getSalesMetrics'])->name('sales-metrics');
    // Para obtener los detalles de ventas de un cliente específico
    Route::get('/customer-sales/{branch}', [SalesAnalysisController::class, 'getCustomerSalesDetails'])->name('customer-sales');
    // Para obtener el resumen de ventas por familia de producto
    Route::get('/product-families-sales', [SalesAnalysisController::class, 'getProductFamiliesSales'])->name('product-families-sales');
    Route::get('/top-sellers', [SalesAnalysisController::class, 'getTopSellers'])->name('top-sellers');
    Route::get('/seller-sales/{user}', [SalesAnalysisController::class, 'getSellerSalesDetails'])->name('seller-sales');

    // --- Análisis de productos más vendidos ---
    Route::get('/product-families', [SalesAnalysisController::class, 'getProductFamilies'])->name('product-families');
    Route::get('/product-search', [SalesAnalysisController::class, 'searchProducts'])->name('product-search');
    Route::get('/top-selling-products', [SalesAnalysisController::class, 'getTopSellingProducts'])->name('top-selling-products');
    Route::get('/product-sales-timeline/{product}', [SalesAnalysisController::class, 'getProductSalesTimeline'])->name('product-sales-timeline');
    Route::get('/product-sale-orders/{product}', [SalesAnalysisController::class, 'getProductSaleOrders'])->name('product-sale-orders');
});


// ------- (rutas de contactos de clientes)  ---------
Route::post('contacts', [ContactController::class, 'store'])->middleware('auth')->name('contacts.store');
Route::put('contacts/{contact}', [ContactController::class, 'update'])->middleware('auth')->name('contacts.update');
Route::delete('contacts/{contact}', [ContactController::class, 'destroy'])->middleware('auth')->name('contacts.destroy');


// ------- CRM(historial de precios de productos de cliente Routes)  ---------
Route::post('/branches/{branch}/products/{product}/price', [BranchPriceHistoryController::class, 'store'])->middleware('auth')->name('branches.products.price.store');
Route::patch('/branch-price-history/{priceHistory}/close', [BranchPriceHistoryController::class, 'close'])->middleware('auth')->name('branch-price-history.close');


// ------- CRM(cotizaciones Routes)  ---------
Route::resource('quotes', QuoteController::class)->middleware('auth');
Route::put('quotes/authorize/{quote}', [QuoteController::class, 'authorizeQuote'])->middleware('auth')->name('quotes.authorize');
Route::post('quotes-get-matches', [QuoteController::class, 'getMatches'])->middleware('auth')->name('quotes.get-matches');
Route::post('quotes-change-status/{quote}', [QuoteController::class, 'changeStatus'])->middleware('auth')->name('quotes.change-status');
Route::get('quotes-clone/{quote}', [QuoteController::class, 'clone'])->middleware('auth')->name('quotes.clone');
Route::post('quotes/massive-delete', [QuoteController::class, 'massiveDelete'])->middleware('auth')->name('quotes.massive-delete');
Route::get('quotes-fetch-branch-quotes/{branch}', [QuoteController::class, 'fetchBranchQuotes'])->middleware('auth')->name('quotes.branch-quotes');
Route::get('quotes/{quote}/details-for-sale', [QuoteController::class, 'getDetailsForSale'])->middleware(['auth'])->name('quotes.details-for-sale');
Route::put('/quotes/products/{quoteProduct}/updateStatus', [QuoteController::class, 'updateProductStatus'])->middleware('auth')->name('quotes.products.updateStatus');
Route::put('quotes/{quote}/payment-terms-notice', [QuoteController::class, 'updatePaymentTermsNotice'])->middleware('auth')->name('quotes.payment-terms-notice');


// ------- CRM(Ordenes de venta Routes)  ---------
Route::resource('sales', SaleController::class)->middleware('auth');
Route::post('sales/{sale}/sync-quote', [SaleController::class, 'syncQuote'])->middleware('auth')->name('sales.sync-quote');
Route::get('sales/{sale}/timeline', [SaleController::class, 'timeline'])->middleware('auth')->name('sales.timeline');
Route::post('sales/{sale}/testigos', [SaleController::class, 'storeTestigo'])->middleware('auth')->name('sales.testigos.store');
Route::delete('sales/{sale}/testigos/{media}', [SaleController::class, 'destroyTestigo'])->middleware('auth')->name('sales.testigos.destroy');
Route::get('sales/{sale}/media/{media}/download', [SaleController::class, 'downloadMedia'])->middleware('auth')->name('sales.media.download');
Route::post('sales/{sale}/clone', [SaleController::class, 'clone'])->middleware('auth')->name('sales.clone');
Route::post('sales/{sale}/oce-media', [SaleController::class, 'uploadOceMedia'])->middleware('auth')->name('sales.oce-media');
Route::post('sales/{sale}/invoice-media', [SaleController::class, 'uploadInvoiceMedia'])->middleware('auth')->name('sales.invoice-media');
Route::post('sales/{sale}/invoice-documents/{document}/review', [SaleController::class, 'reviewInvoiceDocument'])->middleware('auth')->name('sales.invoice-document-review');
Route::post('sales/{sale}/invoice-documents/{document}/delivery-review', [SaleController::class, 'markInvoiceDelivered'])->middleware('auth')->name('sales.invoice-document-delivery-review');
Route::post('sales/{sale}/invoice-cancellation-requests', [SaleController::class, 'storeInvoiceCancellationRequest'])->middleware('auth')->name('sales.invoice-cancellation-requests.store');
Route::put('sales/{sale}/invoice-cancellation-requests/{cancellationRequest}', [SaleController::class, 'updateInvoiceCancellationRequest'])->middleware('auth')->name('sales.invoice-cancellation-requests.update');
Route::delete('sales/{sale}/invoice-media/{media}', [SaleController::class, 'destroyInvoiceMedia'])->middleware('auth')->name('sales.invoice-media.destroy');
Route::get('sales/{sale}/invoice-files/{media}/download', [SaleController::class, 'downloadInvoiceFile'])->middleware('auth')->name('sales.invoice-files.download-file');
Route::put('sales/authorize/{sale}', [SaleController::class, 'authorizeSale'])->middleware('auth')->name('sales.authorize');
Route::put('sales/unauthorize/{sale}', [SaleController::class, 'unauthorizeSale'])->middleware('auth')->name('sales.unauthorize');
Route::post('sales-get-matches', [SaleController::class, 'getMatches'])->middleware('auth')->name('sales.get-matches');
Route::post('sales/massive-delete', [SaleController::class, 'massiveDelete'])->middleware('auth')->name('sales.massive-delete');
Route::get('sales/print/{sale}', [SaleController::class, 'print'])->middleware('auth')->name('sales.print');
Route::get('sales-fetch-all', [SaleController::class, 'fetchAll'])->middleware('auth')->name('sales.fetch-all');
Route::get('sales/branch-sales/{branch}', [SaleController::class, 'branchSales'])->middleware('auth')->name('sales.branch-sales');
Route::get('sales-quality-certificate/{sale}', [SaleController::class, 'QualityCertificate'])->middleware('auth')->name('sales.quality-certificate');


// ------- CRM(Ordenes de venta Routes)  ---------
Route::middleware(['auth:sanctum', 'verified'])->group(function () {

    // Registrar el cambio (POST)
    Route::post('/product-exchanges', [ProductExchangeController::class, 'store'])->name('product-exchanges.store');
    // Ver detalles de un cambio (para el formato de impresión)
    Route::get('/product-exchanges/{id}', [ProductExchangeController::class, 'show'])->name('product-exchanges.show');
    // Ruta para mostrar formato para imprimir el cambio de producto
    Route::get('/product-exchanges/print/{id}', [ProductExchangeController::class, 'print'])->name('product-exchanges.print');
});


// ------- CRM(Rutas de facturación)  ---------
Route::resource('invoices', InvoiceController::class)->middleware('auth');
Route::put('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
Route::post('invoices-get-matches', [InvoiceController::class, 'getMatches'])->middleware('auth')->name('invoices.get-matches');
Route::post('invoices-store-media/{invoice}', [InvoiceController::class, 'storeMedia'])->middleware('auth')->name('invoices.media.store');
Route::get('/invoices-pending-report', [InvoiceController::class, 'pendingReport'])->name('invoices.pending-report')->middleware(['auth']);
Route::post('/invoices/import-historical', [InvoiceController::class, 'importHistorical'])->middleware('auth')->name('invoices.import-historical'); // RUTA PARA IMPORTACIÓN


// ------- CRM(Rutas de pagos de facturación)  ---------
Route::post('/invoices/{invoice}/payments', [InvoicePaymentController::class, 'store'])->middleware('auth')->name('invoices.payments.store');


// ------- CRM(Rutas del Dashboard de Cobranza)  ---------
Route::get('/billing-dashboard', [BillingDashboardController::class, 'index'])
    ->middleware(['auth']) 
    ->name('billing.dashboard');

// Ruta para actualizar los folios y estado desde el modal del dashboard
Route::put('/billing/{sale}/update-folios', [BillingDashboardController::class, 'updateFolios'])
    ->middleware(['auth'])
    ->name('billing.update-folios');
Route::get('/billing/{sale}/details', [BillingDashboardController::class, 'details'])
    ->middleware(['auth'])
    ->name('billing.sale-details');
Route::post('/billing/{sale}/invoice-documents', [BillingDashboardController::class, 'storeInvoiceDocument'])
    ->middleware(['auth'])
    ->name('billing.invoice-documents.store');
Route::put('/billing/{sale}/invoice-documents/{document}', [BillingDashboardController::class, 'updateInvoiceDocument'])
    ->middleware(['auth'])
    ->name('billing.invoice-documents.update');
Route::post('/billing/{sale}/invoice-media/{media}/assign', [BillingDashboardController::class, 'assignInvoiceMedia'])
    ->middleware(['auth'])
    ->name('billing.invoice-media.assign');
Route::delete('/billing/{sale}/invoice-documents/{document}', [BillingDashboardController::class, 'destroyInvoiceDocument'])
    ->middleware(['auth'])
    ->name('billing.invoice-documents.destroy');
Route::post('/billing/{sale}/invoice-cancellation-requests/{cancellationRequest}/complete', [BillingDashboardController::class, 'completeCancellationRequest'])
    ->middleware(['auth'])
    ->name('billing.invoice-cancellation-requests.complete');
Route::get('/billing/report', [BillingDashboardController::class, 'report'])->name('billing.report');
Route::get('/billing/invoice-template', [BillingDashboardController::class, 'invoiceTemplate'])
    ->middleware(['auth'])
    ->name('billing.invoice-template');


// ------- (Produccion Routes)  ---------
Route::resource('productions', ProductionController::class)->except('show')->middleware('auth');
Route::get('/productions/{sale}', [ProductionController::class, 'show'])->middleware('auth')->name('productions.show');
Route::put('/productions/{production}/update-status', [ProductionController::class, 'updateStatus'])->middleware('auth')->name('productions.updateStatus');
Route::post('/productions/{sale}/testigos', [ProductionController::class, 'storeTestigo'])->middleware('auth')->name('productions.testigos.store');
Route::delete('/productions/{sale}/testigos/{media}', [ProductionController::class, 'destroyTestigo'])->middleware('auth')->name('productions.testigos.destroy');
Route::put('/productions/{sale}/estimated-finish', [ProductionController::class, 'updateEstimatedFinish'])->middleware('auth')->name('productions.updateEstimatedFinish');
Route::get('productions/print/{sale}', [ProductionController::class, 'print'])->middleware('auth')->name('productions.print');


// ------- (Rutas de envíos)  ---------
Route::resource('shipments', ShipmentController::class)->except(['create', 'show', 'edit'])->middleware('auth');
Route::get('/shipments/{sale}', [ShipmentController::class, 'show'])->middleware('auth')->name('shipments.show');
Route::post('shipments-get-matches', [ShipmentController::class, 'getMatches'])->middleware('auth')->name('shipments.get-matches');
// Rutas nuevas para actualizar guía y subir evidencia (reciben el ID del envío {shipment})
Route::put('shipments/{shipment}/tracking', [ShipmentController::class, 'updateTracking'])->name('shipments.update-tracking');
Route::post('shipments/{shipment}/evidence', [ShipmentController::class, 'storeEvidence'])->name('shipments.store-evidence');
// NUEVA RUTA - Para poder actualizar individualmente la cantidad de un producto dentro de una parcialidad
Route::put('shipments/products/{shipmentProduct}/quantity', [ShipmentController::class, 'updateProductQuantity'])->middleware('auth')->name('shipments.update-product-quantity');
Route::put('shipments/{shipment}/date', [ShipmentController::class, 'updateDate'])->name('shipments.update-date');
Route::put('shipments/{shipment}/notes', [ShipmentController::class, 'updateNotes'])->name('shipments.update-notes');
// Control integrado de antigüedad y salida de embarques (vista sin permisos)
Route::get('embarques', [ShipmentController::class, 'embarques'])->middleware('auth')->name('shipments.embarques');
Route::post('embarques/{shipment}/send', [ShipmentController::class, 'sendFromEmbarques'])->middleware('auth')->name('shipments.embarques.send');
Route::post('embarques/{shipment}/oc-wait/start', [ShipmentController::class, 'startOcWait'])->middleware('auth')->name('shipments.embarques.oc-wait.start');
Route::post('embarques/{shipment}/oc-wait/end', [ShipmentController::class, 'endOcWait'])->middleware('auth')->name('shipments.embarques.oc-wait.end');
Route::put('embarques/{shipment}/promise-date', [ShipmentController::class, 'updatePromiseDate'])->middleware('auth')->name('shipments.embarques.promise-date');
// ------- (Rutas de tarifas de envío / fichas de especificaciones de caja)  ---------
Route::resource('shipping-rates', ShippingRateController::class)
    ->only(['index', 'store', 'update', 'destroy'])
    ->middleware('auth');
Route::put('product-families/{productFamily}/sat-code', [ShippingRateController::class, 'updateFamilySatCode'])
    ->middleware('auth')
    ->name('product-families.sat-code');
// ------- (Rutas de proveedores)  ---------
Route::resource('suppliers', SupplierController::class)->middleware('auth');
Route::post('suppliers/massive-delete', [SupplierController::class, 'massiveDelete'])->middleware('auth')->name('suppliers.massive-delete');
Route::get('/suppliers/{supplier}/details', [SupplierController::class, 'getDetails'])->name('suppliers.get-details');


// ------- (Rutas de Cuentas Bancarias de Proveedores) ---------
Route::post('supplier-bank-accounts', [SupplierBankAccountController::class, 'store'])->middleware('auth')->name('supplier-bank-accounts.store');
Route::put('supplier-bank-accounts/{bankAccount}', [SupplierBankAccountController::class, 'update'])->middleware('auth')->name('supplier-bank-accounts.update');
Route::delete('supplier-bank-accounts/{bankAccount}', [SupplierBankAccountController::class, 'destroy'])->middleware('auth')->name('supplier-bank-accounts.destroy');


// ------- (Rutas para la relación Productos <-> Proveedores) ---------
Route::post('suppliers/{supplier}/products', [SupplierProductController::class, 'store'])->middleware('auth')->name('suppliers.products.store');
Route::put('suppliers/{supplier}/products/{product}', [SupplierProductController::class, 'update'])->middleware('auth')->name('suppliers.products.update');
Route::delete('suppliers/{supplier}/products/{product}', [SupplierProductController::class, 'destroy'])->middleware('auth')->name('suppliers.products.destroy');


// Rutas para gestionar los productos a favor
Route::middleware(['auth'])->group(function () {
    Route::get('/suppliers/{supplier}/favored-products', [FavoredProductController::class, 'index'])->name('suppliers.favored-products.index');
    Route::put('/favored-products/{favoredProduct}/discount', [FavoredProductController::class, 'discount'])->name('favored-products.discount');
    Route::put('favored-stock-requests/{favoredStockRequest}/receive', [FavoredStockRequestController::class, 'receive'])->name('favored-stock-requests.receive');
});


// ------- (Rutas de compras)  ---------
Route::resource('purchases', PurchaseController::class)->middleware('auth');
Route::post('purchases/massive-delete', [PurchaseController::class, 'massiveDelete'])->middleware('auth')->name('purchases.massive-delete');
Route::post('purchases-get-matches', [PurchaseController::class, 'getMatches'])->middleware('auth')->name('purchases.get-matches');
Route::put('purchases/authorize/{purchase}', [PurchaseController::class, 'authorizePurchase'])->middleware('auth')->name('purchases.authorize');
Route::get('purchases/print/{purchase}', [PurchaseController::class, 'print'])->middleware('auth')->name('purchases.print');
Route::put('/purchases/{purchase}/status', [PurchaseController::class, 'updateStatus'])->middleware('auth')->name('purchases.update-status');
Route::post('purchases-send-email/{purchase}', [PurchaseController::class, 'sendEmail'])->name('purchases.send-email');
Route::get('purchases-download-report', [PurchaseController::class, 'downloadReport'])->middleware('auth')->name('purchases.download-report');
Route::post('purchases/{purchase}/receive-products', [PurchaseController::class, 'receiveProducts'])->middleware('auth')->name('purchases.receive-products');


// ------- (Rutas de requisiciones de material)  ---------
Route::resource('requisitions', RequisitionController::class)->middleware('auth');
Route::post('requisitions/{requisition}/quotations', [RequisitionController::class, 'uploadQuotation'])->middleware('auth')->name('requisitions.upload-quotation');
Route::put('requisitions/{requisition}/authorize', [RequisitionController::class, 'authorizeRequisition'])->middleware('auth')->name('requisitions.authorize');
Route::post('requisitions/{requisition}/factory-order', [RequisitionController::class, 'markFactoryOrder'])->middleware('auth')->name('requisitions.factory-order');
Route::post('requisitions/{requisition}/factory-docs', [RequisitionController::class, 'uploadFactoryDocs'])->middleware('auth')->name('requisitions.factory-docs');
Route::post('requisitions/{requisition}/invoices', [RequisitionController::class, 'uploadInvoice'])->middleware('auth')->name('requisitions.upload-invoice');
Route::post('requisitions/{requisition}/payment', [RequisitionController::class, 'registerPayment'])->middleware('auth')->name('requisitions.payment');
Route::post('requisitions/{requisition}/delivery-date', [RequisitionController::class, 'registerDeliveryDate'])->middleware('auth')->name('requisitions.delivery-date');
Route::post('requisitions/{requisition}/complete', [RequisitionController::class, 'complete'])->middleware('auth')->name('requisitions.complete');
Route::post('requisitions/{requisition}/comments', [RequisitionController::class, 'addComment'])->middleware('auth')->name('requisitions.comments');
Route::patch('requisitions/{requisition}/sale-frequency', [RequisitionController::class, 'updateSaleFrequency'])->middleware('auth')->name('requisitions.sale-frequency');
Route::post('requisitions/{requisition}/media', [RequisitionController::class, 'uploadMedia'])->middleware('auth')->name('requisitions.upload-media');
Route::put('requisition-items/{item}/arrival-status', [RequisitionController::class, 'updateItemArrivalStatus'])->middleware('auth')->name('requisition-items.arrival-status');

// Guías de paquetería (arribos de mercancía)
Route::post('requisitions/{requisition}/shipments', [RequisitionShipmentController::class, 'assign'])->middleware('auth')->name('requisitions.assign-shipment');
Route::post('requisition-shipments', [RequisitionShipmentController::class, 'store'])->middleware('auth')->name('requisition-shipments.store');
Route::put('requisition-shipments/{shipment}', [RequisitionShipmentController::class, 'update'])->middleware('auth')->name('requisition-shipments.update');
Route::put('requisition-shipments/{shipment}/status', [RequisitionShipmentController::class, 'updateStatus'])->middleware('auth')->name('requisition-shipments.update-status');
Route::post('requisition-shipments/{shipment}/events', [RequisitionShipmentController::class, 'storeEvent'])->middleware('auth')->name('requisition-shipments.store-event');
Route::delete('requisition-shipment-events/{event}', [RequisitionShipmentController::class, 'destroyEvent'])->middleware('auth')->name('requisition-shipment-events.destroy');
Route::delete('requisition-shipments/{shipment}', [RequisitionShipmentController::class, 'destroy'])->middleware('auth')->name('requisition-shipments.destroy');


// ------- (Ruta Index de reposicion de stock)  ---------
Route::get('/stock-reposition', [StockRepositionController::class, 'index'])->name('stock-reposition.index')->middleware('auth');


// Rutas para el Dashboard de proyección de stock
Route::get('/stock-projection', [StockProjectionController::class, 'index'])->name('stock-projection.index')->middleware('auth');
Route::post('/stock-projection/report', [StockProjectionController::class, 'generateReport'])->name('stock-projection.report')->middleware('auth');
Route::get('/stock-projection/products', [StockProjectionController::class, 'fetchProducts'])->name('stock-projection.products')->middleware('auth');
Route::get('/stock-projection/product/{product}', [StockProjectionController::class, 'productProjection'])->name('stock-projection.product')->middleware('auth');
Route::post('/stock-projection/export', [StockProjectionController::class, 'exportReport'])->name('stock-projection.export')->middleware('auth');


// ------- (Rutas de diseño)  ---------
Route::resource('design-orders', DesignOrderController::class)->middleware('auth');
Route::put('design-orders/{designOrder}/start-work', [DesignOrderController::class, 'startWork'])->middleware('auth')->name('design-orders.start-work');
Route::post('design-orders/{designOrder}/finish-work', [DesignOrderController::class, 'finishWork'])->middleware('auth')->name('design-orders.finish-work');
Route::post('design-orders-get-matches', [DesignOrderController::class, 'getMatches'])->middleware('auth')->name('design-orders.get-matches');
Route::get('design-orders/authorize/{designOrder}', [DesignOrderController::class, 'authorizeDesignOrder'])->middleware('auth')->name('design-orders.authorize');
Route::get('design-orders-get-designers', [DesignOrderController::class, 'getDesigners'])->middleware('auth')->name('design-orders.get-designers');
Route::put('design-orders/{designOrder}/assign-designer', [DesignOrderController::class, 'assignDesigner'])->middleware('auth')->name('design-orders.assign-designer');
Route::post('/design-orders/check-similar', [DesignOrderController::class, 'checkSimilar'])->name('design-orders.check-similar');
Route::post('design-orders/massive-delete', [DesignOrderController::class, 'massiveDelete'])->middleware('auth')->name('design-orders.massive-delete');
Route::get('/design-orders-reports/designers-activity', [DesignOrderController::class, 'getDesignersActivityReport'])->middleware('auth')->name('design-orders.reports.designers-activity');
// ------- (Nuevas rutas para pausar y reanudar)  ---------
Route::put('design-orders/{designOrder}/pause', [DesignOrderController::class, 'pauseWork'])->middleware('auth')->name('design-orders.pause');
Route::put('design-orders/{designOrder}/resume', [DesignOrderController::class, 'resumeWork'])->middleware('auth')->name('design-orders.resume');

// Ruta para almacenar las categorías de diseño creadas desde el modal
Route::post('design-categories', [DesignCategoryController::class, 'store'])->name('design-categories.store');


// ------- (Rutas de autorizacion de diseño)  ---------
Route::resource('design-authorizations', DesignAuthorizationController::class)->middleware('auth');
Route::get('design-authorizations/get-files/{designOrder}', [DesignAuthorizationController::class, 'getDesignOrderFiles'])->middleware('auth')->name('design-authorizations.get-files');
Route::put('design-authorizations/{designAuthorization}/client-response', [DesignAuthorizationController::class, 'updateClientResponse'])->middleware('auth')->name('design-authorizations.client-response');
Route::post('design-authorizations/{designAuthorization}/authorize-internal', [DesignAuthorizationController::class, 'authorizeInternal'])->middleware('auth')->name('design-authorizations.authorize-internal');
Route::get('design-authorizations/print/{designAuthorization}', [DesignAuthorizationController::class, 'print'])->middleware('auth')->name('design-authorizations.print');
Route::post('design-authorizations/massive-delete', [DesignAuthorizationController::class, 'massiveDelete'])->middleware('auth')->name('design-authorizations.massive-delete');
Route::post('design-authorizations-get-matches', [DesignAuthorizationController::class, 'getMatches'])->middleware('auth')->name('design-authorizations.get-matches');


// ------- (Tareas de produccion Routes)  ---------
Route::put('/production-tasks/{production_task}/status', [ProductionTaskController::class, 'updateStatus'])->middleware('auth')->name('production-tasks.updateStatus');
Route::get('/production-tasks/{task}/details', [ProductionTaskController::class, 'getTaskDetails'])->name('production-tasks.details')->middleware('auth');


// ------- Recursos humanos(Bonuses Routes)  ---------
Route::resource('bonuses', BonusController::class)->except(['create', 'edit', 'show', 'destroy'])->middleware('auth');
Route::post('bonuses/massive-delete', [BonusController::class, 'massiveDelete'])->middleware('auth')->name('bonuses.massive-delete');


// ------- Rutas de reportes (sugerencias y quejas)  ---------
Route::resource('reports', ReportController::class)->only(['index', 'store', 'update'])->middleware('auth');


// ------- Recursos humanos(Discounts Routes)  ---------
Route::resource('discounts', DiscountController::class)->except(['create', 'edit', 'show', 'destroy'])->middleware('auth');
Route::post('discounts/massive-delete', [DiscountController::class, 'massiveDelete'])->middleware('auth')->name('discounts.massive-delete');


// ------- Recursos humanos(Holidays Routes)  ---------
Route::resource('holidays', HolidayController::class)->except(['create', 'edit', 'show', 'destroy'])->middleware('auth');
Route::post('holidays/massive-delete', [HolidayController::class, 'massiveDelete'])->middleware('auth')->name('holidays.massive-delete');


// ------- Historial de acciones rutas  ---------
Route::get('/audits', [AuditController::class, 'index'])->middleware('auth')->name('audits.index');
// Solo el usuario autorizado (id=1) puede eliminar registros de cambios en nómina.
Route::delete('/audits/{audit}', [AuditController::class, 'destroy'])->middleware('auth')->name('audits.destroy');


// ------- Roles rutas  ---------
Route::resource('role-permissions', RolePermissionController::class)
    ->only(['index', 'store', 'update', 'destroy'])
    ->middleware(['auth', 'verified'])
    ->parameter('role-permissions', 'role');


// ------- Permisos rutas  ---------
Route::resource('permissions', PermissionController::class)
    ->only(['store', 'update', 'destroy'])
    ->middleware(['auth', 'verified']);


// ------- Configuraciones globales (permiso "Ver configuraciones") ---------
Route::get('/settings', [SettingController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('settings.index');

Route::put('/settings/{key}', [SettingController::class, 'update'])
    ->middleware(['auth', 'verified'])
    ->name('settings.update');


// ------- tutorials & manuals routes  -------------
Route::resource('manuals', ManualController::class)->middleware('auth');
Route::put('manuals/increase-views/{manual}', [ManualController::class, 'increaseViews'])->name('manuals.increase-views')->middleware('auth');
Route::post('manuals/update-with-media/{manual}', [ManualController::class, 'updateWithMedia'])->name('manuals.update-with-media')->middleware('auth');


// ------- Machines Routes  ---------
Route::resource('machines', MachineController::class)->middleware('auth');
Route::post('machines/massive-delete', [MachineController::class, 'massiveDelete'])->middleware('auth')->name('machines.massive-delete');
Route::post('machines/upload-files/{machine}', [MachineController::class, 'uploadFiles'])->middleware('auth')->name('machines.upload-files');
// Route::post('machines/QR-search-machine', [MachineController::class, 'QRSearchMachine'])->name('machines.QR-search-machine');


// ------- Rutas de seguimiento de muestras  ---------
Route::resource('sample-trackings', SampleTrackingController::class)->middleware('auth');
Route::post('sample-trackings/massive-delete', [SampleTrackingController::class, 'massiveDelete'])->middleware('auth')->name('sample-trackings.massive-delete');
Route::post('sample-trackings-get-matches', [SampleTrackingController::class, 'getMatches'])->middleware('auth')->name('sample-trackings.get-matches');
Route::put('sample-trackings/authorize/{sampleTracking}', [SampleTrackingController::class, 'authorizeSample'])->middleware('auth')->name('sample-trackings.authorize');
Route::put('sample-trackings-update-status/{sampleTracking}', [SampleTrackingController::class, 'updateStatus'])->middleware('auth')->name('sample-trackings.update-status');
Route::post('/sample-trackings/quick-store-branch', [SampleTrackingController::class, 'quickStoreBranch'])->name('sample-trackings.quick-store.branch');
Route::post('/sample-trackings/{branch}/quick-store-contact', [SampleTrackingController::class, 'quickStoreContact'])->name('sample-trackings.quick-store.contact');
Route::post('sample-trackings/{sampleTracking}/prepare-sale', [SampleTrackingController::class, 'prepareSale'])->middleware('auth')->name('sample-trackings.prepare-sale');
Route::post('sample-trackings/{sampleTracking}/release-lock', [SampleTrackingController::class, 'releaseLock'])->middleware('auth')->name('sample-trackings.release-lock');


// ------- Maintenances routes  -------------
Route::resource('maintenances', MaintenanceController::class)->except(['index', 'create', 'show'])->middleware('auth');
Route::get('maintenances/create/{selectedMachine}', [MaintenanceController::class, 'create'])->name('maintenances.create')->middleware('auth');
Route::put('maintenances/validate/{maintenance}', [MaintenanceController::class, 'validateWork'])->name('maintenances.validate')->middleware('auth');


// ---------- spare parts routes  ---------------
Route::resource('spare-parts', SparePartController::class)->except(['index', 'create', 'show'])->middleware('auth');
Route::get('spare-parts/create/{selectedMachine}', [SparePartController::class, 'create'])->name('spare-parts.create')->middleware('auth');


// --------------------- Rutas de almacen -----------------------------
Route::get('/storages', [StorageController::class, 'index'])->name('storages.index');

// Historial de movimientos de inventario (entradas y salidas)
Route::get('/stock-movements', [StockMovementController::class, 'index'])->name('stock-movements.index')->middleware('auth');
Route::delete('/stock-movements/bulk', [StockMovementController::class, 'destroyBulk'])->name('stock-movements.bulk-destroy')->middleware('auth');
Route::delete('/stock-movements/{stockMovement}', [StockMovementController::class, 'destroy'])->name('stock-movements.destroy')->middleware('auth');


// --------------------- Rutas de actualizaciones -----------------------------
Route::middleware(['auth', 'verified' /* 'admin' */])->prefix('admin')->name('admin.')->group(function () {
    
    // Rutas resource estándar (index, store, create, etc.)
    Route::resource('releases', ReleaseController::class)->only(['index', 'store', 'create', 'edit', 'update', 'destroy']);
    
    // Ruta personalizada para publicar
    Route::post('releases/{release}/publish', [ReleaseController::class, 'publish'])->name('releases.publish');
});

// Rutas de Usuario (Interacción General) --------------------------------------------------
Route::middleware(['auth'])->group(function () {
    Route::post('/releases/{release}/mark-as-read', [ReleaseController::class, 'markAsRead'])->name('releases.mark-read');
});


// ---------- calendar (events/tasks) routes  ---------------
Route::prefix('calendar')->name('calendar.')->group(function () {
    // Vistas principales
    Route::get('/', [CalendarController::class, 'index'])->middleware('auth')->name('index');
    Route::get('/create', [CalendarController::class, 'create'])->middleware('auth')->name('create');
    Route::post('/', [CalendarController::class, 'store'])->middleware('auth')->name('store');

    // Acciones para Tareas
    Route::patch('/tasks/{task}/complete', [CalendarController::class, 'updateTaskStatus'])->middleware('auth')->name('tasks.complete');

    // Acciones para Eventos (invitaciones)
    Route::patch('/events/{event}/invitation', [CalendarController::class, 'updateInvitationStatus'])->middleware('auth')->name('events.invitation');
    
    // Acción para eliminar cualquier entrada
    Route::delete('/entries/{calendarEntry}', [CalendarController::class, 'destroy'])->middleware('auth')->name('entries.destroy');
});


Route::middleware(['auth'])->group(function () {
    
    // // ==========================================
    // // MÓDULO PMS (Control de Actividades ISO)
    // // ==========================================
    // Route::prefix('pms')->name('pms.')->group(function () {
        
    //     // Vista principal (Tablero Kanban). Se pasan los detalles en la misma colección (para el modal)
    //     Route::get('/', [PmsTaskController::class, 'index'])->name('index');
        
    //     // Crear una nueva tarea manualmente (Para usuarios con permiso)
    //     Route::post('/', [PmsTaskController::class, 'store'])->name('store');
        
    //     // Actualizar la tarea completa (Responsable, Fechas, Prioridad, etc.) desde el Modal
    //     Route::put('/{pmsTask}', [PmsTaskController::class, 'update'])->name('update');
        
    //     // Eliminar tarea
    //     Route::delete('/{pmsTask}', [PmsTaskController::class, 'destroy'])->name('destroy');
        
    //     // Ruta específica y optimizada para arrastrar y soltar (Drag & Drop)
    //     // También maneja la subida de evidencia y actualización a Terminado (guardando finished_at)
    //     Route::post('/{pmsTask}/status', [PmsTaskController::class, 'updateStatus'])->name('update-status');
        
    // });

    // ==========================================
    // MÓDULO PROYECTOS
    // ==========================================
    Route::prefix('projects')->name('projects.')->group(function () {

        // Lista de proyectos (la creación/edición se hace vía modal en el Index)
        Route::get('/', [ProjectController::class, 'index'])->name('index');
        Route::post('/', [ProjectController::class, 'store'])->name('store');

        // Carga de tareas por usuario (drawer de saturación). Va ANTES de /{project}
        Route::get('/workload', [ProjectController::class, 'workload'])->name('workload');

        // Detalle del proyecto (pestañas: Información, Tareas, Gantt)
        Route::get('/{project}', [ProjectController::class, 'show'])->name('show');
        Route::put('/{project}', [ProjectController::class, 'update'])->name('update');
        Route::delete('/{project}', [ProjectController::class, 'destroy'])->name('destroy');

        // Subida de archivos al proyecto sin re-validar todo el formulario
        Route::post('/{project}/files', [ProjectController::class, 'uploadFiles'])->name('files.store');

        // Tareas anidadas al proyecto
        Route::post('/{project}/tasks', [ProjectTaskController::class, 'store'])->name('tasks.store');
        // La ruta es PUT: el frontend envía POST + _method=put (necesario para subir archivos con Inertia)
        // y Symfony reescribe el método a PUT automáticamente.
        Route::put('/{project}/tasks/{task}', [ProjectTaskController::class, 'update'])->name('tasks.update');
        Route::delete('/{project}/tasks/{task}', [ProjectTaskController::class, 'destroy'])->name('tasks.destroy');

        // Ruta optimizada para arrastrar y soltar (Drag & Drop) en el Kanban
        Route::post('/{project}/tasks/{task}/status', [ProjectTaskController::class, 'updateStatus'])->name('tasks.update-status');

        // Finalizar tarea con evidencia obligatoria (máx. 3 archivos) y notas opcionales
        Route::post('/{project}/tasks/{task}/finish', [ProjectTaskController::class, 'finish'])->name('tasks.finish');

        // Calificar el desempeño de la tarea (solo el creador del proyecto)
        Route::post('/{project}/tasks/{task}/rating', [ProjectTaskController::class, 'rateTask'])->name('tasks.rating');

        // Comentarios con menciones (devuelve JSON para insertar sin recargar)
        Route::post('/{project}/tasks/{task}/comments', [ProjectTaskController::class, 'storeComment'])->name('tasks.comments.store');

        // Marca como leídos los comentarios donde el usuario fue mencionado (devuelve JSON)
        Route::post('/{project}/tasks/{task}/comments/read', [ProjectTaskController::class, 'markCommentsRead'])->name('tasks.comments.read');
    });

});


// eliminacion de archivos 
Route::delete('/media/{media}', function (Media $media) {
    try {
        $media->delete(); // Elimina el archivo y su registro

        return response()->json(['message' => 'Archivo eliminado correctamente.'], 200);
    } catch (\Exception $e) {
        return response()->json(['error' => 'Error al eliminar el archivo.'], 500);
    }
})->name('media.delete-file');


// ============== COMANDOS ARTISAN ==============
Route::get('/clear-cache', function () {
    Artisan::call('cache:clear');
    Artisan::call('route:clear');
    Artisan::call('config:clear');
    Artisan::call('view:clear');

    return 'Cache, config, route y view limpiados correctamente ✔️';
});

Route::get('/cerrar-nominas', function () {
    Artisan::call('app:manage-weekly-payroll');
    return 'Comando ejecutado correctamente.';
});

Route::get('/clear-notifications', function () {
    Artisan::call('notifications:clear-old');

    return response(Artisan::output(), 200)->header('Content-Type', 'text/plain');
})->name('notifications.clear-old');

// Migra las autorizaciones antiguas (guardadas como "updated") al evento "authorized"
// para que aparezcan en la pestaña de Autorizaciones del historial de acciones.
//   /migrar-autorizaciones             -> ejecuta la migración
//   /migrar-autorizaciones?dry_run=1   -> solo cuenta los registros afectados, sin modificar nada
// Solo puede ejecutarlo el usuario con id 1 (debe haber iniciado sesión).
Route::get('/migrar-autorizaciones', function () {
    abort_unless(auth()->check() && auth()->id() === 1, 403);

    Artisan::call('audits:migrate-authorizations', [
        '--dry-run' => request()->boolean('dry_run'),
    ]);

    return response(Artisan::output(), 200)->header('Content-Type', 'text/plain');
})->middleware('auth')->name('audits.migrate-authorizations');

// Cierra los envíos pendientes de órdenes anteriores al corte para que no
// aparezcan en el tablero de embarques ni cuenten en sus estadísticas.
//   /cerrar-embarques-antiguos                  -> ejecuta el cierre
//   /cerrar-embarques-antiguos?dry_run=1        -> solo cuenta los envíos afectados
//   /cerrar-embarques-antiguos?cutoff=2026-03-01 -> cambia la fecha de corte
// Solo puede ejecutarlo el usuario con id 1 (debe haber iniciado sesión).
Route::get('/cerrar-embarques-antiguos', function () {
    abort_unless(auth()->check() && auth()->id() === 1, 403);

    Artisan::call('embarques:close-legacy', [
        '--dry-run' => request()->boolean('dry_run'),
        '--cutoff' => request()->query('cutoff', '2026-03-01'),
    ]);

    return response(Artisan::output(), 200)->header('Content-Type', 'text/plain');
})->middleware('auth')->name('embarques.close-legacy');