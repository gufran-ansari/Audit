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

        $inEntry = false;
        while (@$reader->read()) {
            if ($reader->nodeType !== \XMLReader::ELEMENT) {
                if ($reader->nodeType === \XMLReader::END_ELEMENT && in_array($reader->localName, ['url', 'sitemap'], true)) {
                    $inEntry = false;
                }
                continue;
            }
            // localName ignores namespace prefixes such as <ns0:url>
            $name = $reader->localName;
            if ($type === null && in_array($name, ['urlset', 'sitemapindex'], true)) {
                $type = $name;
            } elseif ($name === 'url' || $name === 'sitemap') {
                $inEntry = true;
            } elseif ($name === 'loc' && $inEntry) {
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
