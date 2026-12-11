<?php

namespace App\Support;

use App\Models\Shop;

/**
 * Shop details from text the user copied: a social media post, a message, a
 * website. For example:
 *
 *   New food court in KL Balakong!
 *   Waiting for you guys [Reply][Reply]
 *   《Xiao You Chicken Pot》 at Century Street Food
 *   📍 Location: Lot 58568, Jalan KPB 9, Kawasan Perindustrian Balakong, 43300 Seri Kembangan, Selangor.
 *
 * gives the name (a "Name:" line, or a name in 《…》), the address (a 📍 or
 * "Address:" line, or a line with a postcode and a street), the state and area
 * from that address, opening hours, price and phone, and the rest of the text
 * as the description. Only the pasted text is read; nothing is downloaded.
 */
final class ShopDetailsText
{
    /** Labels before a colon ("Address: …", "地址：…"), by what they introduce. */
    private const LABELS = [
        'name' => '店名|餐厅名|餐厅|店铺|shop name|restaurant|name|shop|kedai|stall',
        'address' => '地址|位置|地點|address|location|loc|alamat|lokasi',
        'hours' => '营业时间|營業時間|时间|opening hours|business hours|operating hours|hours|open|time|waktu operasi|waktu',
        'price' => '人均|价格|價格|price|harga|budget',
        'phone' => '电话|電話|tel|phone|contact|whatsapp|wa|call',
    ];

    /** Emoji that introduce the same things without a label ("📍 Lot 5, Jalan …"). */
    private const ICONS = [
        'name' => '/[🏠🏪🏬]/u',
        'address' => '/[📍📌]/u',
        'hours' => '/[⏰⌚🕐🕑🕒🕓🕔🕕🕖🕗🕘🕙🕚🕛]/u',
        'price' => '/[💰💵💸💲]/u',
        'phone' => '/[📞☎📱]/u',
    ];

    /** How price and phone are written in the description (hours have their own field). */
    private const EXTRAS = ['price' => 'Price', 'phone' => 'Phone'];

    /** A time range ("8am – 10pm", "10:00-22:00", "11.30 to 3pm"), "24 hours" or "closed". */
    private const TIME = '/\d{1,2}(?:[:.]\d{2})?\s*(?:[ap]\.?\s?m\.?)?\s*(?:-|–|—|~|～|to|until|till|至|到)\s*\d{1,2}(?:[:.]\d{2})?\s*(?:[ap]\.?\s?m\.?)?|24\s*(?:hours|hrs|hr|jam|小时|小時)|(?<![a-z])(?:closed|tutup)(?![a-z])|休息|休业|休業|公休/iu';

    /** Days of the week (and "daily") in English and Malay, and in Chinese. */
    private const DAY = '(?:mon|tue|tues|wed|thu|thur|thurs|fri|sat|sun)(?:day|nesday|sday|rsday|urday)?s?|isnin|selasa|rabu|khamis|jumaat|sabtu|ahad|daily|everyday|every\s+day|weekdays?|weekends?|setiap\s+hari';
    private const CJK_DAY = '(?:星期|周|週|礼拜|禮拜)[一二三四五六日天]|每天|每日';

    /** Other words opening hours are written with. */
    private const HOUR_WORDS = '/(?<![a-z])(?:open|opens|opening|hours?|hrs|closed?|tutup|buka|and|except|on|ph|public\s+holidays?|cuti\s+umum)(?![a-z])|营业|營業|时间|時間|至|到|、/iu';

    /** Words that start an address part: Jalan, Lot, Taman, Kawasan… */
    private const STREET_WORD = '/\b(?:jalan|jln|lorong|lrg|persiaran|lebuh|lot|no\.?\s*\d|taman|tmn|kawasan|bandar|kampung|kg)\b/iu';

    private const POSTCODE = '/\b\d{5}\b/';

    /** App sticker codes copied with a post's text: [Reply], [笑哭R], [doge]. */
    private const STICKER = '/\[[^\[\]\n]{1,15}\]/u';

