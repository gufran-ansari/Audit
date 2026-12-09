<?php
 
namespace App\Modules\Pages;
 
use App\Modules\Sitemaps\SitemapService;
use App\Modules\Sitemaps\SitemapRepository;
use App\Services\AuthorizationService;
use App\Services\SecureUrlFetcher;
 
/**
 * Page Service
 * 
 * Handles URL extraction, normalization, and import
 */
class PageService
{
    private $repository;
    private $validator;
    private $sitemapService;
    private $sitemapRepository;
    private SecureUrlFetcher $fetcher;
    private $authorizationService;
 
    // Memory limit for XML processing (in bytes)
    private $memoryLimit = 50 * 1024 * 1024; // 50MB
 
    public function __construct()
    {
        $this->repository = new PageRepository();
        $this->validator = new PageValidator();
        $this->sitemapService = new SitemapService();
        $this->sitemapRepository = new SitemapRepository();
        $this->authorizationService = AuthorizationService::getInstance();
        $this->fetcher = new SecureUrlFetcher(
            timeout: 60,
            connectTimeout: 10,
            maxRedirects: 5,
            userAgent: \App\Services\SettingsService::getUserAgent(),
            maxContentLength: 50 * 1024 * 1024 // sitemaps may be up to 50MB (protocol limit)
        );
    }

    /**
     * Import URLs from a sitemap
     */
    public function importFromSitemap(int $sitemapId): array
    {
        if (!$this->authorizationService->canAccessSitemap($sitemapId)) {
            return [
                'success' => false,
                'error' => 'Sitemap not found'
            ];
        }

        $sitemap = $this->sitemapRepository->findById($sitemapId);
        
        if (!$sitemap) {
            return [
                'success' => false,
                'error' => 'Sitemap not found'
            ];
        }

        if (($sitemap['sitemap_status'] ?? 'active') === 'disabled') {
            return [
                'success' => false,
                'error' => 'This sitemap is disabled for imports'
            ];
        }

        // Check sitemap type
        if ($sitemap['sitemap_type'] === 'sitemap_index') {
            return $this->importFromSitemapIndex($sitemapId, $sitemap['sitemap_url'], $sitemap['project_id']);
        }

        // A row saved as a plain sitemap can turn out to be an index (the site
        // changed, or it was stored before index detection worked): follow it.
        $body = $this->fetchUrl($sitemap['sitemap_url']);
        if ($body !== false && \App\Helpers\SitemapXml::parse($body)['type'] === 'sitemapindex') {
            $this->sitemapRepository->update($sitemapId, ['sitemap_type' => 'sitemap_index']);
            return $this->importFromSitemapIndex($sitemapId, $sitemap['sitemap_url'], (int) $sitemap['project_id']);
        }

        // Extract URLs from regular sitemap
        $extraction = $this->extractUrlsFromSitemap($sitemap['sitemap_url']);

        if (!$extraction['success']) {
            return [
                'success' => false,
                'error' => $extraction['error']
            ];
        }

        // Import URLs
        $result = $this->importUrls($sitemap['project_id'], $sitemapId, $extraction['urls']);

        // Update sitemap total_urls count and last_imported_at
        $this->sitemapRepository->update($sitemapId, [
            'total_urls' => $result['imported'] + $result['duplicates'],
            'last_imported_at' => date('Y-m-d H:i:s')
        ]);

        return [
            'success' => true,
            'imported' => $result['imported'],
            'duplicates' => $result['duplicates'],
            'invalid' => $result['invalid'],
            'total_processed' => $result['total_processed']
        ];
    }

    /** Safety limits for sitemap index recursion */
    private const MAX_INDEX_DEPTH = 3;
    private const MAX_NESTED_SITEMAPS = 1000;

    /**
     * Import URLs from a sitemap index, following nested indexes.
     * Sitemaps already known are re-imported (importUrls() skips duplicates),
     * so new URLs and previously failed nested sitemaps are picked up.
     */
    private function importFromSitemapIndex(int $sitemapIndexId, string $indexUrl, int $projectId): array
    {
        $totals = ['imported' => 0, 'duplicates' => 0, 'invalid' => 0, 'nested' => 0, 'failed' => 0];
        $visited = [$indexUrl => true];

        $extraction = $this->extractSitemapsFromIndex($indexUrl);
        if (!$extraction['success']) {
            return ['success' => false, 'error' => $extraction['error']];
        }

        $this->importNestedSitemaps($projectId, $extraction['sitemaps'], 1, $visited, $totals);

        $this->sitemapRepository->update($sitemapIndexId, [
            'total_urls' => $totals['imported'] + $totals['duplicates'],
            'last_imported_at' => date('Y-m-d H:i:s')
        ]);

        return [
            'success' => true,
            'imported' => $totals['imported'],
            'duplicates' => $totals['duplicates'],
            'invalid' => $totals['invalid'],
            'nested_sitemaps' => $totals['nested'],
            'failed_sitemaps' => $totals['failed'],
            'total_processed' => $totals['imported'] + $totals['duplicates'] + $totals['invalid']
        ];
    }

