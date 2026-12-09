<?php

namespace App\Policies;

use App\Models\Shop;
use App\Models\User;

class ShopPolicy
{
    /**
     * Only the person who added a shop can edit it.
     */
    public function update(User $user, Shop $shop): bool
    {
        return $user->id === $shop->user_id;
    }

    /**
     * Only the person who added a shop can delete it.
     */
    public function delete(User $user, Shop $shop): bool
    {
        return $user->id === $shop->user_id;
    }
}
