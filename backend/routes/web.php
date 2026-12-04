<?php

use App\Http\Controllers\BorrowingController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\HistoryReportController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\StockMovementController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Route;

Route::get('/', [SessionController::class, 'home']);
Route::get('/login', [SessionController::class, 'create'])->name('login');
Route::get('/register', [RegistrationController::class, 'create'])->middleware('guest')->name('register');
Route::post('/register', [RegistrationController::class, 'store'])->middleware(['guest', 'throttle:10,1']);
Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:10,1');
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth');
Route::middleware(['auth', ActiveAccount::class])->group(function () {
    Route::get('/borrowing', [BorrowingController::class, 'index'])->name('borrowing.index');
    Route::get('/borrowing/create', [BorrowingController::class, 'create'])->name('borrowing.create');
    Route::post('/borrowing', [BorrowingController::class, 'store'])->name('borrowing.store');
    Route::post('/borrowing/{id}/approve', [BorrowingController::class, 'approve'])->whereNumber('id')->name('borrowing.approve');
    Route::post('/borrowing/{id}/reject', [BorrowingController::class, 'reject'])->whereNumber('id')->name('borrowing.reject');
    Route::post('/borrowing/{id}/cancel', [BorrowingController::class, 'cancel'])->whereNumber('id')->name('borrowing.cancel');
    Route::get('/borrowing/{id}/handover', [BorrowingController::class, 'handoverForm'])->whereNumber('id')->name('borrowing.handover.create');
    Route::post('/borrowing/{id}/handover', [BorrowingController::class, 'handover'])->whereNumber('id')->name('borrowing.handover.store');
    Route::get('/borrowing/{id}/return', [BorrowingController::class, 'returnForm'])->whereNumber('id')->name('borrowing.return.create');
    Route::post('/borrowing/{id}/return', [BorrowingController::class, 'requestReturn'])->whereNumber('id')->name('borrowing.return.store');
    Route::get('/borrowing/{id}/return/receive', [BorrowingController::class, 'receiveReturnForm'])->whereNumber('id')->name('borrowing.return.receive.create');
    Route::post('/borrowing/{id}/return/receive', [BorrowingController::class, 'confirmReturn'])->whereNumber('id')->name('borrowing.return.receive.store');
    Route::get('/borrowing/{id}', [BorrowingController::class, 'show'])->whereNumber('id')->name('borrowing.show');
    Route::get('/history', [HistoryReportController::class, 'index'])->name('history.index');
    Route::get('/history/export', [HistoryReportController::class, 'export'])->name('history.export');
    Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
    Route::get('/maintenance/reports/create', [MaintenanceController::class, 'createDamageReport'])->name('maintenance.reports.create');
    Route::post('/maintenance/reports', [MaintenanceController::class, 'storeDamageReport'])->name('maintenance.reports.store');
    Route::get('/maintenance/jobs', [MaintenanceController::class, 'maintenanceJobs'])->name('maintenance.jobs.index');
    Route::get('/maintenance/reports/{reportId}/jobs/create', [MaintenanceController::class, 'createMaintenanceJob'])->whereNumber('reportId')->name('maintenance.jobs.create');
    Route::post('/maintenance/reports/{reportId}/jobs', [MaintenanceController::class, 'storeMaintenanceJob'])->whereNumber('reportId')->name('maintenance.jobs.store');
    Route::post('/maintenance/jobs/{id}/start', [MaintenanceController::class, 'startMaintenanceJob'])->whereNumber('id')->name('maintenance.jobs.start');
    Route::post('/maintenance/jobs/{id}/progress', [MaintenanceController::class, 'updateMaintenanceProgress'])->whereNumber('id')->name('maintenance.jobs.progress');
    Route::post('/maintenance/jobs/{id}/accept', [MaintenanceController::class, 'acceptMaintenanceJob'])->whereNumber('id')->name('maintenance.jobs.accept');
    Route::get('/maintenance/jobs/{id}', [MaintenanceController::class, 'showMaintenanceJob'])->whereNumber('id')->name('maintenance.jobs.show');
    Route::get('/maintenance/reports/{id}', [MaintenanceController::class, 'showDamageReport'])->whereNumber('id')->name('maintenance.reports.show');
    Route::get('/maintenance/loss-cases', [MaintenanceController::class, 'lossCases'])->name('maintenance.loss-cases.index');
    Route::get('/maintenance/loss-cases/{id}', [MaintenanceController::class, 'showLossCase'])->whereNumber('id')->name('maintenance.loss-cases.show');
    Route::post('/maintenance/loss-cases/{id}/resolve', [MaintenanceController::class, 'resolveLossCase'])->whereNumber('id')->name('maintenance.loss-cases.resolve');

    Route::get('/equipment', [EquipmentController::class, 'index']);
    Route::get('/equipment/create', [EquipmentController::class, 'create']);
    Route::post('/equipment', [EquipmentController::class, 'store']);
    Route::get('/equipment/{id}', [EquipmentController::class, 'show'])->whereNumber('id');
    Route::get('/equipment/{id}/edit', [EquipmentController::class, 'edit'])->whereNumber('id');
    Route::patch('/equipment/{id}', [EquipmentController::class, 'update'])->whereNumber('id');
    Route::post('/equipment/{id}/receipts', [StockMovementController::class, 'receipt'])->whereNumber('id');
    Route::post('/equipment/{id}/transfers', [StockMovementController::class, 'transfer'])->whereNumber('id');

    Route::get('/qr', [InventoryController::class, 'lookup']);
    Route::redirect('/inventory', '/inventory-sessions');
    Route::get('/inventory-sessions', [InventoryController::class, 'index']);
    Route::post('/inventory-sessions', [InventoryController::class, 'store']);
    Route::get('/inventory-sessions/{id}', [InventoryController::class, 'show'])->whereNumber('id');
    Route::patch('/inventory-sessions/{id}/items/{itemId}', [InventoryController::class, 'updateItem'])->whereNumber(['id', 'itemId']);
    Route::post('/inventory-sessions/{id}/close', [InventoryController::class, 'close'])->whereNumber('id');
});