    private function importNestedSitemaps(int $projectId, array $sitemapUrls, int $depth, array &$visited, array &$totals): void
    {
        foreach ($sitemapUrls as $nestedUrl) {
            if (isset($visited[$nestedUrl]) || count($visited) > self::MAX_NESTED_SITEMAPS) {
                continue;
            }
            $visited[$nestedUrl] = true;

            $row = $this->sitemapRepository->findByUrl($projectId, $nestedUrl);
            if ($row && ($row['sitemap_status'] ?? 'active') === 'disabled') {
                continue; // user disabled imports from this sitemap
            }
            $nestedId = $row ? (int) $row['id'] : (int) $this->sitemapRepository->create([
                'project_id' => $projectId,
                'sitemap_url' => $nestedUrl,
                'sitemap_type' => 'nested_sitemap',
                'status' => 'discovered',
                'discovered_from' => 'sitemap_index',
                'total_urls' => 0,
                'last_fetched_at' => date('Y-m-d H:i:s')
            ]);
            if (!$nestedId) {
                continue;
            }
            $totals['nested']++;

            $body = $this->fetchUrl($nestedUrl);
            $parsed = $body === false ? ['type' => null, 'locs' => []] : \App\Helpers\SitemapXml::parse($body);

            if ($parsed['type'] === 'sitemapindex') {
                $this->sitemapRepository->updateStatus($nestedId, 'validated');
                if ($depth < self::MAX_INDEX_DEPTH) {
                    $this->importNestedSitemaps($projectId, $parsed['locs'], $depth + 1, $visited, $totals);
                }
                continue;
            }

            if ($parsed['type'] !== 'urlset') {
                $totals['failed']++;
                $this->sitemapRepository->updateStatus($nestedId, $body === false ? 'unreachable' : 'invalid');
                continue;
            }

            $result = $this->importUrls($projectId, $nestedId, $parsed['locs']);
            $totals['imported'] += $result['imported'];
            $totals['duplicates'] += $result['duplicates'];
            $totals['invalid'] += $result['invalid'];

            $this->sitemapRepository->update($nestedId, [
                'total_urls' => $result['imported'] + $result['duplicates'],
                'last_imported_at' => date('Y-m-d H:i:s')
            ]);
            $this->sitemapRepository->updateStatus($nestedId, 'validated');
        }
    }

    /**
     * Extract URLs from sitemap XML
     */
    private function extractUrlsFromSitemap(string $sitemapUrl): array
    {
        try {
            $xmlContent = $this->fetchUrl($sitemapUrl);
            if ($xmlContent === false) {
                return ['success' => false, 'error' => 'Failed to fetch sitemap'];
            }

            $parsed = \App\Helpers\SitemapXml::parse($xmlContent);
            if ($parsed['type'] === null) {
                return ['success' => false, 'error' => 'Not a valid sitemap (no <urlset> or <sitemapindex>)'];
            }
            if ($parsed['type'] === 'sitemapindex') {
                return ['success' => false, 'error' => 'This is a sitemap index; re-validate the sitemap so it is imported as an index'];
            }

            return ['success' => true, 'urls' => $parsed['locs']];
        } catch (\Throwable $e) {
            logMessage("Failed to extract URLs from sitemap $sitemapUrl: " . $e->getMessage(), 'error');
            return ['success' => false, 'error' => 'Failed to parse sitemap'];
        }
    }

    /**
     * Extract sitemap URLs from sitemap index
     */
    private function extractSitemapsFromIndex(string $indexUrl): array
    {
        try {
            $xmlContent = $this->fetchUrl($indexUrl);
            if ($xmlContent === false) {
                return ['success' => false, 'error' => 'Failed to fetch sitemap index'];
            }

            $parsed = \App\Helpers\SitemapXml::parse($xmlContent);
            if ($parsed['type'] !== 'sitemapindex') {
                return ['success' => false, 'error' => 'Not a valid sitemap index'];
            }

            return ['success' => true, 'sitemaps' => $parsed['locs']];
        } catch (\Throwable $e) {
            logMessage("Failed to extract sitemaps from index $indexUrl: " . $e->getMessage(), 'error');
            return ['success' => false, 'error' => 'Failed to parse sitemap index'];
        }
    }

