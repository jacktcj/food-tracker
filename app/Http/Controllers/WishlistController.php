<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\Wishlist;
use App\Support\ShopPins;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Wishlist folders: named lists of shops. Everyone can see every folder;
 * only the person who made a folder can change it (WishlistPolicy).
 */
class WishlistController extends Controller
{
    /** Everyone's folders, newest first: the same list for every user. */
    public function index(): View
    {
        $folders = Wishlist::with('user:id,name')->withCount('shops')->orderByDesc('id')->get();

        return view('wishlists.index', [
            'folders' => $folders,
            'previews' => Wishlist::newestShopNames($folders->modelKeys()),
        ]);
    }

    /** One folder: a map of its shops, then the shops. */
    public function show(Request $request, Wishlist $wishlist): View
    {
        Gate::authorize('view', $wishlist);

        $shops = $wishlist->shops()->with('user')->get();

        return view('wishlists.show', [
            'wishlist' => $wishlist->load('user'),
            'mine' => $request->user()->can('update', $wishlist),
            'shops' => $shops,
            'pins' => ShopPins::for($shops, $request),
            'savedShopIds' => self::savedShopIds($request),
        ]);
    }

    /** Create a folder, then pick its shops. */
    public function store(Request $request): RedirectResponse
    {
        self::squish($request, 'name');
        $request->validate([
            'name' => ['bail', 'required', 'string', 'max:50', self::uniqueName($request)],
        ], self::messages(), ['name' => 'folder name']);

        if ($request->user()->wishlists()->count() >= Wishlist::MAX_PER_USER) {
            throw ValidationException::withMessages(['name' => 'You can have up to '.Wishlist::MAX_PER_USER.' folders. Delete one to make room.']);
        }

        try {
            $folder = $request->user()->wishlists()->create(['name' => $request->input('name')]);
        } catch (UniqueConstraintViolationException) {
            // The same folder created twice at once (a double tap): use the one that exists.
            $folder = $request->user()->wishlists()->named($request->input('name'))->firstOrFail();
        }

        return redirect()->route('wishlists.add', $folder)
            ->with('status', "Created {$folder->name}. Tick the shops to add to it.");
    }

    /** Pick a folder's shops from all the shops, with the ones in it ticked. */
    public function pick(Wishlist $wishlist): View
    {
        Gate::authorize('update', $wishlist);

        return view('wishlists.add', [
            'wishlist' => $wishlist,
            'shops' => Shop::orderBy('name')->get(['id', 'name', 'description', 'address', 'area', 'state']),
            'inFolder' => $wishlist->shops()->pluck('shops.id')->flip(),
        ]);
    }

    /**
     * Save the picker. Only what was changed on the page is applied: "had" holds
     * the shops that were ticked when the page opened, so ticked − had are added
     * and had − ticked are removed. Shops saved or removed elsewhere meanwhile
     * (another tab, the Save pop-up) are left as they are.
     */
    public function updateShops(Request $request, Wishlist $wishlist): RedirectResponse
    {
        Gate::authorize('update', $wishlist);

        $request->validate([
            'had' => ['nullable', 'string', 'max:'.(Wishlist::MAX_SHOPS * 12)],
            'shops' => ['nullable', 'array', 'max:'.Wishlist::MAX_SHOPS],
        ], ['shops.max' => 'A folder can hold up to '.Wishlist::MAX_SHOPS.' shops. Untick some to make room.']);

        $had = self::ids(explode(',', (string) $request->input('had')));
        $ticked = self::ids($request->input('shops', []));
        $current = $wishlist->shops()->pluck('shops.id')->map(fn ($id) => (int) $id);

        $add = Shop::whereKey($ticked->diff($had)->values()->all())->pluck('id')->map(fn ($id) => (int) $id); // not deleted meanwhile
        $remove = $had->diff($ticked)->values();
        $adding = $add->diff($current)->values();

        if ($current->count() - $remove->intersect($current)->count() + $adding->count() > Wishlist::MAX_SHOPS) {
            throw ValidationException::withMessages(['shops' => 'A folder can hold up to '.Wishlist::MAX_SHOPS.' shops. Untick some to make room.']);
        }

        $wishlist->shops()->detach($remove->all());
        Wishlist::attach([$wishlist->id], $adding->all());

        $shops = fn (int $count) => $count.' '.Str::plural('shop', $count);
        $message = match (true) {
            $add->isNotEmpty() && $remove->isNotEmpty() => "Added {$shops($add->count())} to {$wishlist->name} and removed {$shops($remove->count())}.",
            $add->isNotEmpty() => "Added {$shops($add->count())} to {$wishlist->name}.",
            $remove->isNotEmpty() => "Removed {$shops($remove->count())} from {$wishlist->name}.",
            default => "No changes to {$wishlist->name}.",
        };

        return redirect()->route('wishlists.show', $wishlist)->with('status', $message);
    }

