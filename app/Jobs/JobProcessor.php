<?php

namespace App\Jobs;

use App\Services\JobService;
use App\Services\PageFetchService;
use App\Services\ModuleRegistry;
use App\Modules\Pages\PageRepository;

/**
 * Job Processor
 * 
 * Processes audit jobs in batches. Designed for shared hosting:
 * - Works within PHP time limits via batch processing
 * - Sends heartbeats to indicate liveness
 * - Saves progress after each batch so work is never lost
 * - Can be invoked by cron or triggered via HTTP (worker endpoint)
 *
 * Usage:
 *   $processor = new JobProcessor();
 *   $processor->processNext();   // Process one batch of the next queued job
 *   $processor->runJob($jobId);  // Process a specific job to completion
 */
class JobProcessor
{
    private JobService $jobService;
    private PageFetchService $fetchService;
    private PageRepository $pageRepository;

    /** Max seconds to run before yielding (prevents timeout on shared hosting) */
    private int $maxExecutionSeconds = 55;

    public function __construct()
    {
        $this->jobService = new JobService();
        $this->fetchService = new PageFetchService();
        $this->pageRepository = new PageRepository();
    }

    /**
     * Set max execution time (for environments with shorter limits).
     */
    public function setMaxExecutionSeconds(int $seconds): void
    {
        $this->maxExecutionSeconds = max(10, $seconds);
    }

    /**
     * Pick up and process the next queued job.
     * Returns the job ID processed, or null if nothing queued.
     */
    public function processNext(): ?int
    {
        // First, detect and mark any interrupted jobs (worker died mid-batch)
        $this->jobService->markAllInterrupted();

        // Resume them automatically unless disabled in config/audit.php
        if (\App\Services\SettingsService::get('background.resumable', true)) {
            $this->jobService->requeueInterrupted();
        }

        // Get next job
        $job = $this->jobService->getNextQueued();

        if (!$job) {
            return null;
        }

        $jobId = (int) $job['id'];

        // Claim the job
        if (!$this->jobService->startJob($jobId)) {
            return null; // Another worker grabbed it
        }

        return $this->executeJob($jobId, $job);
    }

    /**
     * Run a specific job (must be in 'queued' or 'processing' state).
     */
    public function runJob(int $jobId): ?int
    {
        // Callers authorise access; the worker itself may run without a session.
        $job = $this->jobService->getByIdInternal($jobId);

        if (!$job) {
            return null;
        }

        // Only a queued job can be claimed. A 'processing' job already has a
        // worker; running it again would process the same pages twice.
        if ($job['status'] !== 'queued' || !$this->jobService->startJob($jobId)) {
            return null;
        }

        return $this->executeJob($jobId, $job);
    }

