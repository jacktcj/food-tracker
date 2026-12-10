<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\Wishlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Saving a shop into your wishlist folders. The Save pop-up (public/js/save.js)
 * talks to these as JSON; without JavaScript the Save button opens a page with
 * the same choices.
 */
class ShopSaveController extends Controller
{
    /** Which of your folders the shop is in. */
    public function edit(Request $request, Shop $shop): JsonResponse|View
    {
        $folders = $this->folders($request, $shop);

        return $request->expectsJson()
            ? response()->json(['shop' => ['id' => $shop->id, 'name' => $shop->name], 'folders' => $folders])
            : view('wishlists.save', ['shop' => $shop, 'folders' => $folders]);
    }

    /**
     * Change which of your own folders the shop is in. "folders" lists the folders
     * the form showed and "wishlists" the ones among them that should have the
     * shop; folders the form didn't show are left alone, so the pop-up sends
     * just the folder that was ticked or unticked, and two open tabs don't undo
     * each other. "new_folder" creates a folder with the shop in it. Folders
     * that aren't yours are ignored.
     */
    public function update(Request $request, Shop $shop): JsonResponse|RedirectResponse
    {
        $request->merge(['new_folder' => Str::squish((string) $request->input('new_folder')) ?: null]);
        $request->validate([
            'folders' => ['nullable', 'array', 'max:'.Wishlist::MAX_PER_USER],
            'folders.*' => ['integer'],
            'wishlists' => ['nullable', 'array', 'max:'.Wishlist::MAX_PER_USER],
            'wishlists.*' => ['integer'],
            'new_folder' => ['nullable', 'string', 'max:50'],
        ], ['new_folder.max' => 'Folder names can be up to 50 characters.'], ['new_folder' => 'folder name']);

        $user = $request->user();
        $ids = fn (string $key) => collect($request->input($key, []))->map(fn ($id) => (int) $id)->unique();
        $mine = $user->wishlists()->pluck('id');
        $shown = $mine->intersect($ids('folders'));
        $wanted = $shown->intersect($ids('wishlists'));
        $current = $shop->wishlists()->where('wishlists.user_id', $user->id)->pluck('wishlists.id');

        $remove = $shown->intersect($current)->diff($wanted)->values();
        $add = $wanted->diff($current)->values();

        if ($request->filled('new_folder')) {
            // A name you already use (in any capitals) means that folder.
            $name = $request->input('new_folder');
            $folder = $user->wishlists()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            if (! $folder && $mine->count() >= Wishlist::MAX_PER_USER) {
                throw ValidationException::withMessages(['new_folder' => 'You can have up to '.Wishlist::MAX_PER_USER.' folders. Delete one to make room.']);
            }
            $folder ??= $user->wishlists()->firstOrCreate(['name' => $name]);
            if (! $current->contains($folder->id)) {
                $add = $add->push($folder->id)->unique()->values();
            }
            $remove = $remove->reject(fn ($id) => (int) $id === $folder->id)->values();
        }

        if ($add->isEmpty() && $remove->isEmpty()) {
            $notMine = $ids('folders')->diff($mine);
            if ($notMine->isNotEmpty()) {
                throw ValidationException::withMessages(['wishlists' => Wishlist::whereKey($notMine->values()->all())->exists()
                    ? 'You can only save to your own folders.'
                    : 'That folder no longer exists. It may have been deleted.']);
            }
            if ($current->isEmpty()) {
                throw ValidationException::withMessages(['wishlists' => 'Tick a folder, or name a new one.']);
            }
        }

        // A full folder can't take more.
        $full = Wishlist::whereKey($add)->withCount('shops')->get()->firstWhere('shops_count', '>=', Wishlist::MAX_SHOPS);
        if ($full) {
            throw ValidationException::withMessages(['wishlists' => '“'.$full->name.'” is full ('.Wishlist::MAX_SHOPS.' shops). Remove some to make room.']);
        }

        $shop->wishlists()->detach($remove->all());
        $shop->wishlists()->syncWithoutDetaching($add->all());

        $names = fn ($ids) => Wishlist::whereKey($ids)->orderBy('name')->pluck('name')->join(', ', ' and ');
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

        return redirect($this->returnTo($request, $shop))->with('status', $message);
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
    private function returnTo(Request $request, Shop $shop): string
    {
        $back = (string) $request->input('return');

        return str_starts_with($back, url('/').'/') ? $back : route('shops.show', $shop);
    }
}
