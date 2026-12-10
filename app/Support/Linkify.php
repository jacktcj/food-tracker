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
    /** A web address, stopping at spaces, quotes, angle brackets and full-width punctuation. */
    private const URL = '~\b(?:https?://|www\.)[^\s<>"\'，。！？、；：【】（）「」《》]+~iu';

    /** Punctuation that ends a sentence rather than the address: "see https://x.com." */
    private const TRAILING = '.,;:!?)]}\'"';

    public static function html(?string $text): HtmlString
    {
        $text = (string) $text;
        $html = '';
        $last = 0;

        preg_match_all(self::URL, $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$url, $offset]) {
            $url = rtrim($url, self::TRAILING);
            $href = str_starts_with(strtolower($url), 'www.') ? 'https://'.$url : $url;

            $html .= e(substr($text, $last, $offset - $last));
            $html .= '<a href="'.e($href).'" target="_blank" rel="noopener nofollow ugc">'.e($url).'</a>';
            $last = $offset + strlen($url);
        }

        return new HtmlString($html.e(substr($text, $last)));
    }
}