    /**
     * Core execution loop for a job.
     * Processes pages in batches, updating progress and heartbeat.
     */
    private function executeJob(int $jobId, array $job): int
    {
        $projectId = (int) $job['project_id'];
        $modules = $job['selected_modules'];
        $moduleParams = $job['module_params'] ?? [];
        $batchSize = (int) ($job['batch_size'] ?: \App\Services\SettingsService::getBatchSize());
        $jobType = $job['job_type'] ?? 'audit';
        $lastPageId = $job['last_page_id'] ? (int) $job['last_page_id'] : 0;
        $processedPages = (int) $job['processed_pages'];
        $successCount = (int) $job['success_count'];
        $failedCount = (int) $job['failed_count'];

        // Resolve modules through registry
        $resolvedModules = ModuleRegistry::resolve($modules);

        if (empty($resolvedModules)) {
            $this->jobService->failJob($jobId, 'No valid modules in job');
            return $jobId;
        }

        // Instantiate processors and repositories
        $processors = [];
        $repositories = [];
        foreach (array_keys($resolvedModules) as $key) {
            $processors[$key] = ModuleRegistry::makeProcessor($key);
            $repositories[$key] = ModuleRegistry::makeRepository($key);
        }

        $startTime = time();

        $this->jobService->log($jobId, 'info', 'Processing started', [
            'batch_size' => $batchSize,
            'resume_after_page_id' => $lastPageId,
        ]);

        try {
            while (true) {
                // Check execution time limit
                if ((time() - $startTime) >= $this->maxExecutionSeconds) {
                    $this->jobService->log($jobId, 'info', 'Yielding due to time limit', [
                        'processed_so_far' => $processedPages,
                    ]);
                    // Save progress and re-queue so the next invocation continues
                    $this->jobService->updateProgress($jobId, $processedPages, $successCount, $failedCount, $lastPageId);
                    $this->jobService->requeueJob($jobId);
                    return $jobId;
                }

                // Stop if the user paused/cancelled the job since the last batch
                if ($this->jobService->getStatus($jobId) !== 'processing') {
                    $this->jobService->updateProgress($jobId, $processedPages, $successCount, $failedCount, $lastPageId);
                    $this->jobService->log($jobId, 'info', 'Worker stopped: job is no longer processing');
                    return $jobId;
                }

                // Fetch next batch of pages (ordered by ID, after last_page_id)
                $batch = $jobType === 'retry'
                    ? $this->getRetryPageBatch($projectId, array_keys($resolvedModules), $lastPageId, $batchSize)
                    : $this->getPageBatch($projectId, $lastPageId, $batchSize);

                if (empty($batch)) {
                    // All pages processed
                    break;
                }

                // Process the batch
                foreach ($batch as $page) {
                    $pageId = (int) $page['id'];
                    $url = $page['original_url'];

                    // Check time limit inside inner loop too
                    if ((time() - $startTime) >= $this->maxExecutionSeconds) {
                        $this->jobService->updateProgress($jobId, $processedPages, $successCount, $failedCount, $lastPageId);
                        $this->jobService->requeueJob($jobId);
                        return $jobId;
                    }

                    // Fetch page (a fetcher exception is a page error, not a job failure)
                    try {
                        $fetchResult = $this->fetchService->fetch($url);
                    } catch (\Throwable $e) {
                        $fetchResult = ['success' => false, 'error' => 'Fetch failed: ' . $e->getMessage()];
                    }
                    $pageHadError = false;

                    if (!$fetchResult['success']) {
                        // Store error result for each module
                        foreach (array_keys($resolvedModules) as $key) {
                            $errorResult = ['status' => 'ERROR', 'error' => $fetchResult['error'] ?? 'Fetch failed'];
                            $this->safeStoreResult($repositories[$key], $pageId, $key, $errorResult, $moduleParams);
                        }
                        $pageHadError = true;
                    } else {
                        $html = $fetchResult['html'];

                        // Run each module
                        foreach (array_keys($resolvedModules) as $key) {
                            try {
                                if ($key === 'word') {
                                    $keywords = $moduleParams['word']['keywords'] ?? [];
                                    $result = $processors[$key]->processHtml($html, $keywords);
                                } elseif ($key === 'staging') {
                                    $result = $processors[$key]->processHtml($html, $moduleParams['staging']['hosts'] ?? []);
                                } else {
                                    $result = $processors[$key]->processHtml($html);
                                }

                                $this->safeStoreResult($repositories[$key], $pageId, $key, $result, $moduleParams);

                                if (($result['status'] ?? '') === 'ERROR') {
                                    $pageHadError = true;
                                }
                            } catch (\Throwable $e) {
                                $this->safeStoreResult($repositories[$key], $pageId, $key, [
                                    'status' => 'ERROR',
                                    'error' => $e->getMessage(),
                                ], $moduleParams);
                                $pageHadError = true;
                            }
                        }
                    }

                    // Free memory
                    $this->fetchService->forget($url);

                    // Reflect the outcome on the page row (page stats read page_status)
                    $this->pageRepository->updateStatus($pageId, $pageHadError ? 'failed' : 'completed');

                    $processedPages++;
                    $lastPageId = $pageId;

                    if ($pageHadError) {
                        $failedCount++;
                    } else {
                        $successCount++;
                    }
                }

                // Update progress after each batch + heartbeat
                $this->jobService->updateProgress($jobId, $processedPages, $successCount, $failedCount, $lastPageId);
            }

            // Job completed
            $this->jobService->updateProgress($jobId, $processedPages, $successCount, $failedCount, $lastPageId);
            $this->jobService->completeJob($jobId);

            // Public report data is cached for a couple of minutes; refresh it now
            try {
                (new \App\Modules\Reports\ReportDataLoader())->invalidate($projectId);
            } catch (\Throwable $e) {
                logMessage('JobProcessor: report cache invalidation failed - ' . $e->getMessage(), 'warning');
            }

            $this->jobService->log($jobId, 'info', 'Job completed', [
                'total_processed' => $processedPages,
                'success' => $successCount,
                'failed' => $failedCount,
            ]);

        } catch (\Throwable $e) {
            $this->jobService->updateProgress($jobId, $processedPages, $successCount, $failedCount, $lastPageId);
            $this->jobService->failJob($jobId, $e->getMessage());
        }

        return $jobId;
    }

