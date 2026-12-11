<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopLinkController;
use App\Http\Controllers\ShopSaveController;
use App\Http\Controllers\WishlistController;
use App\Models\Shop;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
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
    // Each rate limit has its own name (the third value), so one doesn't use up another's.
    Route::post('/shops/link', ShopLinkController::class)
        ->middleware('throttle:20,1,shop-link')
        ->name('shops.link');
    Route::resource('shops', ShopController::class)
        ->except(['index'])
        // The shop was deleted (e.g. Delete pressed twice, or an old Edit page).
        ->missing(fn () => redirect()->route('dashboard')->with('error', 'That shop no longer exists. It may have been deleted.'));

    // Wishlist folders (private to each person) and saving shops into them.
    // A folder or shop that was deleted (in another tab, or by the shop's owner):
    // say so instead of showing an error page.
    $gone = function (Request $request, ModelNotFoundException $e) {
        $shop = $e->getModel() === Shop::class;
        $message = 'That '.($shop ? 'shop' : 'folder').' no longer exists. It may have been deleted.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 404);
        }
        if ($shop) {
            return ($request->isMethod('GET') ? redirect()->route('dashboard') : back())->with('error', $message);
        }

        return redirect()->route('wishlists.index')->with('error', $message);
    };
    Route::pattern('wishlist', '[0-9]+');
    Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlists.index');
    Route::get('/wishlist/saved', [WishlistController::class, 'saved'])->name('wishlists.saved');
    Route::get('/wishlist/{wishlist}', [WishlistController::class, 'show'])->name('wishlists.show')->missing($gone);
    Route::get('/wishlist/{wishlist}/add', [WishlistController::class, 'pick'])->name('wishlists.add')->missing($gone);
    Route::get('/shops/{shop}/save', [ShopSaveController::class, 'edit'])->name('shops.save')->missing($gone);
    Route::middleware('throttle:60,1,wishlist')->group(function () use ($gone) {
        Route::post('/wishlist', [WishlistController::class, 'store'])->name('wishlists.store');
        Route::put('/wishlist/{wishlist}', [WishlistController::class, 'update'])->name('wishlists.update')->missing($gone);
        Route::delete('/wishlist/{wishlist}', [WishlistController::class, 'destroy'])->name('wishlists.destroy')->missing($gone);
        Route::put('/wishlist/{wishlist}/shops', [WishlistController::class, 'updateShops'])->name('wishlists.shops.update')->missing($gone);
        Route::delete('/wishlist/{wishlist}/shops/{shop}', [WishlistController::class, 'removeShop'])->name('wishlists.shops.destroy')->missing($gone);
        Route::put('/shops/{shop}/save', [ShopSaveController::class, 'update'])->name('shops.save.update')->missing($gone);
    });

    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])
        ->middleware('throttle:6,1,password') // no guessing the current password
        ->name('account.password');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
