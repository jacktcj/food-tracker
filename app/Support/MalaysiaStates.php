<?php

namespace App\Support;

/**
 * Which state a point is in, from the state borders the Map page draws
 * (public/data/malaysia-states.geojson: Natural Earth 1:10m, simplified).
 */
final class MalaysiaStates
{
    /** @var array<string, list<list<list<array{0: float, 1: float}>>>>|null name => polygons => rings => [lng, lat] */
    private static ?array $states = null;

    /**
     * The state the point is in, or null (e.g. just off a coast the borders generalise).
     */
    public static function at(float $lat, float $lng): ?string
    {
        foreach (self::states() as $name => $polygons) {
            foreach ($polygons as $rings) {
                if (self::inRing($rings[0], $lat, $lng) && ! self::inAnyHole($rings, $lat, $lng)) {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * Roughly how far (km) the point is from the state: 0 inside it.
     */
    public static function distanceKm(string $state, float $lat, float $lng): float
    {
        $polygons = self::states()[$state] ?? null;
        if ($polygons === null) {
            return INF;
        }
        if (self::at($lat, $lng) === $state) {
            return 0.0;
        }

        // Equirectangular: fine at this scale and latitude.
        $kx = 111.32 * cos(deg2rad($lat));
        $ky = 110.57;
        $best = INF;
        foreach ($polygons as $rings) {
            foreach ($rings as $ring) {
                for ($i = 1, $n = count($ring); $i < $n; $i++) {
                    $best = min($best, self::segmentDistance(
                        [($lng - $ring[$i - 1][0]) * $kx, ($lat - $ring[$i - 1][1]) * $ky],
                        [($ring[$i][0] - $ring[$i - 1][0]) * $kx, ($ring[$i][1] - $ring[$i - 1][1]) * $ky],
                    ));
                }
            }
        }

        return $best;
    }

    /** Distance from point p to the segment from the origin to d. */
    private static function segmentDistance(array $p, array $d): float
    {
        $length = $d[0] ** 2 + $d[1] ** 2;
        $t = $length > 0 ? max(0, min(1, ($p[0] * $d[0] + $p[1] * $d[1]) / $length)) : 0;

        return hypot($p[0] - $t * $d[0], $p[1] - $t * $d[1]);
    }

    private static function inAnyHole(array $rings, float $lat, float $lng): bool
    {
        foreach (array_slice($rings, 1) as $hole) {
            if (self::inRing($hole, $lat, $lng)) {
                return true;
            }
        }

        return false;
    }

    private static function inRing(array $ring, float $lat, float $lng): bool
    {
        $inside = false;
        for ($i = 0, $j = count($ring) - 1, $n = count($ring); $i < $n; $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private static function states(): array
    {
        if (self::$states === null) {
            $collection = json_decode(file_get_contents(public_path('data/malaysia-states.geojson')), true);
            self::$states = [];
            foreach ($collection['features'] as $feature) {
                self::$states[$feature['properties']['name']] = $feature['geometry']['coordinates'];
            }
        }

        return self::$states;
    }
}
