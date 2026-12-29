<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\BktS2sController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')
    ->middleware(['checkPort:bkt', 'bkt.s2s'])
    ->group(function () {
        Route::get('/coupons', [BktS2sController::class, 'coupons']);
        Route::post('/orders/reserve', [BktS2sController::class, 'reserve']);
        Route::post('/orders/confirm', [BktS2sController::class, 'confirm']);
        Route::get('/orders/status', [BktS2sController::class, 'status']);
    });
