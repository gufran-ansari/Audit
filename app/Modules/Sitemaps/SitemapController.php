<?php

namespace App\Modules\Sitemaps;

use App\Middleware\ApiAuthMiddleware;
use App\Services\ActivityLogService;

/**
 * Sitemap Controller
 * 
 * Handles HTTP requests for sitemap management
 */
class SitemapController
{
    private $service;
    private $apiAuth;
    private $activityLog;

    public function __construct()
    {
        $this->service = new SitemapService();
        $this->apiAuth = new ApiAuthMiddleware(['auth' => true, 'csrf' => true, 'api' => true]);
        $this->activityLog = ActivityLogService::getInstance();
    }

    /**
     * Handle sitemap requests
     */
    public function handle(): void
    {
        // Protect all routes with API auth middleware (includes CSRF for mutating requests)
        $this->apiAuth->handle();

        $action = input('action', 'list');

        // Changing a project's structure is reserved for Super Admins

        if (in_array($action, ['discover', 'add', 'delete', 'revalidate', 'disable', 'enable'], true)) {

            requireSuperAdmin();

        }
        $method = isMethod('POST') ? 'POST' : 'GET';

        switch ($action) {
            case 'discover':
                if ($method === 'POST') {
                    $this->discoverSitemaps();
                } else {
                    jsonResponse(['error' => 'Method not allowed'], 405);
                }
                break;
            
            case 'add':
                if ($method === 'POST') {
                    $this->addSitemap();
                } else {
                    jsonResponse(['error' => 'Method not allowed'], 405);
                }
                break;
            
            case 'list':
                $this->listSitemaps();
                break;
            
            case 'view':
                $this->viewSitemap();
                break;
            
            case 'delete':
                if ($method === 'POST') {
                    $this->deleteSitemap();
                } else {
                    jsonResponse(['error' => 'Method not allowed'], 405);
                }
                break;
            
            case 'revalidate':
                if ($method === 'POST') {
                    $this->revalidateSitemap();
                } else {
                    jsonResponse(['error' => 'Method not allowed'], 405);
                }
                break;
            
            case 'stats':
                $this->getSitemapStats();
                break;
            
            case 'disable':
                if ($method === 'POST') {
                    $this->disableSitemap();
                } else {
                    jsonResponse(['error' => 'Method not allowed'], 405);
                }
                break;
            
            case 'enable':
                if ($method === 'POST') {
                    $this->enableSitemap();
                } else {
                    jsonResponse(['error' => 'Method not allowed'], 405);
                }
                break;
            
            default:
                jsonResponse(['error' => 'Invalid action'], 400);
        }
    }

    /**
     * Discover sitemaps automatically
     */
    private function discoverSitemaps(): void
    {
        $projectId = (int)input('project_id');

        if (!$projectId) {
            jsonResponse(['error' => 'Project ID is required'], 400);
            return;
        }

        $result = $this->service->discoverSitemaps($projectId);

        if ($result['success']) {
            $this->activityLog->log(
                'sitemap_discovered',
                "Discovered {$result['count']} sitemap(s) for project",
                $projectId,
                ['count' => $result['count'], 'sitemaps' => array_column($result['sitemaps'], 'sitemap_url')],
                'sitemap',
                null
            );

            // Fetch every page right away, following sitemap indexes
            $import = $this->importAll($projectId, $result['sitemaps']);

            jsonResponse([
                'success' => true,
                'message' => 'Sitemaps discovered and imported',
                'sitemaps' => $result['sitemaps'],
                'count' => $result['count'],
                'import' => $import,
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'error' => $result['error']
            ], 404);
        }
    }

