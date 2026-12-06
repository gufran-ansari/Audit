<?php

namespace App\Helpers;

/**
 * Load fetched HTML into a DOMDocument with the right character encoding.
 *
 * Replaces mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'), which is
 * deprecated in PHP 8.2+ (an ErrorException under APP_DEBUG) and assumed
 * every page was UTF-8.
 */
final class HtmlDom
{
    public static function load(\DOMDocument $dom, string $html): void
    {
        $html = self::toUtf8($html);
        // The XML declaration tells libxml the input is UTF-8 (otherwise it assumes ISO-8859-1).
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    }

    public static function toUtf8(string $html): string
    {
        $charset = null;
        if (preg_match('/<meta[^>]+charset\s*=\s*["\']?\s*([a-z0-9_\-]+)/i', substr($html, 0, 4096), $m)) {
            $charset = strtoupper($m[1]);
        }

        if ($charset && !in_array($charset, ['UTF-8', 'UTF8'], true) && function_exists('mb_convert_encoding')) {
            $supported = array_map('strtoupper', mb_list_encodings());
            if (in_array($charset, $supported, true)) {
                return mb_convert_encoding($html, 'UTF-8', $charset);
            }
        }

        // Unknown/absent charset: keep UTF-8, replacing invalid byte sequences.
        if (function_exists('mb_check_encoding') && !mb_check_encoding($html, 'UTF-8')) {
            return mb_convert_encoding($html, 'UTF-8', 'UTF-8');
        }
        return $html;
    }
}
