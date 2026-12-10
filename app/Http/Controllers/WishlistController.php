<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\Wishlist;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        return view('wishlists.index', [
            'folders' => Wishlist::with(['user:id,name', 'shops' => fn ($query) => $query->select('shops.id', 'shops.name')->limit(3)])
                ->withCount('shops')
                ->orderByDesc('id')
                ->get(),
        ]);
    }

    /** One folder and its shops. */
    public function show(Request $request, Wishlist $wishlist): View
    {
        Gate::authorize('view', $wishlist);

        return view('wishlists.show', [
            'wishlist' => $wishlist->load('user'),
            'mine' => $request->user()->can('update', $wishlist),
            'shops' => $wishlist->shops()->with('user')->get(),
            'savedShopIds' => self::savedShopIds($request),
        ]);
    }

    /** Create a folder. */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => Str::squish((string) $request->input('name'))]);
        $request->validate([
            'name' => ['required', 'string', 'max:50', self::uniqueName($request)],
        ], self::messages(), ['name' => 'folder name']);

        if ($request->user()->wishlists()->count() >= Wishlist::MAX_PER_USER) {
            throw ValidationException::withMessages(['name' => 'You can have up to '.Wishlist::MAX_PER_USER.' folders. Delete one to make room.']);
        }

        try {
            $folder = $request->user()->wishlists()->create(['name' => $request->input('name')]);
        } catch (UniqueConstraintViolationException) {
            // The same folder created twice at once (a double tap): use the one that exists.
            $folder = $request->user()->wishlists()->where('name', $request->input('name'))->firstOrFail();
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
     * Save the picker: ticked shops are in the folder, and unticked ones the
     * page listed are not. ("listed" holds the ids the page showed, so a shop
     * saved here from another tab meanwhile isn't removed.)
     */
    public function updateShops(Request $request, Wishlist $wishlist): RedirectResponse
    {
        Gate::authorize('update', $wishlist);

        $request->validate([
            'listed' => ['nullable', 'string'],
            'shops' => ['nullable', 'array'],
            'shops.*' => ['integer'],
        ]);

        $listed = Str::of((string) $request->input('listed'))->explode(',')
            ->filter(fn ($id) => ctype_digit($id))->map(fn ($id) => (int) $id)->unique();
        $ticked = collect($request->input('shops', []))->map(fn ($id) => (int) $id)->intersect($listed);
        $current = $wishlist->shops()->pluck('shops.id');

        $add = Shop::whereKey($ticked->diff($current)->values()->all())->pluck('id'); // not deleted since
        $remove = $listed->intersect($current)->diff($ticked)->values();

        if ($current->count() - $remove->count() + $add->count() > Wishlist::MAX_SHOPS) {
            throw ValidationException::withMessages(['shops' => 'A folder can hold up to '.Wishlist::MAX_SHOPS.' shops. Untick some to make room.']);
        }

        $wishlist->shops()->detach($remove->all());
        $wishlist->shops()->syncWithoutDetaching($add->all());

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

        $request->merge(['name' => Str::squish((string) $request->input('name'))]);
        $request->validate([
            'name' => ['required', 'string', 'max:50', self::uniqueName($request, $wishlist)],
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

    /** A folder name must be unique among your folders, ignoring case. */
    public static function uniqueName(Request $request, ?Wishlist $ignore = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($request, $ignore) {
            $taken = Wishlist::where('user_id', $request->user()->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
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
            'name.max' => 'Folder names can be up to 50 characters.',
        ];
    }
}
