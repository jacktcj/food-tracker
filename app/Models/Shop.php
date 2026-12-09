<?php

namespace App\Models;

use Database\Factories\ShopFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'description', 'address', 'latitude', 'longitude'])]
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
     * The user who added the shop.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
