<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\Manager\ManagerAssistantController;
use App\Http\Controllers\Manager\ManagerDashboardController;
use App\Http\Controllers\Manager\ManagerForecastController;
use App\Http\Controllers\Manager\ManagerInventoryController;
use App\Http\Controllers\Manager\ManagerSalesController;
use App\Http\Controllers\Manager\ManagerSpaceController;
use App\Http\Controllers\Manager\ManagerSupplierController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Owner\OwnerAuditLogController;
use App\Http\Controllers\Owner\OwnerBusinessDecisionController;
use App\Http\Controllers\Owner\OwnerCommandController;
use App\Http\Controllers\Owner\OwnerDashboardController;
use App\Http\Controllers\Owner\OwnerStockAlertController;
use App\Http\Controllers\PublicConfirmationController;
use App\Http\Controllers\SupplierConfirmationController;
use Illuminate\Support\Facades\Route;

// Publik (Tanpa Login): Katalog, AI Barista, Booking Ruangan, & Pengajuan Kerja Sama
Route::get('/', [CustomerPortalController::class, 'home'])->name('home');
Route::get('/menu-ai', [CustomerPortalController::class, 'showMenuAi'])->name('customer.menu-ai');
Route::post('/menu-ai/recommend', [CustomerPortalController::class, 'recommendMenuAi'])
    ->middleware('throttle:30,1')
    ->name('customer.menu-ai.recommend');
Route::get('/booking', [CustomerPortalController::class, 'showBooking'])->name('customer.booking');
Route::post('/booking/chat', [CustomerPortalController::class, 'chatBooking'])
    ->middleware('throttle:30,1')
    ->name('customer.booking.chat');
Route::get('/booking/konfirmasi/{token}', [PublicConfirmationController::class, 'confirmBooking'])->name('booking.confirm');
Route::get('/kerjasama', [CustomerPortalController::class, 'showPartnership'])->name('customer.partnership');
Route::post('/kerjasama/chat', [CustomerPortalController::class, 'chatPartnership'])
    ->middleware('throttle:30,1')
    ->name('customer.partnership.chat');
Route::post('/kerjasama', [CustomerPortalController::class, 'storePartnership'])
    ->middleware('throttle:15,1')
    ->name('customer.partnership.store');
Route::get('/kerjasama/konfirmasi/{token}', [PublicConfirmationController::class, 'confirmPartnership'])->name('partnership.confirm');

// Konfirmasi 1-Klik Mitra Stok Barang (Signed Token)
Route::get('/mitra/konfirmasi/{token}', [SupplierConfirmationController::class, 'show'])->name('supplier.confirm.show');
Route::post('/mitra/konfirmasi/{token}', [SupplierConfirmationController::class, 'respond'])
    ->middleware('throttle:20,1')
    ->name('supplier.confirm.respond');

// Autentikasi Khusus Internal Staff (Manager & Pemilik)
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'authenticate'])
    ->middleware('throttle:15,1')
    ->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Notifikasi Internal Terautentikasi (Manager & Pemilik)
Route::middleware(['auth', 'role:manager,owner'])->group(function (): void {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
});

