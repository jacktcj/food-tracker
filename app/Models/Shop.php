<?php

namespace App\Models;

use App\Support\GoogleMapsLink;
use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'description', 'opening_hours', 'address', 'state', 'area', 'link', 'latitude', 'longitude'])]
class Shop extends Model
{
    /** @use HasFactory<ShopFactory> */
    use HasFactory;

    /**
     * A box around Malaysia (Peninsular, Sabah and Sarawak). Pins must fall inside it.
     */
    public const BOUNDS = [
        'south' => 0.8,
        'west' => 99.5,
        'north' => 7.5,
        'east' => 119.5,
    ];

    /**
     * Malaysia's states and federal territories, keyed by their ISO 3166-2 code,
     * which OpenStreetMap includes with every address.
     */
    public const STATES = [
        'MY-01' => 'Johor',
        'MY-02' => 'Kedah',
        'MY-03' => 'Kelantan',
        'MY-04' => 'Melaka',
        'MY-05' => 'Negeri Sembilan',
        'MY-06' => 'Pahang',
        'MY-07' => 'Penang',
        'MY-08' => 'Perak',
        'MY-09' => 'Perlis',
        'MY-10' => 'Selangor',
        'MY-11' => 'Terengganu',
        'MY-12' => 'Sabah',
        'MY-13' => 'Sarawak',
        'MY-14' => 'Kuala Lumpur',
        'MY-15' => 'Labuan',
        'MY-16' => 'Putrajaya',
    ];

    /**
     * Other names a state goes by (lower case), for addresses without the code.
     */
    public const STATE_ALIASES = [
        'malacca' => 'Melaka',
        'pulau pinang' => 'Penang',
        'negri sembilan' => 'Negeri Sembilan',
    ];

    /**
     * OpenStreetMap address parts to use as the area, best first. For example
     * Bukit Bintang (suburb), Puchong (town), KLCC (quarter), Kuching (city).
     */
    public const AREA_FIELDS = ['suburb', 'town', 'quarter', 'city_district', 'village', 'city', 'municipality', 'district', 'county'];

    /**
     * Council wording to drop from area names: "Kajang Municipal Council" and
     * "Majlis Perbandaran Kajang" both become "Kajang". (Also used in the browser.)
     */
    public const COUNCIL_PATTERN = '^majlis (bandaraya|perbandaran|daerah) | (city|municipal|district) council$';

    /**
     * Two shops with the same name closer than this (in metres) count as the same shop.
     */
    public const DUPLICATE_RADIUS = 50;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    /**
     * Whether a point falls inside Malaysia's bounding box.
     */
    public static function inMalaysia(mixed $lat, mixed $lng): bool
    {
        return is_numeric($lat) && is_numeric($lng)
            && $lat >= self::BOUNDS['south'] && $lat <= self::BOUNDS['north']
            && $lng >= self::BOUNDS['west'] && $lng <= self::BOUNDS['east'];
    }

    /**
     * A shop with the same name (ignoring case) at nearly the same spot, if there is one.
     */
    public static function findDuplicate(string $name, float $lat, float $lng, ?int $ignoreId = null): ?self
    {
        $dLat = self::DUPLICATE_RADIUS / 111_320; // metres per degree of latitude
        $dLng = $dLat / max(cos(deg2rad($lat)), 0.01);

        return self::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('longitude', [$lng - $dLng, $lng + $dLng])
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->first();
    }

    /**
     * State names in alphabetical order, for the form and filters.
     *
     * @return list<string>
     */
    public static function stateNames(): array
    {
        $names = array_values(self::STATES);
        sort($names);

        return $names;
    }

    /**
     * The state for a name such as "Wilayah Persekutuan Kuala Lumpur" or "Malacca".
     */
    public static function stateFromName(?string $name): ?string
    {
        $name = mb_strtolower(trim((string) $name));
        if ($name === '') {
            return null;
        }

        $lookup = self::STATE_ALIASES + array_combine(array_map('mb_strtolower', self::STATES), self::STATES);
        foreach ($lookup as $fragment => $state) {
            if (str_contains($name, $fragment)) {
                return $state;
            }
        }

        return null;
    }

    /**
     * State and area from an OpenStreetMap (Nominatim) address. The same rules run
     * in the browser (public/js/malaysia-map.js) to fill in the shop form.
     *
     * @param  array<string, string>  $address
     * @return array{state: ?string, area: ?string}
     */
    public static function placeFromAddress(array $address): array
    {
        $state = self::STATES[$address['ISO3166-2-lvl4'] ?? ''] ?? self::stateFromName($address['state'] ?? null);

        $area = null;
        foreach (self::AREA_FIELDS as $field) {
            $value = trim(preg_replace('/'.self::COUNCIL_PATTERN.'/i', '', trim($address[$field] ?? '')));
            if ($value !== '') {
                $area = $value;
                break;
            }
        }

        return ['state' => $state, 'area' => $area];
    }

    /**
     * Where the address opens: the shop's own Google Maps link, or else Google
     * Maps at the pin.
     */
    public function mapsUrl(): string
    {
        return $this->link !== null && GoogleMapsLink::isGoogle($this->link)
            ? $this->link
            : 'https://www.google.com/maps/search/?api=1&query='.$this->latitude.','.$this->longitude;
    }

    /** Directions in Google Maps. */
    public function directionsUrl(): string
    {
        return 'https://www.google.com/maps/dir/?api=1&destination='.$this->latitude.','.$this->longitude;
    }

    /** Directions in Waze: opens the Waze app if installed, otherwise its website. */
    public function wazeUrl(): string
    {
        return 'https://waze.com/ul?ll='.$this->latitude.','.$this->longitude.'&navigate=yes';
    }

    /**
     * The shop's link when it isn't Google Maps (e.g. a RedNote post): shown on its
     * own, since a Google Maps link is already behind the address.
     */
    public function otherLink(): ?string
    {
        return $this->link !== null && ! GoogleMapsLink::isGoogle($this->link) ? $this->link : null;
    }

    /**
     * How to show the shop's link: "Google Maps" for Google links, otherwise the
     * site's name ("rednote.com").
     */
    public function linkLabel(): ?string
    {
        if ($this->link === null) {
            return null;
        }

        $host = preg_replace('/^www\./', '', strtolower((string) parse_url($this->link, PHP_URL_HOST)));

        return GoogleMapsLink::isGoogle($this->link) ? 'Google Maps' : ($host !== '' ? $host : 'Link');
    }

    /**
     * The wishlist folders this shop has been saved in (everyone's: filter by user).
     *
     * @return BelongsToMany<Wishlist, $this>
     */
    public function wishlists(): BelongsToMany
    {
        return $this->belongsToMany(Wishlist::class)->withTimestamps();
    }

    /**
     * The user who added the shop.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
