<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminLoginController;
use App\Http\Controllers\DocumentTypeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\OperatorController;
use App\Http\Controllers\VoucherRefundController;
use Illuminate\Support\Facades\Route;

// Admin-only routes
Route::middleware(['checkPort', 'auth:admin', 'admin'])->prefix('admin')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('admin.dashboard');
    Route::get('/vouchers/search', [AdminController::class, 'searchVouchers'])->name('admin.searchVouchers');
    Route::post('/upload', [AdminController::class, 'upload'])->name('admin.upload');
    Route::post('/voucher/{id}/resend-email', [AdminController::class, 'resendEmail'])->name('admin.resendEmail');
    Route::post('/voucher/{id}/removeScan', [AdminController::class, 'removeScan'])->name('admin.removeScan');
    Route::get('/purchase/{id}/refunds', [VoucherRefundController::class, 'show'])->name('admin.refunds.show');
    Route::post('/purchase/{id}/refunds', [VoucherRefundController::class, 'store'])->name('admin.refunds.store');
    Route::post('/payments/order-status', [AdminController::class, 'manualOrderStatus'])->name('admin.payments.order-status');
    Route::get('/reports/export', [AdminController::class, 'export'])->name('admin.reports.export');
    Route::get('/statistics', [AdminController::class, 'statistics'])->name('admin.statistics');
    Route::get('/statistics/export', [AdminController::class, 'exportStatisticsReport'])->name('admin.statistics.export');
    Route::get('/transactions', [AdminController::class, 'transactions'])->name('admin.transactions');
    Route::prefix('documents')->group(function () {
        Route::get('/', [DocumentTypeController::class, 'index'])->name('documents.index');
        Route::get('/create', [DocumentTypeController::class, 'create'])->name('documents.create');
        Route::post('/', [DocumentTypeController::class, 'store'])->name('documents.store');
        Route::get('/{id}/edit', [DocumentTypeController::class, 'edit'])->name('documents.edit');
        Route::put('/{id}', [DocumentTypeController::class, 'update'])->name('documents.update');
        Route::delete('/{id}', [DocumentTypeController::class, 'destroy'])->name('documents.destroy');
        Route::put('/toggle/{documentType}', [DocumentTypeController::class, 'toggle'])->name('documents.toggle');
    });
});

// Admins & Operators both can access
Route::middleware(['checkPort', 'auth:admin,web'])->prefix('operator')->group(function () {
    Route::get('/generate-pdf/{id}', [OperatorController::class, 'generatePDF'])->name('operator.generatePDF');
    Route::get('/panel', [OperatorController::class, 'index'])->name('operator.panel');
    Route::post('/verify', [OperatorController::class, 'verify'])->name('operator.verify');
    Route::post('/verify-special', [OperatorController::class, 'verifySpecial'])->name('operator.verifySpecial');
    Route::get('/search', [OperatorController::class, 'search'])->name('operator.search');
    Route::get('/print/{scan}', [OperatorController::class, 'printVoucher'])->name('operator.printVoucher');
});

Route::middleware('checkPort')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::prefix('admin')->group(function () {
        Route::get('/login', [AdminLoginController::class, 'showLoginForm'])->name('admin.login');
        Route::post('/login', [AdminLoginController::class, 'login']);
        Route::post('/logout', [AdminLoginController::class, 'logout'])->name('admin.logout');
    });
});
