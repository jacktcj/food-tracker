<?php

namespace App\Policies;

use App\Models\Shop;
use App\Models\User;

class ShopPolicy
{
    /**
     * Shops are shared: anyone signed in can edit any shop.
     */
    public function update(User $user, Shop $shop): bool
    {
        return true;
    }

    /**
     * Anyone signed in can delete any shop (it goes for everyone, and from
     * every wishlist folder it was in).
     */
    public function delete(User $user, Shop $shop): bool
    {
        return true;
    }
}
