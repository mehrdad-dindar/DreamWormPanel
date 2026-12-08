<?php

use App\Http\Controllers\BaleWebhookController;
use App\Http\Controllers\BankSmsWebhookController;
use App\Http\Controllers\BugReportController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\VerifyBaleWebhookSecret;
use App\Http\Middleware\VerifyBankSmsSecret;
use App\Http\Middleware\VerifyTelegramWebhookSecret;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('telegram/webhook', TelegramWebhookController::class)
        ->middleware(VerifyTelegramWebhookSecret::class)
        ->name('telegram.webhook');

    Route::post('bale/webhook/{secret}', BaleWebhookController::class)
        ->middleware(VerifyBaleWebhookSecret::class)
        ->name('bale.webhook');

    Route::post('bank-sms/webhook', BankSmsWebhookController::class)
        ->middleware([VerifyBankSmsSecret::class, 'throttle:60,1'])
        ->name('bank-sms.webhook');

    Route::prefix('users')->group(function () {
        Route::resource('users', UserController::class);
        Route::prefix('webhooks')->group(function () {
            Route::post('store', [UserController::class, 'storeWebhooks']);
        });
    });
    Route::prefix('products')->group(function () {
        Route::resource('products', ProductController::class);
        Route::prefix('webhook')->group(function () {
            Route::post('update', [ProductController::class, 'updateWebhooks']);
        });
    });
    Route::prefix('orders')->group(function () {
        Route::resource('orders', OrderController::class);
        Route::prefix('webhook')->group(function () {
            Route::post('store', [OrderController::class, 'storeWebhooks']);
        });
    });
    Route::post('reportBug', [BugReportController::class, 'store'])->name('reportBug');
});
