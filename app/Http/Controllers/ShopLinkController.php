<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Support\GoogleMapsLink;
use App\Support\GoogleMapsLinkException;
use App\Support\ShopDetailsText;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The paste box on the Add-shop form. It takes a Google Maps link, or text
 * copied from a post or message with the shop's details, or both, and returns
 * what they say about the shop for the form to fill in.
 */
class ShopLinkController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['text' => ['required', 'string', 'max:5000']]);
        $text = $request->input('text');

        $details = ShopDetailsText::parse($text);
        // The link to keep with the shop: the Google one, or else the first link pasted.
        $link = GoogleMapsLink::findGoogleUrl($text) ?? GoogleMapsLink::findUrl($text);
        $google = null;
        $note = null;

        if ($url = GoogleMapsLink::findGoogleUrl($text)) {
            try {
                $google = GoogleMapsLink::parse(GoogleMapsLink::resolve($url));
            } catch (GoogleMapsLinkException $e) {
                $note = $e->getMessage();
            } catch (ConnectionException) {
                $note = 'Couldn’t open that link right now. Please try again in a moment.';
            }

            if ($google !== null && $google['lat'] !== null && ! Shop::inMalaysia($google['lat'], $google['lng'])) {
                return $this->problem('That place isn’t in Malaysia.');
            }

            // "Wong Ah Wah https://maps.app.goo.gl/…" (how the Google Maps app shares): the
            // line with the link is the shop's name, not a description.
            if ($details['name'] === null && $details['address'] === null && $details['description'] !== null
                && ! str_contains($details['description'], "\n") && mb_strlen($details['description']) <= 100) {
                $details['name'] = $details['description'];
                $details['description'] = null;
            }
        }

        $found = $google !== null && ($google['lat'] !== null || $google['query'] !== null);
        $textHasDetails = $details['name'] !== null || $details['address'] !== null;
        if (! $found && ! $textHasDetails) {
            return $this->problem(match (true) {
                $note !== null => $note,
                $google !== null => 'That link doesn’t say where the shop is. Open the shop itself in Google Maps, tap Share and copy the link again.',
                $details['description'] === null && preg_match('~^\s*https?://\S+\s*$~i', $text) === 1
                    => 'Only Google Maps links can be read. For a post on another app, copy the post’s text and paste that here instead.',
                $details['description'] === null => 'Couldn’t find a shop’s details in that. Paste a Google Maps link, or text with the shop’s name and address.',
                default => null,
            } ?? 'Couldn’t find the shop’s name or address in that text. Fill them in below, or paste text with a line like “📍 Address: …”.');
        }

        $place = [
            'name' => $google['name'] ?? $details['name'],
            'address' => $details['address'] ?? $google['address'] ?? null,
            'lat' => $google['lat'] ?? null,
            'lng' => $google['lng'] ?? null,
            'query' => $google['query'] ?? null,
            'state' => $details['state'],
            'area' => $details['area'],
            'description' => $details['description'],
            'hours' => $details['hours'],
            'link' => $link !== null && mb_strlen($link) <= 2048 ? $link : null,
            'note' => match (true) {
                $note !== null => $note.' The details come from the text instead.',
                $google !== null && $google['lat'] === null && $google['query'] !== null
                    => 'This link gives the shop’s name but not its exact position. For an exact pin, open the shop in the Google Maps app, tap Share and paste that link (it starts with maps.app.goo.gl).',
                default => null,
            },
        ];

        // Warn early if this shop is already on the map (saving would be refused anyway).
        $duplicate = $place['lat'] !== null && $place['name'] !== null
            ? Shop::findDuplicate($place['name'], $place['lat'], $place['lng'])
            : null;

        return response()->json($place + ['duplicate' => $duplicate?->name]);
    }

    private function problem(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }
}