    /**
     * @return array{name: ?string, address: ?string, state: ?string, area: ?string, description: ?string}
     */
    public static function parse(string $text): array
    {
        // (Google Maps puts narrow spaces before AM and PM.)
        $lines = preg_split('/\R/u', str_replace(["\u{00A0}", "\u{202F}", "\u{2009}"], ' ', $text));
        $name = null;
        $address = null;
        $hours = [];
        $extras = [];
        $rest = [];

        for ($i = 0; $i < count($lines); $i++) {
            $line = self::tidy($lines[$i]);
            if ($line === '') {
                $rest[] = '';

                continue;
            }
            if (self::onlyLinksOrTags($line)) {
                continue;
            }

            [$kind, $value] = self::labelled($line);
            if ($kind === null && self::hoursHeading($line)) {
                [$kind, $value] = ['hours', '']; // "🕐 Opening hours:" with the hours below
            }

            if ($kind === 'address' && $address === null) {
                // An address can carry on over the next lines.
                for ($more = 0; $more < 3 && isset($lines[$i + 1]) && self::continuesAddress($value, self::tidy($lines[$i + 1])); $more++) {
                    $value = rtrim($value, ', ').', '.self::tidy($lines[++$i]);
                }
                $address = $value;
            } elseif ($kind === 'name' && $name === null) {
                $name = $value;
            } elseif ($kind === 'hours') {
                if ($value !== '') {
                    $hours[] = $value;
                }
                // The hours can carry on over the next lines ("Sat – Sun 9am – 11pm").
                while (count($hours) < 10 && isset($lines[$i + 1]) && self::isHours(self::tidy($lines[$i + 1]))) {
                    $hours[] = self::tidy($lines[++$i]);
                }
            } elseif (self::startsWithDay($line) && self::isHours($line)) {
                $hours[] = $line; // "Monday 8 am – 10 pm", "Mon–Fri 10am–10pm", "星期二休息"
            } elseif (self::onlyDay($line) && isset($lines[$i + 1]) && self::isHours(self::tidy($lines[$i + 1]))) {
                // A day over its hours, as Google Maps lists them.
                $hours[] = rtrim($line, ' :：').' '.self::tidy($lines[++$i]);
            } elseif (isset(self::EXTRAS[$kind])) {
                $extras[] = self::EXTRAS[$kind].': '.$value;
            } else {
                $rest[] = $line;
            }
        }

        // No labelled address: a line with a postcode and a street word.
        if ($address === null) {
            foreach ($rest as $k => $line) {
                if (preg_match(self::POSTCODE, $line) && preg_match(self::STREET_WORD, $line)) {
                    $address = $line;
                    unset($rest[$k]);
                    break;
                }
            }
        }

        // No labelled name: the first name written in 《…》, 「…」 or 『…』.
        if ($name === null && preg_match('/[《「『]\s*([^》」』\n]{2,60}?)\s*[》」』]/u', $text, $m)) {
            $name = trim($m[1]);
        }

        $address = $address !== null ? self::cleanAddress($address) : null;
        [$state, $area] = $address !== null ? self::stateAndArea($address) : [null, null];

        return [
            'name' => $name !== null && $name !== '' ? mb_substr($name, 0, 100) : null,
            'address' => $address !== null && $address !== '' ? mb_substr($address, 0, 255) : null,
            'state' => $state,
            'area' => $area,
            'description' => self::description($rest, $extras),
            'hours' => $hours !== [] ? mb_substr(implode("\n", array_slice($hours, 0, 10)), 0, 500) : null,
        ];
    }

    /** Whether a line is opening hours: times or "closed", with little else but days. */
    private static function isHours(string $line): bool
    {
        if ($line === '' || mb_strlen($line) > 80 || ! preg_match(self::TIME, $line)) {
            return false;
        }
        $left = preg_replace([self::TIME, '/(?<![a-z])(?:'.self::DAY.')(?![a-z])/iu', '/'.self::CJK_DAY.'/u', self::HOUR_WORDS], ' ', $line);

        return preg_match_all('/\p{L}/u', $left) <= 4;
    }

    /** Whether a line starts with a day or "open" ("Monday …", "Mon–Fri …", "星期一 …", "Open 24 hours"). */
    private static function startsWithDay(string $line): bool
    {
        return (bool) preg_match('/^(?:(?:'.self::DAY.'|open|opens|buka|24\s*(?:hours|hrs|jam))(?![a-z])|'.self::CJK_DAY.')/iu', $line);
    }

    /** Whether a line is just a day ("Monday"). */
    private static function onlyDay(string $line): bool
    {
        return (bool) preg_match('/^(?:(?:'.self::DAY.')(?![a-z])|'.self::CJK_DAY.')[\s:：]*$/iu', $line);
    }

