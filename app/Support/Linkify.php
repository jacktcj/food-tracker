<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Plain text with its web addresses turned into links, for showing a shop's
 * description. Everything is escaped first; only http(s) addresses (and ones
 * starting "www.") become links, so text can never inject HTML or scripts.
 */
final class Linkify
{
    /**
     * A web address: http(s):// or www., then the characters addresses are made
     * of. Those are plain ASCII, so the link ends at Chinese text, an emoji,
     * curly quotes or full-width punctuation even with no space before it, as in
     * "https://xhslink.com/o/2gW4复制本条信息". Before it there can be anything but
     * a letter or digit (so "awww.so" is not a link, but "官网www.abc.com" is).
     */
    private const URL = '~(?<![a-z0-9])(?:https?://|www\.)[a-z0-9][a-z0-9\-._\~:/?#\[\]@!$&()*+,;=%]*~i';

    /** Punctuation that ends a sentence rather than the address: "see https://x.com." */
    private const TRAILING = '.,;:!?*';

    public static function html(?string $text): HtmlString
    {
        $text = (string) $text;
        $html = '';
        $last = 0;

        preg_match_all(self::URL, $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$url, $offset]) {
            $url = self::trimEnd($url);
            $href = str_starts_with(strtolower($url), 'www.') ? 'https://'.$url : $url;

            $html .= e(substr($text, $last, $offset - $last));
            $html .= '<a href="'.e($href).'" target="_blank" rel="noopener nofollow ugc">'.e($url).'</a>';
            $last = $offset + strlen($url);
        }

        return new HtmlString($html.e(substr($text, $last)));
    }

    /**
     * Drop punctuation that follows the address: "(see https://b.com)." ends at
     * ".com". A closing bracket stays when it pairs with one in the address, as
     * in https://en.wikipedia.org/wiki/Laksa_(dish).
     */
    private static function trimEnd(string $url): string
    {
        while (true) {
            $end = substr($url, -1);
            $drop = match ($end) {
                ')' => substr_count($url, '(') < substr_count($url, ')'),
                ']' => substr_count($url, '[') < substr_count($url, ']'),
                default => str_contains(self::TRAILING, $end),
            };
            if (! $drop) {
                return $url;
            }
            $url = substr($url, 0, -1);
        }
    }
}