// Role 2: Manager Workspace
Route::prefix('manager')
    ->name('manager.')
    ->middleware(['auth', 'role:manager,owner'])
    ->group(function (): void {
        Route::get('/dashboard', [ManagerDashboardController::class, 'index'])->name('dashboard');

        Route::get('/asisten-ai', [ManagerAssistantController::class, 'index'])->name('assistant.index');
        Route::post('/asisten-ai/chat', [ManagerAssistantController::class, 'chat'])->name('assistant.chat');
        Route::patch('/asisten-ai/threads/{threadId}', [ManagerAssistantController::class, 'renameThread'])->name('assistant.threads.rename');
        Route::delete('/asisten-ai/threads/{threadId}', [ManagerAssistantController::class, 'deleteThread'])->name('assistant.threads.delete');

        Route::get('/penjualan', [ManagerSalesController::class, 'index'])->name('sales.index');
        Route::get('/penjualan/template/{format}', [ManagerSalesController::class, 'downloadTemplate'])
            ->whereIn('format', ['csv', 'xlsx'])
            ->name('sales.template');
        Route::post('/penjualan/csv-preview', [ManagerSalesController::class, 'previewCsv'])->name('sales.csv-preview');
        Route::post('/penjualan/csv-import', [ManagerSalesController::class, 'importCsv'])->name('sales.csv-import');
        Route::post('/penjualan/csv-clear', [ManagerSalesController::class, 'clearCsvPreview'])->name('sales.csv-clear');
        Route::delete('/penjualan/{salesTransaction}', [ManagerSalesController::class, 'destroy'])->name('sales.destroy');

        Route::get('/prediksi-nhits', [ManagerForecastController::class, 'index'])->name('forecasts.index');
        Route::post('/prediksi-nhits/run', [ManagerForecastController::class, 'run'])->name('forecasts.run');
        Route::post('/prediksi-nhits/evaluate-alerts', [ManagerForecastController::class, 'evaluateAlerts'])->name('forecasts.evaluate-alerts');

        Route::get('/inventori', [ManagerInventoryController::class, 'index'])->name('inventory.index');
        Route::post('/inventori/menus', [ManagerInventoryController::class, 'storeMenu'])->name('inventory.menus.store');
        Route::put('/inventori/menus/{menuItem}', [ManagerInventoryController::class, 'updateMenu'])->name('inventory.menus.update');
        Route::delete('/inventori/menus/{menuItem}', [ManagerInventoryController::class, 'destroyMenu'])->name('inventory.menus.destroy');
        Route::post('/inventori/menus/{menuItem}/bom', [ManagerInventoryController::class, 'storeBom'])->name('inventory.bom.store');
        Route::delete('/inventori/menus/{menuItem}/bom/{recipeBom}', [ManagerInventoryController::class, 'destroyBom'])->name('inventory.bom.destroy');
        Route::post('/inventori/ingredients', [ManagerInventoryController::class, 'storeIngredient'])->name('inventory.ingredients.store');
        Route::put('/inventori/ingredients/{ingredient}', [ManagerInventoryController::class, 'updateIngredient'])->name('inventory.ingredients.update');
        Route::post('/inventori/ingredients/{ingredient}/movements', [ManagerInventoryController::class, 'recordMovement'])->name('inventory.movements.store');
        Route::post('/inventori/po/{supplierOrder}/receive', [ManagerInventoryController::class, 'receivePo'])->name('inventory.po.receive');

        Route::get('/mitra-stok', [ManagerSupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/mitra-stok', [ManagerSupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/mitra-stok/{supplier}', [ManagerSupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/mitra-stok/{supplier}', [ManagerSupplierController::class, 'destroy'])->name('suppliers.destroy');

        Route::get('/operasional-ruang', [ManagerSpaceController::class, 'index'])->name('spaces.index');
        Route::post('/operasional-ruang/{reservation}/confirm', [ManagerSpaceController::class, 'confirm'])->name('spaces.confirm');
        Route::post('/operasional-ruang/{reservation}/check-in', [ManagerSpaceController::class, 'checkIn'])->name('spaces.check-in');
        Route::post('/operasional-ruang/{reservation}/reject', [ManagerSpaceController::class, 'reject'])->name('spaces.reject');
        Route::post('/operasional-ruang/{reservation}/escalate', [ManagerSpaceController::class, 'escalate'])->name('spaces.escalate');
    });

// Role 3: Pemilik / Owner Workspace (Strict Owner-Only Hard-Gate)
Route::prefix('owner')
    ->name('owner.')
    ->middleware(['auth', 'role:owner'])
    ->group(function (): void {
        Route::get('/dashboard', [OwnerDashboardController::class, 'index'])->name('dashboard');

        Route::get('/command-center', [OwnerCommandController::class, 'index'])->name('command-center.index');
        Route::post('/command-center/execute', [OwnerCommandController::class, 'execute'])->name('command-center.execute');
        Route::post('/command-center/proposals/{proposal}/decide', [OwnerCommandController::class, 'decideProposal'])->name('command-center.proposals.decide');
        Route::patch('/command-center/threads/{threadId}', [OwnerCommandController::class, 'renameThread'])->name('command-center.threads.rename');
        Route::delete('/command-center/threads/{threadId}', [OwnerCommandController::class, 'deleteThread'])->name('command-center.threads.delete');

        Route::get('/notifikasi-stok', [OwnerStockAlertController::class, 'index'])->name('stock-alerts.index');
        Route::post('/notifikasi-stok/orders/{supplierOrder}/dispatch', [OwnerStockAlertController::class, 'dispatchPo'])->name('stock-alerts.dispatch');
        Route::post('/notifikasi-stok/orders/{supplierOrder}/switch-supplier', [OwnerStockAlertController::class, 'switchSupplier'])->name('stock-alerts.switch-supplier');
        Route::get('/po/{supplierOrder}/print', [OwnerStockAlertController::class, 'printPo'])->name('po.print');

        Route::get('/keputusan-bisnis', [OwnerBusinessDecisionController::class, 'index'])->name('decisions.index');
        Route::post('/keputusan-bisnis/partnerships/{partnershipInquiry}/decide', [OwnerBusinessDecisionController::class, 'decidePartnership'])->name('decisions.partnership');
        Route::put('/keputusan-bisnis/rules/{businessRule}', [OwnerBusinessDecisionController::class, 'updateRule'])->name('decisions.rules.update');

        Route::get('/audit-log', [OwnerAuditLogController::class, 'index'])->name('audit-log.index');
    });
