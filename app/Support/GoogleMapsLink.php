<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Reads a shop's name and position from a Google Maps link, for example:
 *
 *   https://maps.app.goo.gl/AbC123   (a share link; it redirects to a link like the next one)
 *   https://share.google/AbC123      (shared from Google Search; leads to a search for "Name | Area")
 *   https://www.google.com/maps/place/Wong+Ah+Wah/@3.14,101.70,17z/data=...!3d3.1454762!4d101.7086234
 *   https://www.google.com/maps?q=3.1455,101.7085
 *   https://www.google.com/maps/search/?api=1&query=Restoran+Hakka
 *
 * Everything comes from the link itself. The only requests made are to expand
 * short share links, and only to Google's own addresses. Google's pages are
 * never read for content.
 */
final class GoogleMapsLink
{
    /** Google Maps addresses we accept: google.com, google.com.my, maps.google.com... */
    private const GOOGLE_HOST = '/^(?:www\.|maps\.)?google\.(?:com|[a-z]{2}|com?\.[a-z]{2})$/i';

    /** Share-link services we may request, to see where the link redirects. */
    private const SHORT_HOSTS = ['maps.app.goo.gl', 'goo.gl', 'g.co', 'share.google'];

    /** Redirect steps on google.com itself: share.google links pass through /share.google?q=… */
    private const GOOGLE_REDIRECT_PATHS = ['/share.google'];

    private const MAX_REDIRECTS = 5;

    /** The start of an address rather than a shop name: "1, Jalan Alor, ..." */
    private const ADDRESS_START = '/^(?:no\.?\s*)?\d+[a-z]?$|^(?:no\.|lot|jalan|jln\.?|lorong|lrg\.?|persiaran|lebuh|taman)\s/i';

    /**
     * The first web address in pasted text. The Google Maps app shares text like
     * "Wong Ah Wah\nhttps://maps.app.goo.gl/AbC123".
     */
    public static function findUrl(string $text): ?string
    {
        return preg_match('~https?://[^\s<>"\']+~i', $text, $m) ? rtrim($m[0], '.,);') : null;
    }