    /** A heading for hours with nothing after it: "🕐 Opening hours:", "营业时间：". */
    private static function hoursHeading(string $line): bool
    {
        if (! preg_match('/^(?<icon>(?:[\p{So}\p{Sk}\x{FE0F}\x{200D}•·*\-]\s*)*)(?<label>'.self::LABELS['hours'].')?\s*[:：]?\s*$/iu', $line, $m)) {
            return false;
        }

        return ($m['label'] ?? '') !== '' || preg_match(self::ICONS['hours'], $m['icon']) === 1;
    }

    /**
     * [kind, value] for a labelled line such as "📍 Location: Lot 5, Jalan …", or
     * [null, line] for an ordinary one.
     *
     * @return array{0: ?string, 1: string}
     */
    private static function labelled(string $line): array
    {
        $labels = implode('|', self::LABELS);
        if (! preg_match('/^(?<icon>(?:[\p{So}\p{Sk}\x{FE0F}\x{200D}\x{20E3}•·*\-]\s*)*)(?:(?<label>'.$labels.')\s*[:：]\s*)?(?<value>.*)$/iu', $line, $m)) {
            return [null, $line];
        }

        $value = trim($m['value'], " \t:：");
        $kind = null;
        foreach (self::LABELS as $candidate => $alternatives) {
            if (($m['label'] ?? '') !== '' && preg_match('/^(?:'.$alternatives.')$/iu', $m['label'])) {
                $kind = $candidate;
                break;
            }
        }
        if ($kind === null && ($m['icon'] ?? '') !== '') {
            foreach (self::ICONS as $candidate => $pattern) {
                if (preg_match($pattern, $m['icon'])) {
                    $kind = $candidate;
                    break;
                }
            }
        }

        return $kind !== null && $value !== '' ? [$kind, $value] : [null, $line];
    }

    /** Whether the next line carries on an address ("…Jalan KPB 9," / "43300 Seri Kembangan"). */
    private static function continuesAddress(string $sofar, string $next): bool
    {
        if ($next === '' || mb_strlen($next) > 80 || self::labelled($next)[0] !== null) {
            return false;
        }

        return str_ends_with(rtrim($sofar), ',')
            || preg_match(self::POSTCODE, $next) === 1
            || in_array(mb_strtolower(rtrim($next, '. ')), array_map('mb_strtolower', Shop::STATES), true);
    }

    /**
     * The state named last in the address (it's usually at the end), and the
     * area: the town after the postcode ("43300 Seri Kembangan"), or the part
     * before the state.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function stateAndArea(string $address): array
    {
        $lower = mb_strtolower($address);
        $state = null;
        $at = -1;
        $names = Shop::STATE_ALIASES + array_combine(array_map('mb_strtolower', Shop::STATES), Shop::STATES);
        foreach ($names as $fragment => $name) {
            $pos = mb_strrpos($lower, $fragment);
            if ($pos !== false && $pos > $at) {
                [$state, $at] = [$name, $pos];
            }
        }

        $area = null;
        if (preg_match('/\b\d{5}\s+([^,\n]+)/u', $address, $m)) {
            $area = trim($m[1]);
        } else {
            $parts = array_values(array_filter(array_map('trim', explode(',', $address))));
            $count = count($parts);
            if ($state !== null && $count >= 2 && Shop::stateFromName($parts[$count - 1]) === $state) {
                $area = $parts[$count - 2];
            }
        }

        // "50200 Kuala Lumpur": the area is the state itself; leave it to the map.
        if ($area !== null && ($area === '' || Shop::stateFromName($area) === $state || preg_match(self::STREET_WORD, $area))) {
            $area = null;
        }

        return [$state, $area !== null ? mb_substr($area, 0, 100) : null];
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $extras
     */
    private static function description(array $lines, array $extras): ?string
    {
        $text = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
        if ($extras !== []) {
            $text = trim($text."\n".implode("\n", $extras));
        }

        return $text !== '' ? mb_substr($text, 0, 1000) : null;
    }

    /** Remove sticker codes and extra spaces. */
    private static function tidy(string $line): string
    {
        return trim(preg_replace([self::STICKER, '/[ \t]+/u'], ['', ' '], $line));
    }

    private static function cleanAddress(string $address): string
    {
        return trim(preg_replace('/\s+/u', ' ', $address), " \t.。;；,");
    }

    /** A line with only links and #hashtags. */
    private static function onlyLinksOrTags(string $line): bool
    {
        return trim(preg_replace(['~https?://\S+~iu', '/#\S+/u'], '', $line)) === '';
    }
}
