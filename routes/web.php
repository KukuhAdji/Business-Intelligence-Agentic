<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ForecastController;
use App\Http\Controllers\Master\BusinessRuleController;
use App\Http\Controllers\Master\IngredientController;
use App\Http\Controllers\Master\MenuItemController;
use App\Http\Controllers\Master\SalesTransactionController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\PartnershipController;
use App\Http\Controllers\PublicPortalController;
use App\Http\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

// Public Portal (Tanpa Login — Least Privilege)
Route::prefix('portal')->name('portal.')->group(function (): void {
    Route::get('/', [PublicPortalController::class, 'index'])->name('index');
    Route::get('/kemitraan', [PublicPortalController::class, 'showPartnershipForm'])->name('kemitraan');
    Route::post('/kemitraan', [PublicPortalController::class, 'storePartnershipInquiry'])->name('kemitraan.store');
    Route::get('/reservasi', [PublicPortalController::class, 'showReservationChat'])->name('reservasi');
    Route::post('/reservasi/chat', [PublicPortalController::class, 'chatReservation'])->name('reservasi.chat');
});

// Authentication & Demo Switcher
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'authenticate'])->name('login.attempt');
Route::post('/demo-switch', [AuthController::class, 'switchDemoRole'])->name('demo.switch');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Internal Operational Routes (Owner & Store Manager)
Route::middleware(['auth', 'role:owner,store_manager'])->group(function (): void {
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Fitur 1: Peramalan Stok & Omzet
    Route::get('/forecasts', [ForecastController::class, 'index'])->name('forecasts.index');
    Route::post('/forecasts/run', [ForecastController::class, 'run'])->name('forecasts.run');

    // Fitur 2: Pusat Persetujuan HITL & Agen Operasi Proaktif
    Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::post('/approvals/scan', [ApprovalController::class, 'scan'])->name('approvals.scan');
    Route::post('/approvals/{proposal}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
    Route::patch('/approvals/{proposal}/edit-approve', [ApprovalController::class, 'editApprove'])->name('approvals.edit-approve');
    Route::post('/approvals/{proposal}/reject', [ApprovalController::class, 'reject'])->name('approvals.reject');
    Route::get('/approvals/{proposal}/po-print', [ApprovalController::class, 'printPo'])->name('approvals.po-print');

    // Fitur 3 & 4: Triase Kemitraan & Kalender/Daftar Reservasi
    Route::get('/partnerships', [PartnershipController::class, 'index'])->name('partnerships.index');
    Route::post('/partnerships/{partnershipInquiry}/clarification', [PartnershipController::class, 'sendClarification'])->name('partnerships.clarification');
    Route::post('/partnerships/{partnershipInquiry}/decide', [PartnershipController::class, 'decide'])->name('partnerships.decide');

    Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::post('/reservations/{reservation}/confirm', [ReservationController::class, 'confirm'])->name('reservations.confirm');
    Route::post('/reservations/{reservation}/reject', [ReservationController::class, 'reject'])->name('reservations.reject');
    Route::post('/reservations/{reservation}/escalate', [ReservationController::class, 'escalate'])->name('reservations.escalate');

    // Fitur 5: Audit Log Permanen (Read-Only)
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

    // Master Data CRUD
    Route::prefix('master')->name('master.')->group(function (): void {
        // Menu & Resep BOM
        Route::get('/menus', [MenuItemController::class, 'index'])->name('menus.index');
        Route::post('/menus', [MenuItemController::class, 'store'])->name('menus.store');
        Route::put('/menus/{menuItem}', [MenuItemController::class, 'update'])->name('menus.update');
        Route::delete('/menus/{menuItem}', [MenuItemController::class, 'destroy'])->name('menus.destroy');
        Route::post('/menus/{menuItem}/bom', [MenuItemController::class, 'storeBom'])->name('menus.bom.store');
        Route::delete('/menus/{menuItem}/bom/{recipeBom}', [MenuItemController::class, 'destroyBom'])->name('menus.bom.destroy');

        // Bahan Baku & Mutasi Stok
        Route::get('/ingredients', [IngredientController::class, 'index'])->name('ingredients.index');
        Route::post('/ingredients', [IngredientController::class, 'store'])->name('ingredients.store');
        Route::put('/ingredients/{ingredient}', [IngredientController::class, 'update'])->name('ingredients.update');
        Route::delete('/ingredients/{ingredient}', [IngredientController::class, 'destroy'])->name('ingredients.destroy');
        Route::post('/ingredients/{ingredient}/movements', [IngredientController::class, 'recordMovement'])->name('ingredients.movements.store');

        // Pemasok
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

        // Pencatatan Penjualan Harian
        Route::get('/sales', [SalesTransactionController::class, 'index'])->name('sales.index');
        Route::post('/sales', [SalesTransactionController::class, 'store'])->name('sales.store');
        Route::delete('/sales/{salesTransaction}', [SalesTransactionController::class, 'destroy'])->name('sales.destroy');

        // Aturan Bisnis (Guardrail)
        Route::get('/business-rules', [BusinessRuleController::class, 'index'])->name('business-rules.index');
        Route::put('/business-rules/{businessRule}', [BusinessRuleController::class, 'update'])->name('business-rules.update');
    });
});