    /** Rename a folder. */
    public function update(Request $request, Wishlist $wishlist): RedirectResponse
    {
        Gate::authorize('update', $wishlist);

        self::squish($request, 'name');
        $request->validate([
            'name' => ['bail', 'required', 'string', 'max:50', self::uniqueName($request, $wishlist)],
        ], self::messages(), ['name' => 'folder name']);

        $wishlist->update(['name' => $request->input('name')]);

        return redirect()->route('wishlists.show', $wishlist)->with('status', "Renamed to {$wishlist->name}.");
    }

    /** Delete a folder. Its shops stay on the map. */
    public function destroy(Wishlist $wishlist): RedirectResponse
    {
        Gate::authorize('delete', $wishlist);

        $wishlist->delete();

        return redirect()->route('wishlists.index')->with('status', "Deleted {$wishlist->name}. Its shops are still on the map.");
    }

    /** Take a shop out of a folder. */
    public function removeShop(Wishlist $wishlist, Shop $shop): RedirectResponse
    {
        Gate::authorize('update', $wishlist);

        $wishlist->shops()->detach($shop->id);

        return back()->with('status', "Removed {$shop->name} from {$wishlist->name}.");
    }

    /** The shops you've saved, for pages brought back with the Back button (public/js/save.js). */
    public function saved(Request $request): JsonResponse
    {
        return response()->json(['saved' => array_keys(self::savedShopIds($request))]);
    }

    /**
     * The ids of shops the signed-in person has saved in any of their folders
     * (shown as a filled bookmark).
     *
     * @return array<int, true>
     */
    public static function savedShopIds(Request $request): array
    {
        return Shop::whereHas('wishlists', fn ($query) => $query->where('user_id', $request->user()->id))
            ->pluck('id')
            ->mapWithKeys(fn ($id) => [$id => true])
            ->all();
    }

    /** A folder name must be unique among your folders, ignoring capitals. */
    public static function uniqueName(Request $request, ?Wishlist $ignore = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($request, $ignore) {
            if (! is_string($value)) {
                return; // the "string" rule reports it
            }
            $taken = Wishlist::where('user_id', $request->user()->id)
                ->named($value)
                ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
                ->exists();
            if ($taken) {
                $fail('You already have a folder called “'.$value.'”.');
            }
        };
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.required' => 'Give the folder a name.',
            'name.string' => 'Give the folder a name.',
            'name.max' => 'Folder names can be up to 50 characters.',
        ];
    }

    /** Tidy spaces in a text field (only if it is text: anything else fails validation). */
    public static function squish(Request $request, string $key): void
    {
        if (is_string($value = $request->input($key))) {
            $request->merge([$key => Str::squish($value)]);
        }
    }

    /**
     * Whole-number ids from a list, ignoring anything else.
     *
     * @param  mixed  $values
     * @return Collection<int, int>
     */
    public static function ids(mixed $values): Collection
    {
        return collect(is_array($values) ? $values : [])
            ->filter(fn ($id) => is_int($id) || (is_string($id) && ctype_digit($id) && strlen($id) < 19))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }
}
