<?php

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

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [ShopController::class, 'index'])->name('dashboard');
    Route::get('/map', [ShopController::class, 'map'])->name('map');
    Route::post('/shops/link', ShopLinkController::class)
        ->middleware('throttle:20,1')
        ->name('shops.link');
    Route::resource('shops', ShopController::class)
        ->except(['index', 'show'])
        // The shop was deleted (e.g. Delete pressed twice, or an old Edit page).
        ->missing(fn () => redirect()->route('dashboard')->with('error', 'That shop no longer exists. It may have been deleted.'));

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