    /**
     * Store a result; a failing save (e.g. bad data) marks this page/module as
     * ERROR instead of aborting the whole job.
     */
    private function safeStoreResult(object $repository, int $pageId, string $key, array $result, array $moduleParams): void
    {
        try {
            $this->storeResult($repository, $pageId, $key, $result, $moduleParams);
        } catch (\Throwable $e) {
            logMessage("JobProcessor: failed to store {$key} result for page {$pageId}: " . $e->getMessage(), 'error');
            if (($result['status'] ?? '') !== 'ERROR') {
                $this->storeResult($repository, $pageId, $key, [
                    'status' => 'ERROR',
                    'error' => 'Could not save result: ' . $e->getMessage(),
                ], $moduleParams);
            }
        }
    }

    /**
     * Pages with retryable failures (for job_type 'retry'), ordered by ID.
     */
    private function getRetryPageBatch(int $projectId, array $moduleKeys, int $afterId, int $batchSize): array
    {
        $names = [];
        $params = ['project_id' => $projectId, 'after_id' => $afterId, 'limit' => $batchSize];
        foreach (array_values($moduleKeys) as $i => $key) {
            $module = ModuleRegistry::getByKey($key);
            if ($module) {
                $names[] = ":m{$i}";
                $params["m{$i}"] = $module['module_name'];
            }
        }
        if (empty($names)) {
            return [];
        }

        $db = \Database\Database::getInstance();
        return $db->query(
            "SELECT DISTINCT pp.id, pp.original_url FROM project_pages pp
             INNER JOIN page_retry_tracking prt ON prt.project_page_id = pp.id
             WHERE pp.project_id = :project_id
               AND pp.url_status = 'active'
               AND pp.id > :after_id
               AND prt.module_name IN (" . implode(',', $names) . ")
               AND prt.status IN ('retry_pending', 'retry_failed')
               AND prt.retry_count < prt.max_retries
             ORDER BY pp.id ASC
             LIMIT :limit",
            $params
        ) ?: [];
    }

    /**
     * Get a batch of pages ordered by ID, starting after $afterId.
     */
    private function getPageBatch(int $projectId, int $afterId, int $batchSize): array
    {
        $db = \Database\Database::getInstance();

        $query = "SELECT id, original_url FROM project_pages
                  WHERE project_id = :project_id 
                  AND url_status = 'active'
                  AND id > :after_id
                  ORDER BY id ASC
                  LIMIT :limit";

        return $db->query($query, [
            'project_id' => $projectId,
            'after_id' => $afterId,
            'limit' => $batchSize,
        ]) ?: [];
    }

    /**
     * Store a module result via the module's repository.
     * Also records failures in retry tracking and marks resolved on success.
     */
    private function storeResult(object $repository, int $pageId, string $key, array $result, array $moduleParams): void
    {
        if (!method_exists($repository, 'saveResult')) {
            return;
        }

        // Add module-specific defaults for error cases
        if ($result['status'] === 'ERROR') {
            switch ($key) {
                case 'word':
                    $result['keywords'] = $moduleParams['word']['keywords'] ?? [];
                    $result['total_occurrences'] = 0;
                    $result['keyword_results'] = [];
                    $result['locations'] = [];
                    $result['snippets'] = [];
                    break;
                case 'lorem':
                    $result['keywords_found'] = $result['keywords_found'] ?? [];
                    $result['total_occurrences'] = $result['total_occurrences'] ?? 0;
                    break;
                case 'staging':
                    $result['staging_urls'] = $result['staging_urls'] ?? [];
                    $result['total_occurrences'] = $result['total_occurrences'] ?? 0;
                    break;
                case 'faq':
                    $result['has_faq_schema'] = $result['has_faq_schema'] ?? false;
                    break;
            }
        }

        $repository->saveResult($pageId, $result);

        // Track failures/successes in retry system
        $module = \App\Services\ModuleRegistry::getByKey($key);
        $moduleName = $module ? $module['module_name'] : $key;

        try {
            $retryService = new \App\Services\RetryService();

            if ($result['status'] === 'ERROR') {
                $retryService->recordFailure($pageId, $moduleName, $result['error'] ?? 'Unknown error');
            } else {
                $retryService->markResolved($pageId, $moduleName);
            }
        } catch (\Throwable $e) {
            // Retry tracking is non-critical
            logMessage("JobProcessor: retry tracking error - " . $e->getMessage(), 'warning');
        }
    }
}
