<?php

namespace App\Support;

use App\Http\Controllers\WishlistController;
use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * What each shop's map pin and pop-up show (public/js/malaysia-map.js), for
 * the Map page and a wishlist folder's map.
 */
final class ShopPins
{
    /**
     * @param  iterable<Shop>  $shops  with their user loaded
     * @return Collection<int, array<string, mixed>>
     */
    public static function for(iterable $shops, Request $request): Collection
    {
        $saved = WishlistController::savedShopIds($request);

        return collect($shops)->map(fn (Shop $shop) => [
            'id' => $shop->id,
            'name' => $shop->name,
            'description' => $shop->description,
            'hours' => $shop->opening_hours,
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
        ])->values();
    }
}
