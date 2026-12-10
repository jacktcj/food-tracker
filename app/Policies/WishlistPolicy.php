<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wishlist;

/**
 * Wishlist folders are shared like shops: everyone signed in can see every
 * folder, and only the person who made a folder can change or delete it.
 */
class WishlistPolicy
{
    public function view(User $user, Wishlist $wishlist): bool
    {
        return true;
    }

    public function update(User $user, Wishlist $wishlist): bool
    {
        return $user->id === $wishlist->user_id;
    }

    public function delete(User $user, Wishlist $wishlist): bool
    {
        return $user->id === $wishlist->user_id;
    }
}