    /**
     * Add sitemap manually
     */
    private function addSitemap(): void
    {
        $projectId = (int)input('project_id');
        $sitemapUrl = input('sitemap_url');

        if (!$projectId) {
            jsonResponse(['error' => 'Project ID is required'], 400);
            return;
        }

        if (!$sitemapUrl) {
            jsonResponse(['error' => 'Sitemap URL is required'], 400);
            return;
        }

        $result = $this->service->addSitemap($projectId, $sitemapUrl, 'manual');

        if ($result['success']) {
            $sitemap = $result['sitemap'];
            $this->activityLog->log(
                'sitemap_added',
                "Sitemap added: {$sitemapUrl}",
                $projectId,
                ['url' => $sitemapUrl, 'type' => 'manual'],
                'sitemap',
                $sitemap['id']
            );
            
            // Fetch every page right away, following sitemap indexes
            $import = $this->importAll($projectId, [$sitemap]);

            jsonResponse([
                'success' => true,
                'message' => 'Sitemap added and imported',
                'sitemap' => $sitemap,
                'import' => $import,
            ], 201);
        } else {
            jsonResponse([
                'success' => false,
                'error' => $result['error']
            ], 422);
        }
    }

    /**
     * List sitemaps for a project
     */
    private function listSitemaps(): void
    {
        $projectId = (int)input('project_id');

        if (!$projectId) {
            jsonResponse(['error' => 'Project ID is required'], 400);
            return;
        }

        $sitemaps = $this->service->getProjectSitemaps($projectId);

        jsonResponse([
            'success' => true,
            'sitemaps' => $sitemaps
        ]);
    }

    /**
     * View single sitemap
     */
    private function viewSitemap(): void
    {
        $sitemapId = (int)input('sitemap_id');

        if (!$sitemapId) {
            jsonResponse(['error' => 'Sitemap ID is required'], 400);
            return;
        }

        $sitemap = $this->service->getSitemap($sitemapId);

        if (!$sitemap) {
            jsonResponse(['error' => 'Sitemap not found'], 404);
            return;
        }

        jsonResponse([
            'success' => true,
            'sitemap' => $sitemap
        ]);
    }

    /**
     * Delete sitemap
     */
    private function deleteSitemap(): void
    {
        $sitemapId = (int)input('sitemap_id');

        if (!$sitemapId) {
            jsonResponse(['error' => 'Sitemap ID is required'], 400);
            return;
        }

        // Get sitemap details before deletion for logging
        $sitemap = $this->service->getSitemap($sitemapId);
        $sitemapUrl = $sitemap ? $sitemap['url'] : "ID {$sitemapId}";
        $projectId = $sitemap ? $sitemap['project_id'] : null;

        $result = $this->service->deleteSitemap($sitemapId);

        if ($result['success']) {
            $this->activityLog->log(
                'sitemap_deleted',
                "Sitemap removed: {$sitemapUrl}",
                $projectId,
                ['url' => $sitemapUrl],
                'sitemap',
                $sitemapId
            );
            
            jsonResponse([
                'success' => true,
                'message' => $result['message']
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'error' => $result['error']
            ], 404);
        }
    }

    /**
     * Re-validate sitemap
     */
    private function revalidateSitemap(): void
    {
        $sitemapId = (int)input('sitemap_id');

        if (!$sitemapId) {
            jsonResponse(['error' => 'Sitemap ID is required'], 400);
            return;
        }

        $result = $this->service->revalidateSitemap($sitemapId);

        if ($result['success']) {
            $sitemap = $result['sitemap'];
            $this->activityLog->log(
                'sitemap_revalidated',
                "Sitemap re-validated: {$sitemap['url']}",
                $sitemap['project_id'],
                ['url' => $sitemap['url']],
                'sitemap',
                $sitemap['id']
            );
            
            jsonResponse([
                'success' => true,
                'message' => 'Sitemap re-validated successfully',
                'sitemap' => $sitemap
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'error' => $result['error']
            ], 422);
        }
    }

    /**
     * Get sitemap statistics
     */
    private function getSitemapStats(): void
    {
        $projectId = (int)input('project_id');

        if (!$projectId) {
            jsonResponse(['error' => 'Project ID is required'], 400);
            return;
        }

        $stats = $this->service->getSitemapStats($projectId);

        jsonResponse([
            'success' => true,
            'stats' => $stats
        ]);
    }

