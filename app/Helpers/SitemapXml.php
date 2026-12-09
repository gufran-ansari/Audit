<?php

namespace App\Helpers;

/**
 * Sitemap body decoding and parsing shared by sitemap discovery and import.
 */
final class SitemapXml
{
    /**
     * Gunzip .xml.gz bodies (servers usually send them as application/x-gzip,
     * so curl's Content-Encoding handling does not decompress them).
     */
    public static function decode(string $body): string
    {
        if (strncmp($body, "\x1f\x8b", 2) === 0 && function_exists('gzdecode')) {
            $decoded = @gzdecode($body);
            if ($decoded !== false) {
                return $decoded;
            }
        }
        return $body;
    }

    /**
     * Parse a sitemap or sitemap index.
     *
     * @return array{type: ?string, locs: string[]} type is 'urlset', 'sitemapindex' or null
     */
    public static function parse(string $xml): array
    {
        $type = null;
        $locs = [];

        $reader = new \XMLReader();
        if (!@$reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT)) {
            return ['type' => null, 'locs' => []];
        }

        // Only a <loc> that is a direct child of <url>/<sitemap> counts.
        // Nested tags such as <image:loc> (Yoast, Rank Math) or <video:loc>
        // also have the local name "loc" but are images, not pages.
        $entryDepth = null;
        while (@$reader->read()) {
            if ($reader->nodeType === \XMLReader::END_ELEMENT) {
                if ($entryDepth !== null && $reader->depth === $entryDepth && in_array($reader->localName, ['url', 'sitemap'], true)) {
                    $entryDepth = null;
                }
                continue;
            }
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }
            $name = $reader->localName; // ignores prefixes such as <ns0:url>
            if ($type === null && in_array($name, ['urlset', 'sitemapindex'], true)) {
                $type = $name;
            } elseif (($name === 'url' || $name === 'sitemap') && $entryDepth === null) {
                $entryDepth = $reader->depth;
            } elseif ($name === 'loc' && $entryDepth !== null && $reader->depth === $entryDepth + 1) {
                $loc = trim($reader->readString());
                if ($loc !== '') {
                    $locs[] = $loc;
                }
            }
        }
        $reader->close();

        return ['type' => $type, 'locs' => $locs];
    }
}
