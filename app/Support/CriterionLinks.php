<?php

namespace App\Support;

/**
 * Links of a win criterion ("Postman: Environments" → https://…), kept in the
 * criteria JSON as items[].links = [{title, url}]. Only http(s) URLs are kept.
 */
class CriterionLinks
{
    public const MAX = 10;

    public const URL_MAX = 2048;

    public const TITLE_MAX = 255;

    /** Cleaned links: http(s) only, trimmed, without repeats, at most MAX. */
    public static function clean(mixed $links): array
    {
        if (! is_array($links)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($links as $l) {
            if (! is_array($l)) {
                continue;
            }
            $url = trim((string) ($l['url'] ?? ''));
            if ($url === '' || mb_strlen($url) > self::URL_MAX || ! preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $url) || ! self::validHost($url)) {
                continue;
            }
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $title = mb_substr(trim((string) ($l['title'] ?? '')), 0, self::TITLE_MAX);
            $out[] = ['title' => $title, 'url' => $url];
            if (count($out) >= self::MAX) {
                break;
            }
        }

        return $out;
    }

    /**
     * A real host name: labels of letters (any script), digits and inner hyphens, with or without dots
     * (example.com, wiki.leasoft.co, an intranet "wiki", localhost, 10.0.0.1, сайт.укр) or an IPv6 address.
     * "https://not%20a%20url/" (spaces typed into the field) is not. Also checked on read, so it must
     * not drop links saved before: it only rejects what no browser could open.
     * The same rule as WEB_HOST in resources/js/utils/templateSkill.ts.
     */
    public static function validHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && preg_match(
            '/^((?:[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?\.)*[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?|\[[0-9a-f:.]+\])$/iu',
            $host
        ) === 1;
    }

    /** The criterion's links when it has any: merge into an item array. */
    public static function attach(array $item, mixed $links): array
    {
        $links = self::clean($links);
        if ($links) {
            $item['links'] = $links;
        }

        return $item;
    }

    /**
     * Criteria of a template skill: each item is {text, links?}; no progress.
     * Plain strings and the legacy "one per line" text are accepted.
     */
    public static function templateCriteria(?string $raw): ?string
    {
        $raw = (string) $raw;
        if (trim($raw) === '') {
            return null;
        }
        $items = [];
        $parsed = json_decode($raw, true);
        if (is_array($parsed)) {
            foreach ($parsed as $it) {
                $text = trim((string) (is_array($it) ? ($it['text'] ?? '') : (is_string($it) ? $it : '')));
                if ($text !== '') {
                    $items[] = self::attach(['text' => $text], is_array($it) ? ($it['links'] ?? null) : null);
                }
            }
        } else {
            foreach (preg_split('/\n+/', $raw) ?: [] as $t) {
                if (trim($t) !== '') {
                    $items[] = ['text' => trim($t)];
                }
            }
        }

        return $items ? json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    }
}