    /**
     * Disable sitemap
     */
    private function disableSitemap(): void
    {
        $sitemapId = (int)input('sitemap_id');

        if (!$sitemapId) {
            jsonResponse(['error' => 'Sitemap ID is required'], 400);
            return;
        }

        $sitemap = $this->service->getSitemap($sitemapId);
        $sitemapUrl = $sitemap ? $sitemap['url'] : "ID {$sitemapId}";
        $projectId = $sitemap ? $sitemap['project_id'] : null;

        $result = $this->service->disableSitemap($sitemapId);

        if ($result['success']) {
            $this->activityLog->log(
                'sitemap_disabled',
                "Sitemap disabled: {$sitemapUrl}",
                $projectId,
                ['url' => $sitemapUrl],
                'sitemap',
                $sitemapId
            );
            
            jsonResponse([
                'success' => true,
                'message' => $result['message']
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'error' => $result['error']
            ], 404);
        }
    }

    /**
     * Enable sitemap
     */
    private function enableSitemap(): void
    {
        $sitemapId = (int)input('sitemap_id');

        if (!$sitemapId) {
            jsonResponse(['error' => 'Sitemap ID is required'], 400);
            return;
        }

        $sitemap = $this->service->getSitemap($sitemapId);
        $sitemapUrl = $sitemap ? $sitemap['url'] : "ID {$sitemapId}";
        $projectId = $sitemap ? $sitemap['project_id'] : null;

        $result = $this->service->enableSitemap($sitemapId);

        if ($result['success']) {
            $this->activityLog->log(
                'sitemap_enabled',
                "Sitemap enabled: {$sitemapUrl}",
                $projectId,
                ['url' => $sitemapUrl],
                'sitemap',
                $sitemapId
            );
            
            jsonResponse([
                'success' => true,
                'message' => $result['message']
            ]);
        } else {
            jsonResponse([
                'success' => false,
                'error' => $result['error']
            ], 404);
        }
    }

    /**
     * Import pages from the given sitemaps. Indexes go first; their child
     * sitemaps are imported by the index import, so they are not repeated.
     *
     * @return array{imported:int, duplicates:int, invalid:int, sitemaps:int, failed:int, errors:string[]}
     */
    private function importAll(int $projectId, array $sitemaps): array
    {
        @set_time_limit(300);
        // Release the session lock so the rest of the UI stays usable meanwhile
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        usort($sitemaps, fn($a, $b) => ($b['sitemap_type'] === 'sitemap_index') <=> ($a['sitemap_type'] === 'sitemap_index'));

        $pages = new \App\Modules\Pages\PageService();
        $repo = new SitemapRepository();
        $totals = ['imported' => 0, 'duplicates' => 0, 'invalid' => 0, 'sitemaps' => 0, 'failed' => 0, 'errors' => []];

        foreach ($sitemaps as $sitemap) {
            $fresh = $repo->findById((int) $sitemap['id']);
            if (!$fresh || ($fresh['status'] ?? '') !== 'validated') {
                continue;
            }
            // Already imported as a child of an index earlier in this loop
            if (!empty($fresh['last_imported_at']) && strtotime($fresh['last_imported_at']) >= time() - 600 && $fresh['sitemap_type'] !== 'sitemap_index') {
                continue;
            }

            $result = $pages->importFromSitemap((int) $fresh['id']);
            if (empty($result['success'])) {
                $totals['failed']++;
                $totals['errors'][] = $fresh['sitemap_url'] . ': ' . ($result['error'] ?? 'import failed');
                continue;
            }
            $totals['imported'] += (int) ($result['imported'] ?? 0);
            $totals['duplicates'] += (int) ($result['duplicates'] ?? 0);
            $totals['invalid'] += (int) ($result['invalid'] ?? 0);
            $totals['sitemaps'] += 1 + (int) ($result['nested_sitemaps'] ?? 0);
            $totals['failed'] += (int) ($result['failed_sitemaps'] ?? 0);
        }

        if ($totals['imported'] > 0) {
            $this->activityLog->log('urls_imported', "Imported {$totals['imported']} URL(s) from sitemaps", $projectId, $totals, 'sitemap', null);
        }

        return $totals;
    }
}
