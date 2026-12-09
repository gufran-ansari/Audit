<?php
 
namespace App\Modules\Reports;
 
use App\Services\AuthorizationService;
 
/**
 * Report Service
 * 
 * Business logic for creating, managing, and generating reports.
 */
class ReportService
{
    private ReportRepository $repository;
    private ReportGenerator $generator;
    private AuthorizationService $authorizationService;
 
    public function __construct()
    {
        $this->repository = new ReportRepository();
        $this->generator = new ReportGenerator();
        $this->authorizationService = AuthorizationService::getInstance();
    }

/**
     * Get or create a report for a project.
     */
    public function getOrCreate(int $projectId, string $projectName): array
    {
        if (!$this->authorizationService->canAccessProject($projectId)) {
            return [];
        }
        
        $report = $this->repository->findByProject($projectId);
 
        if ($report) {
            return $report;
        }
 
        // Plain INSERT: reports has two unique keys (project_id, report_slug), so an
        // upsert could silently update another project's row on a slug collision.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $this->repository->create($projectId, $this->generateSlug($projectName), 'private');
                break;
            } catch (\Exception $e) {
                // Slug collision or a concurrent create for this project: re-check, retry.
                if ($this->repository->findByProject($projectId)) {
                    break;
                }
            }
        }

        return $this->repository->findByProject($projectId) ?? [];
    }
 
    /**
     * Get report by slug (for public access).
     * Returns null if report doesn't exist or is private.
     */
    public function getPublicReport(string $slug): ?array
    {
        $report = $this->repository->findBySlug($slug);
 
        if (!$report) {
            return null;
        }
 
        if ($report['visibility'] !== 'public') {
            return null;
        }
 
        return $report;
    }
 
    /**
     * Get report by slug regardless of visibility (for admin preview).
     * Requires ownership check for private reports.
     */
    public function getReportBySlug(string $slug): ?array
    {
        $report = $this->repository->findBySlug($slug);
        
        if (!$report) {
            return null;
        }

        // An inactive project's report link stops working for everyone but a Super Admin
        if (($report['project_status'] ?? 'active') !== 'active'
            && !$this->authorizationService->bypassesInactiveLock()) {
            return null;
        }
        
        // If public, allow access
        if ($report['visibility'] === 'public') {
            return $report;
        }
        
        // For private reports, check ownership
        if (!$this->authorizationService->canAccessReportBySlug($slug)) {
            return null;
        }
        
        return $report;
    }
 
    /**
     * Generate report data for a project.
     */
    public function generateData(int $projectId): array
    {
        if (!$this->authorizationService->canAccessProject($projectId)) {
            return [];
        }
        
        $report = $this->repository->findByProject($projectId);
        if ($report) {
            $this->repository->touchGenerated((int) $report['id']);
        }
 
        return $this->generator->generate($projectId);
    }
 
    /**
     * Generate data for a report row that the caller already obtained through
     * getPublicReport() (public) or getReportBySlug() (public or owned), so no
     * login is required for public reports.
     */
    public function generateForReport(array $report, int $pageLimit = 500): array
    {
        $this->repository->touchGenerated((int) $report['id']);
        return $this->generator->generate((int) $report['project_id'], $pageLimit);
    }

    /**
     * Set report visibility.
     */
    public function setVisibility(int $projectId, string $visibility): bool
    {
        if (!$this->authorizationService->canAccessProject($projectId)) {
            return false;
        }
        
        $report = $this->repository->findByProject($projectId);
        if (!$report) {
            return false;
        }
 
        return $this->repository->updateVisibility((int) $report['id'], $visibility);
    }
 
    /**
     * Update report slug.
     */
    public function updateSlug(int $projectId, string $newSlug): bool
    {
        if (!$this->authorizationService->canAccessProject($projectId)) {
            return false;
        }
        
        $report = $this->repository->findByProject($projectId);
        if (!$report) {
            return false;
        }
 
        $newSlug = $this->sanitizeSlug($newSlug);
        if (empty($newSlug)) {
            return false;
        }
 
        return $this->repository->updateSlug((int) $report['id'], $newSlug);
    }

    /**
     * Generate a URL-friendly slug from project name.
     */
    private function generateSlug(string $name): string
    {
        $slug = strtolower(trim($name));
        $slug = preg_replace('/[^a-z0-9\s-]/', '', $slug);
        $slug = preg_replace('/[\s-]+/', '-', $slug);
        $slug = trim($slug, '-');
        $slug = substr($slug, 0, 40);

        // Random suffix: public reports are reachable by slug alone, so it must
        // not be guessable (64 bits).
        $suffix = bin2hex(random_bytes(8));

        return $slug . '-' . $suffix;
    }

    /**
     * Sanitize a user-provided slug.
     */
    private function sanitizeSlug(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9-]/', '', $slug);
        $slug = preg_replace('/-+/', '-', $slug);
        $slug = trim($slug, '-');
        return substr($slug, 0, 100);
    }
}
