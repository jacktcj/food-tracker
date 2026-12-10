<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShopRequest;
use App\Models\Shop;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ShopController extends Controller
{
    /**
     * Dashboard: every food shop, grouped by state and then area.
     */
    public function index(Request $request): View
    {
        $shops = Shop::with('user')->orderBy('name')->get();

        return view('dashboard', [
            'shops' => $shops,
            'groups' => $this->groupByPlace($shops),
            'myCount' => $shops->where('user_id', $request->user()->id)->count(),
            'savedShopIds' => WishlistController::savedShopIds($request),
        ]);
    }

    /**
     * State -> area -> shops, each A to Z. Areas are grouped ignoring case and
     * spacing. Shops without a state or area yet come last in their list.
     *
     * @param  Collection<int, Shop>  $shops
     * @return Collection<int, array{key: string, state: string, count: int, areas: Collection}>
     */
    private function groupByPlace(Collection $shops): Collection
    {
        return $shops
            ->groupBy(fn (Shop $shop) => $shop->state ?? '')
            ->sortKeys()
            ->sortBy(fn ($inState, string $state) => $state === '' ? 1 : 0)
            ->map(fn (Collection $inState, string $state) => [
                'key' => $state === '' ? 'none' : $state,
                'state' => $state === '' ? 'Location not set' : $state,
                'count' => $inState->count(),
                'areas' => $inState
                    ->groupBy(fn (Shop $shop) => mb_strtolower(Str::squish((string) $shop->area)))
                    ->sortKeys()
                    ->sortBy(fn ($inArea, string $area) => $area === '' ? 1 : 0)
                    ->map(fn (Collection $inArea) => [
                        'area' => $this->areaLabel($inArea),
                        'shops' => $inArea,
                    ])
                    ->values(),
            ])
            ->values();
    }

    /**
     * How to write an area that people typed differently ("Bukit Bintang", "bukit
     * bintang"): the most common spelling, preferring one starting with a capital.
     *
     * @param  Collection<int, Shop>  $inArea
     */
    private function areaLabel(Collection $inArea): string
    {
        $spellings = $inArea->map(fn (Shop $shop) => Str::squish((string) $shop->area))->filter();

        if ($spellings->isEmpty()) {
            return 'Other areas';
        }

        return $spellings->countBy()
            ->map(fn (int $uses, string $spelling) => $uses * 2 + (int) (mb_strtoupper(mb_substr($spelling, 0, 1)) === mb_substr($spelling, 0, 1)))
            ->sortDesc()
            ->keys()
            ->first();
    }

    /**
     * Map of Malaysia with every shop pinned.
     */
    public function map(Request $request): View
    {
        $saved = WishlistController::savedShopIds($request);
        $shops = Shop::with('user')->get()->map(fn (Shop $shop) => [
            'id' => $shop->id,
            'name' => $shop->name,
            'description' => $shop->description,
            'address' => $shop->address,
            'state' => $shop->state,
            'area' => $shop->area,
            'lat' => $shop->latitude,
            'lng' => $shop->longitude,
            'mapsUrl' => $shop->mapsUrl(),
            'directionsUrl' => $shop->directionsUrl(),
            'wazeUrl' => $shop->wazeUrl(),
            'otherLink' => $shop->otherLink(),
            'otherLinkLabel' => $shop->otherLink() !== null ? $shop->linkLabel() : null,
            'by' => $shop->user->name,
            'editUrl' => $request->user()->can('update', $shop) ? route('shops.edit', $shop) : null,
            'detailUrl' => route('shops.show', $shop),
            'saveUrl' => route('shops.save', $shop),
            'saved' => isset($saved[$shop->id]),
        ]);

        // /map?state=Selangor zooms to that state's shops.
        $state = in_array($request->query('state'), Shop::STATES, true) ? $request->query('state') : null;

        return view('shops.map', [
            'shops' => $shops,
            'focus' => $request->integer('shop') ?: null,
            'state' => $state,
        ]);
    }

    /**
     * A shop's own page: everything about it, with its links clickable.
     */
    public function show(Request $request, Shop $shop): View
    {
        return view('shops.show', [
            'shop' => $shop->load('user'),
            'saved' => $shop->wishlists()->where('wishlists.user_id', $request->user()->id)->exists(),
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

        return view('shops.create', [
            'shop' => $shop,
            'formToken' => (string) Str::uuid(),
        ]);
    }

    /**
     * Save a new shop. The form's one-time token makes this safe to repeat: if the
     * same form arrives twice (double-click, browser resend, Back then Save), the
     * first copy creates the shop and later copies just report it as added.
     */
    public function store(ShopRequest $request): RedirectResponse
    {
        $token = $request->validated('form_token');

        if ($existing = Shop::firstWhere('form_token', $token)) {
            return $this->added($existing);
        }

        $shop = new Shop($request->safe()->except('form_token'));
        $shop->form_token = $token;
        $shop->user()->associate($request->user());

        try {
            $shop->save();
        } catch (UniqueConstraintViolationException) {
            // Two copies arrived at the same moment; the other one saved it.
            return $this->added(Shop::firstWhere('form_token', $token) ?? $shop);
        }

        return $this->added($shop);
    }

    private function added(Shop $shop): RedirectResponse
    {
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
