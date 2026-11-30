<?php

use App\Http\Controllers\Site\PassKitController;
use App\Http\Controllers\Site\StampCardController;
use App\Http\Controllers\Site\WalletPassController;
use Illuminate\Support\Facades\Route;

/*
| Digital stamp cards (module: stamp_cards) — sign-up page, the card, its wallet passes, and Apple's PassKit
| web service (/wallet/v1, CSRF-exempt, authenticated by each pass's token).
*/
Route::middleware('module:stamp_cards')->group(function () {
    Route::get('/cards', [StampCardController::class, 'index'])->name('stamp-cards.index');
    Route::get('/cards/{program}/join', [StampCardController::class, 'join'])->middleware(['auth:client', 'client.tenant', 'throttle:20,1'])
        ->whereNumber('program')->name('stamp-cards.join');
    Route::get('/cards/{program}/logo.png', [WalletPassController::class, 'logo'])->whereNumber('program')->middleware('throttle:120,1')->name('stamp-cards.logo');

    Route::middleware('throttle:60,1')->where(['card' => '[A-Za-z0-9]{40}'])->group(function () {
        Route::get('/card/{card}', [StampCardController::class, 'show'])->name('stamp-cards.show');
        Route::get('/card/{card}/v', [StampCardController::class, 'version'])->name('stamp-cards.version');
        Route::get('/card/{card}/apple.pkpass', [WalletPassController::class, 'apple'])->middleware('throttle:10,1')->name('stamp-cards.apple');
        Route::get('/card/{card}/google', [WalletPassController::class, 'google'])->middleware('throttle:10,1')->name('stamp-cards.google');
        Route::get('/card/{card}/strip.png', [WalletPassController::class, 'strip'])->name('stamp-cards.strip');
    });

    Route::prefix('wallet/v1')->middleware('throttle:120,1')->where(['device' => '[A-Za-z0-9]{1,128}', 'passType' => '[A-Za-z0-9.\-]{1,128}', 'serial' => '[A-Za-z0-9\-]{1,64}'])->group(function () {
        Route::post('devices/{device}/registrations/{passType}/{serial}', [PassKitController::class, 'register'])->name('passkit.register');
        Route::delete('devices/{device}/registrations/{passType}/{serial}', [PassKitController::class, 'unregister'])->name('passkit.unregister');
        Route::get('devices/{device}/registrations/{passType}', [PassKitController::class, 'serials'])->name('passkit.serials');
        Route::get('passes/{passType}/{serial}', [PassKitController::class, 'pass'])->name('passkit.pass');
        Route::post('log', [PassKitController::class, 'log'])->name('passkit.log');
    });
});