    /**
     * Import URLs into database
     */
    private function importUrls(int $projectId, int $sitemapId, array $urls): array
    {
        $imported = 0;
        $duplicates = 0;
        $invalid = 0;
        
        $pagesToInsert = [];

        foreach ($urls as $url) {
            // Validate URL
            if (!$this->validator->validateUrl($url)) {
                $invalid++;
                continue;
            }

            // Normalize URL
            $normalizedUrl = $this->validator->normalizeUrl($url);
            
            // Generate hash
            $urlHash = $this->validator->generateUrlHash($normalizedUrl);

            // Check if already exists
            if ($this->repository->exists($projectId, $urlHash)) {
                $duplicates++;
                // Update last_seen_at for existing URL
                $existing = $this->repository->findByUrlHash($projectId, $urlHash);
                if ($existing) {
                    $this->repository->updateLastSeen($existing['id']);
                }
                continue;
            }

            // Add to batch insert
            $pagesToInsert[] = [
                'project_id' => $projectId,
                'sitemap_id' => $sitemapId,
                'original_url' => $url,
                'normalized_url' => $normalizedUrl,
                'url_hash' => $urlHash,
                'page_status' => 'pending'
            ];

            // Batch insert every 100 records for performance
            if (count($pagesToInsert) >= 100) {
                $inserted = $this->repository->batchInsert($pagesToInsert);
                $imported += $inserted;
                $pagesToInsert = [];
            }
        }

        // Insert remaining
        if (!empty($pagesToInsert)) {
            $inserted = $this->repository->batchInsert($pagesToInsert);
            $imported += $inserted;
        }

        return [
            'imported' => $imported,
            'duplicates' => $duplicates,
            'invalid' => $invalid,
            'total_processed' => count($urls)
        ];
    }

/**
     * Get all pages for a project
     */
    public function getProjectPages(int $projectId, int $page = 1, int $perPage = 50, array $filters = []): array
    {
        if (!$this->authorizationService->canAccessProject($projectId)) {
            return ['pages' => [], 'pagination' => ['current_page' => $page, 'per_page' => $perPage, 'total' => 0, 'total_pages' => 0]];
        }
        
        $pages = $this->repository->getByProject($projectId, $page, $perPage, $filters);
        $total = $this->repository->getTotalCount($projectId, $filters);

        return [
            'pages' => $pages,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => ceil($total / $perPage)
            ]
        ];
    }
 
    /**
     * Search pages
     */
    public function searchPages(int $projectId, string $searchTerm, int $page = 1, int $perPage = 50): array
    {
        if (!$this->authorizationService->canAccessProject($projectId)) {
            return ['pages' => [], 'search_term' => $searchTerm];
        }
        
        $pages = $this->repository->search($projectId, $searchTerm, $page, $perPage);
        
        return [
            'pages' => $pages,
            'search_term' => $searchTerm
        ];
    }
 
    /**
     * Get page statistics
     */
    public function getPageStats(int $projectId): array
    {
        if (!$this->authorizationService->canAccessProject($projectId)) {
            return ['total_pages' => 0, 'unique_pages' => 0, 'pending' => 0, 'processing' => 0, 'completed' => 0, 'failed' => 0];
        }
        
        return $this->repository->getStats($projectId);
    }
 
    /**
     * Delete page
     */
    public function deletePage(int $pageId): array
    {
        if (!$this->authorizationService->canAccessPage($pageId)) {
            return [
                'success' => false,
                'error' => 'Page not found or access denied'
            ];
        }
        
        $page = $this->repository->findById($pageId);
        
        if (!$page) {
            return [
                'success' => false,
                'error' => 'Page not found'
            ];
        }
 
        $deleted = $this->repository->delete($pageId);
 
        if (!$deleted) {
            return [
                'success' => false,
                'error' => 'Failed to delete page'
            ];
        }
 
        return [
            'success' => true,
            'message' => 'Page deleted successfully'
        ];
    }

    /**
     * Fetch URL content
     */
    private function fetchUrl(string $url): string|false
    {
        $result = $this->fetcher->fetch($url);

        if (!$result['success']) {
            logMessage("Failed to fetch URL $url: " . $result['error'], 'warning');
            return false;
        }

        return \App\Helpers\SitemapXml::decode((string) $result['html']);
    }
}
