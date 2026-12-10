<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Auth\Access\Response;

/**
 * Wishlist folders are private: only their owner can see or change them. To
 * anyone else a folder simply doesn't exist (404, not 403).
 */
class WishlistPolicy
{
    public function view(User $user, Wishlist $wishlist): Response
    {
        return $this->own($user, $wishlist);
    }

    public function update(User $user, Wishlist $wishlist): Response
    {
        return $this->own($user, $wishlist);
    }

    public function delete(User $user, Wishlist $wishlist): Response
    {
        return $this->own($user, $wishlist);
    }

    private function own(User $user, Wishlist $wishlist): Response
    {
        return $user->id === $wishlist->user_id ? Response::allow() : Response::denyAsNotFound();
    }
}
