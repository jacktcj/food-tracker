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
     * A web address: http(s):// or www., an ASCII host, then the characters
     * addresses are made of. Letters of other scripts count only straight after
     * a separator (/ + = _ - ? & #), as in …/maps/place/Restoran+黄美记/@3.1,101.7
     * or …/wiki/肉骨茶. So Chinese text running on from the address itself
     * ("…/o/2gW4复制本条信息"), emoji, curly quotes and full-width punctuation end
     * it. Before it there can be anything but an ASCII letter or digit (so
     * "awww.so" is not a link, but "官网www.abc.com" is).
     */
    private const URL = '~(?<![a-z0-9])(?:https?://|www\.)[a-z0-9](?:[a-z0-9\-._\~:/?#\[\]@!$&()*+,;=%]|(?<=[/+=_\-?&#])(?:(?![\x00-\x7F])[\p{L}\p{N}\p{M}])+)*~iu';

    /** The same without other scripts, for text that isn't valid UTF-8. */
    private const ASCII_URL = '~(?<![a-z0-9])(?:https?://|www\.)[a-z0-9][a-z0-9\-._\~:/?#\[\]@!$&()*+,;=%]*~i';

    /** Punctuation that ends a sentence rather than the address: "see https://x.com." */
    private const TRAILING = '.,;:!?*';

    public static function html(?string $text): HtmlString
    {
        $text = (string) $text;
        $html = '';
        $last = 0;

        if (! preg_match_all(self::URL, $text, $matches, PREG_OFFSET_CAPTURE)) {
            preg_match_all(self::ASCII_URL, $text, $matches, PREG_OFFSET_CAPTURE);
        }
        foreach ($matches[0] ?? [] as [$url, $offset]) {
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
     * in https://en.wikipedia.org/wiki/Laksa_(dish). One pass, however long.
     */
    private static function trimEnd(string $url): string
    {
        $unpaired = [
            ')' => substr_count($url, ')') - substr_count($url, '('),
            ']' => substr_count($url, ']') - substr_count($url, '['),
        ];
        $end = strlen($url);
        while ($end > 0) {
            $char = $url[$end - 1];
            if (isset($unpaired[$char]) && $unpaired[$char] > 0) {
                $unpaired[$char]--;
            } elseif (! str_contains(self::TRAILING, $char)) {
                break;
            }
            $end--;
        }

        return substr($url, 0, $end);
    }
}