    /**
     * The first Google Maps link anywhere in the text (a post may contain other links too).
     */
    public static function findGoogleUrl(string $text): ?string
    {
        preg_match_all('~https?://[^\s<>"\']+~i', $text, $m);
        foreach ($m[0] as $url) {
            $url = rtrim($url, '.,);');
            if (self::isGoogle($url)) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Whether this is a Google Maps or Google share link (http/https only).
     */
    public static function isGoogle(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($scheme, ['http', 'https'], true)
            && (in_array($host, self::SHORT_HOSTS, true) || $host === 'consent.google.com' || preg_match(self::GOOGLE_HOST, $host) === 1);
    }

    /**
     * Expand a share link into the full Google Maps link it points to.
     *
     * @throws GoogleMapsLinkException
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public static function resolve(string $url): string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if (! self::isGoogle($url)) {
                throw new GoogleMapsLinkException('That link leads outside Google Maps, so it can’t be used.');
            }

            $host = strtolower((string) parse_url($url, PHP_URL_HOST));

            // A cookie-consent page carries the real address in "continue".
            if ($host === 'consent.google.com') {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $url = is_string($query['continue'] ?? null) ? $query['continue'] : '';

                continue;
            }

            // A full Google link: read it as it is.
            $path = (string) parse_url($url, PHP_URL_PATH);
            if (! in_array($host, self::SHORT_HOSTS, true) && ! in_array($path, self::GOOGLE_REDIRECT_PATHS, true)) {
                return $url;
            }

            $response = Http::withoutRedirecting()
                ->withUserAgent('Mozilla/5.0 (compatible; laravel-link-reader/1.0)')
                ->timeout(8)
                ->get($url);

            if ($response->redirect() && $response->header('Location')) {
                $url = self::absolute($response->header('Location'), $url);

                continue;
            }

            if ($response->failed()) {
                throw new GoogleMapsLinkException('That link doesn’t work. Copy it again from Google Maps and paste it here.');
            }

            // Some share pages send the browser on with a script: take the Maps link
            // written in that page. (Only share-link pages are read, never Maps pages.)
            if (preg_match('~https?://(?:www\.|maps\.)?google\.[a-z.]+/maps[^\s"\'<>\\\\]*~i', $response->body(), $m)) {
                $url = html_entity_decode($m[0]);

                continue;
            }

            throw new GoogleMapsLinkException('That link doesn’t lead to a place in Google Maps.');
        }

        throw new GoogleMapsLinkException('That link redirects too many times.');
    }

    /**
     * Name, address, position and search text from a full Google Maps link.
     * Missing parts are null. "query" is text to look up on the map when the
     * link has no exact position.
     *
     * @return array{name: ?string, address: ?string, lat: ?float, lng: ?float, query: ?string}
     */
    public static function parse(string $url): array
    {
        $place = ['name' => null, 'address' => null, 'lat' => null, 'lng' => null, 'query' => null];

        $path = rawurldecode(str_replace('+', ' ', (string) parse_url($url, PHP_URL_PATH)));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        // 1. The place's own position, in the data part: ...!3d3.1454762!4d101.7086234
        if (preg_match_all('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $url, $m)) {
            [$place['lat'], $place['lng']] = [(float) end($m[1]), (float) end($m[2])];
        }

        // 2. Text: /maps/place/<name, address>/, /maps/search/<text>/, ?q=, ?query=
        $text = null;
        $kind = null;
        if (preg_match('~/maps/(place|search)/([^/@][^/]*)~', $path, $m)) {
            [$kind, $text] = [$m[1], $m[2]];
        }
        foreach (['q', 'query', 'destination', 'daddr'] as $key) {
            if ($text === null && is_string($params[$key] ?? null)) {
                $text = $params[$key];
            }
        }
        $text = trim(preg_replace('/\s+/', ' ', (string) $text));

        if ($text !== '') {
            if ($coords = self::coordinates($text)) {
                $place['lat'] ??= $coords[0];
                $place['lng'] ??= $coords[1];
            } elseif (str_contains($text, ' | ')) {
                // Google Search shares a place as "怡鄉 Yee Siang Kopitiam | Puchong": name | area.
                [$name, $area] = array_map('trim', explode(' | ', $text, 2));
                $place['name'] = mb_substr($name, 0, 100);
                $place['query'] = $area !== '' ? $name.', '.$area : $name;
            } else {
                $place['query'] = $text;
                [$first, $rest] = array_pad(array_map('trim', explode(',', $text, 2)), 2, '');
                if (preg_match(self::ADDRESS_START, $first)) {
                    $place['address'] = $text;
                } else {
                    $place['name'] = mb_substr($first, 0, 100);
                    $place['address'] = $rest !== '' ? $rest : null;
                }
            }
        }

        // 3. Where the map is centred (/@3.1455,101.7085,17z), or ?ll= / ?center=.
        // For a place link the map is centred on the place; for a search it's just
        // where the map was, so the search text is looked up instead.
        if ($place['lat'] === null && $kind !== 'search') {
            $centre = preg_match('~/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)~', $path, $m)
                ? [(float) $m[1], (float) $m[2]]
                : self::coordinates((string) ($params['ll'] ?? $params['center'] ?? ''));
            if ($centre && ($place['query'] === null || $kind === 'place')) {
                [$place['lat'], $place['lng']] = $centre;
            }
        }

        if ($place['address'] !== null) {
            $place['address'] = mb_substr($place['address'], 0, 255);
        }

        return $place;
    }

    /**
     * [lat, lng] from text like "3.1455,101.7085" or "3.1455, 101.7085".
     *
     * @return array{0: float, 1: float}|null
     */
    private static function coordinates(string $text): ?array
    {
        return preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $text, $m)
            ? [(float) $m[1], (float) $m[2]]
            : null;
    }

    private static function absolute(string $location, string $base): string
    {
        if (preg_match('~^https?://~i', $location)) {
            return $location;
        }

        $origin = parse_url($base, PHP_URL_SCHEME).'://'.parse_url($base, PHP_URL_HOST);

        return $origin.'/'.ltrim($location, '/');
    }
}
