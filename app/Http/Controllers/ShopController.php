<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShopRequest;
use App\Models\Shop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShopController extends Controller
{
    /**
     * Dashboard: every food shop, newest first.
     */
    public function index(Request $request): View
    {
        $shops = Shop::with('user')->latest()->get();

        return view('dashboard', [
            'shops' => $shops,
            'myCount' => $shops->where('user_id', $request->user()->id)->count(),
        ]);
    }

    /**
     * Map of Malaysia with every shop pinned.
     */
    public function map(Request $request): View
    {
        $shops = Shop::with('user')->get()->map(fn (Shop $shop) => [
            'id' => $shop->id,
            'name' => $shop->name,
            'description' => $shop->description,
            'address' => $shop->address,
            'lat' => $shop->latitude,
            'lng' => $shop->longitude,
            'by' => $shop->user->name,
            'editUrl' => $request->user()->can('update', $shop) ? route('shops.edit', $shop) : null,
        ]);

        return view('shops.map', [
            'shops' => $shops,
            'focus' => $request->integer('shop') ?: null,
        ]);
    }

    public function create(Request $request): View
    {
        $shop = new Shop;

        // Clicking "Add a shop here" on the map sends the clicked point along.
        if (Shop::inMalaysia($request->query('lat'), $request->query('lng'))) {
            $shop->latitude = (float) $request->query('lat');
            $shop->longitude = (float) $request->query('lng');
        }

        return view('shops.create', ['shop' => $shop]);
    }

    public function store(ShopRequest $request): RedirectResponse
    {
        $shop = $request->user()->shops()->create($request->validated());

        return redirect()->route('dashboard')->with('status', "Added {$shop->name}.");
    }

    public function edit(Shop $shop): View
    {
        Gate::authorize('update', $shop);

        return view('shops.edit', ['shop' => $shop]);
    }

    public function update(ShopRequest $request, Shop $shop): RedirectResponse
    {
        Gate::authorize('update', $shop);

        $shop->update($request->validated());

        return redirect()->route('dashboard')->with('status', "Saved {$shop->name}.");
    }

    public function destroy(Shop $shop): RedirectResponse
    {
        Gate::authorize('delete', $shop);

        $shop->delete();

        return redirect()->route('dashboard')->with('status', "Deleted {$shop->name}.");
    }
}
