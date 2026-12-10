<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopLinkController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);

    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

// auth.session: changing the password signs out the account's other devices.
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/dashboard', [ShopController::class, 'index'])->name('dashboard');
    Route::get('/map', [ShopController::class, 'map'])->name('map');
    Route::post('/shops/link', ShopLinkController::class)
        ->middleware('throttle:20,1')
        ->name('shops.link');
    Route::resource('shops', ShopController::class)
        ->except(['index'])
        // The shop was deleted (e.g. Delete pressed twice, or an old Edit page).
        ->missing(fn () => redirect()->route('dashboard')->with('error', 'That shop no longer exists. It may have been deleted.'));

    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])
        ->middleware('throttle:6,1') // no guessing the current password
        ->name('account.password');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
