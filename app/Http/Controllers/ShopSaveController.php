<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\Wishlist;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Saving a shop into your own wishlist folders. The Save pop-up
 * (public/js/save.js) talks to these as JSON; without JavaScript the Save
 * button opens a page with the same choices.
 */
class ShopSaveController extends Controller
{
    /** The most folder ids one request may carry (well above the folder limit). */
    private const MAX_IDS = Wishlist::MAX_PER_USER * 2;

    /** Which of your folders the shop is in. */
    public function edit(Request $request, Shop $shop): JsonResponse|View
    {
        $folders = $this->folders($request, $shop);

        return $request->expectsJson()
            ? response()->json(['shop' => ['id' => $shop->id, 'name' => $shop->name], 'folders' => $folders])
            : view('wishlists.save', ['shop' => $shop, 'folders' => $folders]);
    }

    /**
     * Apply the changes made in the pop-up or on the Save page. "had" lists the
     * folders that held the shop when the page showed them and "wishlists" the
     * ones ticked now, so wishlists − had are added and had − wishlists removed.
     * Nothing else changes, so two open tabs don't undo each other. "new_folder"
     * saves it into a folder with that name (made if you don't have one).
     * Folders that aren't yours are refused.
     */
    public function update(Request $request, Shop $shop): JsonResponse|RedirectResponse
    {
        WishlistController::squish($request, 'new_folder');
        if ($request->input('new_folder') === '') {
            $request->merge(['new_folder' => null]);
        }
        $request->validate([
            'had' => ['nullable', 'array', 'max:'.self::MAX_IDS],
            'folders' => ['nullable', 'array', 'max:'.self::MAX_IDS],
            'wishlists' => ['nullable', 'array', 'max:'.self::MAX_IDS],
            'new_folder' => ['nullable', 'string', 'max:50'],
            'return' => ['nullable', 'string', 'max:2000'],
        ], [
            'new_folder.max' => 'Folder names can be up to 50 characters.',
            'new_folder.string' => 'Give the folder a name.',
        ], ['new_folder' => 'folder name']);

        $user = $request->user();
        $mine = $user->wishlists()->pluck('id')->map(fn ($id) => (int) $id);
        $want = WishlistController::ids($request->input('wishlists'));
        // "folders" (every folder shown, ticked or not) is how pages opened before
        // this change still send it: an unticked one there meant "not in it".
        $had = WishlistController::ids($request->input('had'))
            ->merge(WishlistController::ids($request->input('folders'))->diff($want))->unique();

        $add = $want->diff($had)->values();
        $remove = $had->diff($want)->values();

        $notMine = $add->merge($remove)->diff($mine);
        if ($notMine->isNotEmpty()) {
            throw ValidationException::withMessages(['wishlists' => Wishlist::whereKey($notMine->values()->all())->exists()
                ? 'You can only save to your own folders.'
                : 'That folder no longer exists. It may have been deleted.']);
        }

        if ($request->filled('new_folder')) {
            // A name you already use (in any capitals) means that folder.
            $name = $request->input('new_folder');
            $folder = $user->wishlists()->named($name)->first();
            if (! $folder && $mine->count() >= Wishlist::MAX_PER_USER) {
                throw ValidationException::withMessages(['new_folder' => 'You can have up to '.Wishlist::MAX_PER_USER.' folders. Delete one to make room.']);
            }
            if (! $folder) {
                try {
                    $folder = $user->wishlists()->create(['name' => $name]);
                } catch (UniqueConstraintViolationException) {
                    $folder = $user->wishlists()->named($name)->firstOrFail(); // made at the same moment elsewhere
                }
            }
            $add = $add->push($folder->id)->unique()->values();
            $remove = $remove->reject(fn ($id) => $id === $folder->id)->values();
        }

        $current = $shop->wishlists()->where('wishlists.user_id', $user->id)->pluck('wishlists.id')->map(fn ($id) => (int) $id);
        if ($add->isEmpty() && $remove->isEmpty() && $current->isEmpty()) {
            throw ValidationException::withMessages(['wishlists' => 'Tick a folder, or name a new one.']);
        }

        // A full folder can't take more.
        $adding = $add->diff($current)->values();
        $full = Wishlist::whereKey($adding->all())->withCount('shops')->get()->firstWhere('shops_count', '>=', Wishlist::MAX_SHOPS);
        if ($full) {
            throw ValidationException::withMessages(['wishlists' => '“'.$full->name.'” is full ('.Wishlist::MAX_SHOPS.' shops). Remove some to make room.']);
        }

        $shop->wishlists()->detach($remove->all());
        Wishlist::attach($adding->all(), [$shop->id]);

        $names = fn ($ids) => Wishlist::whereKey($ids->all())->orderBy('name')->pluck('name')->join(', ', ' and ');
        $message = match (true) {
            $add->isNotEmpty() && $remove->isNotEmpty() => "Saved {$shop->name} to {$names($add)} and removed it from {$names($remove)}.",
            $add->isNotEmpty() => "Saved {$shop->name} to {$names($add)}.",
            $remove->isNotEmpty() => "Removed {$shop->name} from {$names($remove)}.",
            default => "{$shop->name} is saved in {$names($current)}.",
        };

        if ($request->expectsJson()) {
            $folders = $this->folders($request, $shop);

            return response()->json([
                'message' => $message,
                'saved' => collect($folders)->contains('has', true),
                'folders' => $folders,
            ]);
        }

        return redirect(self::returnTo($request, $shop))->with('status', $message);
    }

    /**
     * Your folders, with whether the shop is in each and how many shops each has.
     *
     * @return list<array{id: int, name: string, count: int, has: bool}>
     */
    private function folders(Request $request, Shop $shop): array
    {
        $in = $shop->wishlists()->where('wishlists.user_id', $request->user()->id)->pluck('wishlists.id')->flip();

        return $request->user()->wishlists()->withCount('shops')->get()
            ->map(fn (Wishlist $folder) => [
                'id' => $folder->id,
                'name' => $folder->name,
                'count' => $folder->shops_count,
                'has' => $in->has($folder->id),
            ])->values()->all();
    }

    /** Back to the page the Save page was opened from (only this site's own pages). */
    private static function returnTo(Request $request, Shop $shop): string
    {
        $back = $request->input('return');

        return is_string($back) && str_starts_with($back, url('/').'/') && ! preg_match('/[\x00-\x1F\x7F\\\\]/', $back)
            ? $back
            : route('shops.show', $shop);
    }
}
