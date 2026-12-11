<?php

namespace App\Models;

use Database\Factories\WishlistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * A wishlist folder: one user's private, named list of shops.
 */
#[Fillable(['name'])]
class Wishlist extends Model
{
    /** @use HasFactory<WishlistFactory> */
    use HasFactory;

    /** How many folders one person can have. */
    public const MAX_PER_USER = 50;

    /** How many shops one folder can hold. */
    public const MAX_SHOPS = 500;

    protected static function booted(): void
    {
        // name_key: the name in lower case, compared exactly, so names differ
        // by emoji and accents but not by capitals (see the name_key migration).
        static::saving(function (Wishlist $folder) {
            $folder->name_key = self::key($folder->name);
        });
    }

    /** How a folder name is compared with others. */
    public static function key(string $name): string
    {
        return mb_strtolower($name);
    }

    /**
     * Folders with this name, ignoring capitals.
     *
     * @param  Builder<Wishlist>  $query
     */
    public function scopeNamed(Builder $query, string $name): void
    {
        $query->where('name_key', self::key($name));
    }

    /**
     * Put shops in folders. Pairs that are already there are skipped, also when
     * two saves of the same shop happen at the same moment.
     *
     * @param  iterable<int>  $folderIds
     * @param  iterable<int>  $shopIds
     */
    public static function attach(iterable $folderIds, iterable $shopIds): void
    {
        $now = now();
        $rows = [];
        foreach ($folderIds as $folderId) {
            foreach ($shopIds as $shopId) {
                $rows[] = ['wishlist_id' => $folderId, 'shop_id' => $shopId, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        if ($rows !== []) {
            DB::table('shop_wishlist')->insertOrIgnore($rows);
        }
    }

    /**
     * The names of each folder's most recently saved shops, for previews.
     * (Written out with ROW_NUMBER() because Eloquent's eager-load limit
     * takes an old MySQL 5.7 path on TiDB, whose version string reads
     * "8.0.11-TiDB-…", and TiDB returns those rows in the wrong order.)
     *
     * @param  list<int>  $ids
     * @return array<int, list<string>>
     */
    public static function newestShopNames(array $ids, int $limit = 3): array
    {
        if ($ids === []) {
            return [];
        }

        $ranked = DB::table('shop_wishlist')
            ->join('shops', 'shops.id', '=', 'shop_wishlist.shop_id')
            ->whereIn('shop_wishlist.wishlist_id', $ids)
            ->select('shop_wishlist.wishlist_id', 'shops.name')
            ->selectRaw('row_number() over (partition by shop_wishlist.wishlist_id order by shop_wishlist.created_at desc, shop_wishlist.shop_id desc) as position');

        return DB::query()->fromSub($ranked, 'ranked')
            ->where('position', '<=', $limit)
            ->orderBy('wishlist_id')
            ->orderBy('position')
            ->get()
            ->groupBy('wishlist_id')
            ->map(fn ($rows) => $rows->pluck('name')->all())
            ->all();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The shops in this folder, most recently saved first.
     *
     * @return BelongsToMany<Shop, $this>
     */
    public function shops(): BelongsToMany
    {
        return $this->belongsToMany(Shop::class)->withTimestamps()
            ->orderByPivot('created_at', 'desc')
            ->orderByPivot('shop_id', 'desc'); // shops added together keep one order
    }
}
