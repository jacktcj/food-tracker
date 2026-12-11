<?php

namespace App\Support;

/**
 * Links to the app's own CSS, JavaScript and map data with the file's version
 * in the address (?v=…), so a phone fetches the new file after a deploy
 * instead of keeping an old copy from its cache next to new pages.
 */
final class Asset
{
    public static function url(string $path): string
    {
        $modified = @filemtime(public_path($path));

        return asset($path).($modified ? '?v='.$modified : '');
    }
}
