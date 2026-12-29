<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\DocumentTypeController;
use App\Http\Controllers\OperatorController;
use App\Http\Controllers\VoucherController;
use App\Models\DocumentType;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\CheckPort;

Route::middleware(['locale'])->group(function () {
    Route::get('/', [VoucherController::class, 'showForm'])->middleware(\App\Http\Middleware\EnsureCheckoutOpen::class)->name('voucher.form');

    Route::view('/contact', 'contact')->name('contact');
    Route::view('/terms-of-service', 'terms')->name('terms');
    Route::view('/privacy-policy', 'policy')->name('privacy');


    Route::post('/purchase', [VoucherController::class, 'purchase'])->middleware(\App\Http\Middleware\EnsureCheckoutOpen::class)->name('voucher.purchase');
    Route::post('/payment/initiate', [VoucherController::class, 'initiatePayment'])->middleware(\App\Http\Middleware\EnsureCheckoutOpen::class)->name('payment.initiate');
    Route::get('/voucher/result', [VoucherController::class, 'result'])->name('voucher.result');
    Route::get('/payment/response', [VoucherController::class, 'handleResponse'])->name('payment.response');
    Route::get('/payment/success', [VoucherController::class, 'handleSuccess'])->name('payment.success');
    Route::get('/payment/fail', [VoucherController::class, 'handleFail'])->name('payment.fail');
    Route::get('/voucher/download', [VoucherController::class, 'downloadVoucher'])->name('voucher.download');
    Route::get('/payment/success', [VoucherController::class, 'paymentSuccess'])->name('payment.success');
});

