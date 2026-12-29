<?php

namespace RLIC;

/** Conservative HTML placement rules. Original bytes are never serialized or rewritten. */
final class Paragraphs
{
    private static function text(string $html): string
    {
        $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = strtr($text, ['‘' => "'", '’' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', "\xc2\xa0" => ' ']);
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    public static function scan(string $html): array
    {
        if (strlen($html) > 1048576) { return []; }
        $tokens = []; $offset = 0; $length = strlen($html);
        while (false !== ($start = strpos($html, '<', $offset))) {
            if ('<!--' === substr($html, $start, 4)) {
                $close = strpos($html, '-->', $start + 4);
                if (false === $close) { return []; }
                $offset = $close + 3; continue;
            }
            if (!preg_match('~^</?[a-zA-Z]|^<!~', substr($html, $start, 3))) { $offset = $start + 1; continue; }
            $quote = '';
            for ($end = $start + 1; $end < $length; $end++) {
                $character = $html[$end];
                if ($quote) { if ($character === $quote) { $quote = ''; } }
                elseif ('"' === $character || "'" === $character) { $quote = $character; }
                elseif ('>' === $character) { break; }
                elseif ('<' === $character) { return []; }
            }
            if ($end === $length) { return []; }
            if (count($tokens) >= 10000) { return []; }
            $tokens[] = [substr($html, $start, $end + 1 - $start), $start]; $offset = $end + 1;
        }
        $stack = $slots = []; $start = null; $headingStart = null; $heading = ''; $safe = true; $raw = '';
        $void = ['area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr'];
        $inline = ['a','abbr','b','bdi','bdo','br','cite','code','del','em','i','img','kbd','mark','q','s','samp','small','span','strong','sub','sup','time','u','var','wbr'];
        foreach ($tokens as [$token, $offset]) {
            if (strpos($token, '<!') === 0) { continue; }
            preg_match('~^<(/?)([a-zA-Z0-9:-]+)~', $token, $parts);
            $closing = '/' === $parts[1]; $tag = strtolower($parts[2]); $end = $offset + strlen($token);
            if ($raw && !($closing && $tag === $raw)) { continue; }
            if ($closing) {
                if (!$stack || end($stack) !== $tag) { return []; }
                if ('p' === $tag && count($stack) === 1 && $start !== null) {
                    $text = self::text(substr($html, $start, $offset - $start));
                    if ($safe && strlen($text) >= 20 && count($slots) < 120) { $slots[] = ['offset' => $end, 'text' => $text, 'heading' => $heading, 'key' => hash('sha256', $heading . "\n" . $text)]; }
                    $start = null;
                }
                if ($headingStart !== null && count($stack) === 1 && preg_match('/^h[1-6]$/', $tag)) { $heading = self::text(substr($html, $headingStart, $offset - $headingStart)); $headingStart = null; }
                array_pop($stack); $raw = '';
                continue;
            }
            if ($start !== null && !in_array($tag, $inline, true)) { $safe = false; }
            if (!$stack && 'p' === $tag) { $start = $end; $safe = true; }
            if (!$stack && preg_match('/^h[1-6]$/', $tag)) { $headingStart = $end; }
            if (!in_array($tag, $void, true) && substr($token, -2) !== '/>') { $stack[] = $tag; }
            if (count($stack) > 64) { return []; }
            if (in_array($tag, ['script','style','textarea','pre'], true)) { $raw = $tag; }
        }
        return $stack ? [] : $slots;
    }

    public static function select(array $slots, int $gap, int $limit): array
    {
        $gap = max(2, min(20, $gap)); $limit = max(1, min(12, $limit)); $selected = [];
        for ($i = $gap - 1; $i < count($slots) && count($selected) < $limit; $i += $gap) { $selected[] = $slots[$i]; }
        return $selected;
    }

    private static function urlKey(string $url, string $origin): string
    {
        $parts = wp_parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $base = wp_parse_url($origin);
        if (false === $parts || false === $base || isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http','https'], true)) { return ''; }
        if (isset($parts['host']) && strtolower($parts['host']) !== strtolower($base['host'] ?? '')) { return ''; }
        if (isset($parts['port']) && $parts['port'] !== ($base['port'] ?? (('https' === ($base['scheme'] ?? '')) ? 443 : 80))) { return ''; }
        parse_str($parts['query'] ?? '', $query);
        foreach (['p','page_id'] as $parameter) { if (isset($query[$parameter]) && is_scalar($query[$parameter]) && ctype_digit((string) $query[$parameter])) { return 'id:' . (int) $query[$parameter]; } }
        if (empty($parts['path'])) { return ''; }
        return 'path:' . rtrim(rawurldecode($parts['path']), '/');
    }

    public static function links(string $html, string $origin): array
    {
        preg_match_all('~<a\b[^>]*\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $html, $matches, PREG_SET_ORDER);
        $keys = [];
        foreach ($matches as $match) { $key = self::urlKey($match[1] ?: ($match[2] ?? '') ?: ($match[3] ?? ''), $origin); if ($key) { $keys[$key] = true; } }
        return $keys;
    }

    public static function linked(array $keys, string $url, int $id, string $origin): bool
    {
        return isset($keys['id:' . $id]) || isset($keys[self::urlKey($url, $origin)]);
    }

    public static function insert(string $html, array $insertions): string
    {
        krsort($insertions, SORT_NUMERIC);
        foreach ($insertions as $offset => $addition) { if ($offset >= 0 && $offset <= strlen($html)) { $html = substr_replace($html, $addition, $offset, 0); } }
        return $html;
    }
}
