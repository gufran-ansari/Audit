<?php

namespace App\Modules\MetaAudit;

use App\Services\SecureUrlFetcher;

/**
 * Meta Audit Processor
 * 
 * Processes HTML and extracts meta information
 */
class MetaAuditProcessor
{
    // Length thresholds
    private const TITLE_MIN = 30;
    private const TITLE_MAX = 60;
    private const DESC_MIN = 120;
    private const DESC_MAX = 160;

    /**
     * Fetch and process URL for meta audit
     */
    public function process(string $url): array
    {
        $fetcher = new SecureUrlFetcher();
        $result = $fetcher->fetch($url);

        if (!$result['success']) {
            return [
                'status' => 'ERROR',
                'title' => null,
                'title_length' => 0,
                'title_status' => 'error',
                'meta_description' => null,
                'description_length' => 0,
                'description_status' => 'error',
                'og_image' => null,
                'error' => $result['error'] ?? 'Failed to fetch URL'
            ];
        }

        return $this->processHtml($result['html']);
    }

    /**
     * Process pre-fetched HTML for meta audit.
     * Used by the orchestration layer to share a single fetch across modules.
     */
    public function processHtml(string $html): array
    {
        try {
            // Extract meta information
            $title = $this->extractTitle($html);
            $metaDescription = $this->extractMetaDescription($html);
            $ogImage = $this->extractOgImage($html);

            // Validate title
            $titleStatus = $this->validateTitle($title);

            // Validate meta description
            $descriptionStatus = $this->validateDescription($metaDescription);

            // Determine overall status (a missing share image is a warning)
            $status = $this->determineOverallStatus($titleStatus, $descriptionStatus);
            $imageStatus = $ogImage ? 'valid' : 'missing';
            if ($status === 'PASS' && $imageStatus === 'missing') {
                $status = 'WARNING';
            }

            return [
                'status' => $status,
                'title' => $title,
                'title_length' => mb_strlen($title ?? ''),
                'title_status' => $titleStatus,
                'meta_description' => $metaDescription,
                'description_length' => mb_strlen($metaDescription ?? ''),
                'description_status' => $descriptionStatus,
                'og_image' => $ogImage,
                'image_status' => $imageStatus,
                'error' => null
            ];

        } catch (\Exception $e) {
            logMessage("Meta Audit processing error: " . $e->getMessage(), 'error');

            return [
                'status' => 'ERROR',
                'title' => null,
                'title_length' => 0,
                'title_status' => 'error',
                'meta_description' => null,
                'description_length' => 0,
                'description_status' => 'error',
                'og_image' => null,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Extract page title
     */
    private function extractTitle(string $html): ?string
    {
        libxml_use_internal_errors(true);
        
        $dom = new \DOMDocument();
        \App\Helpers\HtmlDom::load($dom, $html);
        
        libxml_clear_errors();

        $titleElements = $dom->getElementsByTagName('title');
        
        if ($titleElements->length > 0) {
            $title = trim($titleElements->item(0)->textContent);
            return !empty($title) ? $title : null;
        }

        return null;
    }

    /**
     * Extract meta description
     */
    private function extractMetaDescription(string $html): ?string
    {
        libxml_use_internal_errors(true);
        
        $dom = new \DOMDocument();
        \App\Helpers\HtmlDom::load($dom, $html);
        
        libxml_clear_errors();

        $metaTags = $dom->getElementsByTagName('meta');
        
        foreach ($metaTags as $meta) {
            $name = $meta->getAttribute('name');
            
            if (strtolower($name) === 'description') {
                $content = trim($meta->getAttribute('content'));
                return !empty($content) ? $content : null;
            }
        }

        return null;
    }

    /**
     * Extract Open Graph image
     */
    private function extractOgImage(string $html): ?string
    {
        libxml_use_internal_errors(true);
        
        $dom = new \DOMDocument();
        \App\Helpers\HtmlDom::load($dom, $html);
        
        libxml_clear_errors();

        // Social preview image, in order of preference. Sites use property= or
        // name= interchangeably, so both are checked.
        $found = [];
        foreach ($dom->getElementsByTagName('meta') as $meta) {
            $key = strtolower(trim($meta->getAttribute('property') ?: $meta->getAttribute('name')));
            $content = trim($meta->getAttribute('content'));
            if ($content !== '' && in_array($key, ['og:image', 'og:image:secure_url', 'og:image:url', 'twitter:image', 'twitter:image:src'], true)) {
                $found[$key] = $found[$key] ?? $content;
            }
        }
        foreach (['og:image', 'og:image:secure_url', 'og:image:url', 'twitter:image', 'twitter:image:src'] as $key) {
            if (!empty($found[$key])) {
                return $found[$key];
            }
        }
        foreach ($dom->getElementsByTagName('link') as $link) {
            if (strtolower(trim($link->getAttribute('rel'))) === 'image_src' && trim($link->getAttribute('href')) !== '') {
                return trim($link->getAttribute('href'));
            }
        }

        return null;
    }

    /**
     * Validate title
     */
    private function validateTitle(?string $title): string
    {
        if (empty($title)) {
            return 'missing';
        }

        $length = mb_strlen($title);

        if ($length < self::TITLE_MIN) {
            return 'too_short';
        }

        if ($length > self::TITLE_MAX) {
            return 'too_long';
        }

        return 'valid';
    }

    /**
     * Validate meta description
     */
    private function validateDescription(?string $description): string
    {
        if (empty($description)) {
            return 'missing';
        }

        $length = mb_strlen($description);

        if ($length < self::DESC_MIN) {
            return 'too_short';
        }

        if ($length > self::DESC_MAX) {
            return 'too_long';
        }

        return 'valid';
    }

    /**
     * Determine overall status based on title and description validation
     */
    private function determineOverallStatus(string $titleStatus, string $descriptionStatus): string
    {
        // ERROR if both missing
        if ($titleStatus === 'error' || $descriptionStatus === 'error') {
            return 'ERROR';
        }

        // FAIL if title is missing
        if ($titleStatus === 'missing') {
            return 'FAIL';
        }

        // FAIL if description is missing
        if ($descriptionStatus === 'missing') {
            return 'FAIL';
        }

        // WARNING if either too short or too long
        if (in_array($titleStatus, ['too_short', 'too_long']) || 
            in_array($descriptionStatus, ['too_short', 'too_long'])) {
            return 'WARNING';
        }

        // PASS if both valid
        return 'PASS';
    }

    /**
     * Validate result data
     */
    public function validateResult(array $result): bool
    {
        return isset($result['status']) 
            && isset($result['title_status']) 
            && isset($result['description_status'])
            && in_array($result['status'], ['PASS', 'WARNING', 'FAIL', 'ERROR']);
    }
}
