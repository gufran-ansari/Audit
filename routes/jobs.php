<?php
/**
 * Job Routes
 * 
 * Handles background job management and worker invocation.
 * Actions:
 *   - create: Create a new audit job (returns to UI immediately)
 *   - process: Process the next queued job (called by cron/worker)
 *   - run: Process a specific job
 *   - status: Get job status
 *   - list: List jobs for a project
 *   - pause: Pause a running job
 *   - cancel: Cancel/fail a job
 *   - logs: Get job logs
 */

require_once __DIR__ . '/../app/bootstrap.php';

use App\Middleware\ApiAuthMiddleware;
use App\Services\ActivityLogService;
use App\Services\AuthService;
use App\Services\AuthorizationService;
use App\Services\JobService;
use App\Services\ModuleRegistry;
use App\Jobs\JobProcessor;
use App\Modules\WordOccurrenceAudit\WordOccurrenceValidator;

// Cron runs cron/process_jobs.php from the CLI and calls JobProcessor directly.
// Every HTTP request must pass CSRF; request headers (User-Agent, X-Cron) are
// client-controlled and must not switch it off.
$isApiRequest = strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false || strpos($_SERVER['REQUEST_URI'] ?? '', '/api?') !== false;
$isCronRequest = php_sapi_name() === 'cli';

$activityLog = ActivityLogService::getInstance();

// Use new ApiAuthMiddleware for consistent API authentication
$apiAuth = new ApiAuthMiddleware([
    'auth' => true,
    'csrf' => !$isCronRequest, // Disable CSRF for cron requests
    'api' => $isApiRequest
]);
$apiAuth->handle();

$authorizationService = AuthorizationService::getInstance();

$action = input('action', 'list');
$method = isMethod('POST') ? 'POST' : 'GET';

$jobService = new JobService();

switch ($action) {
    case 'create':
        handleCreate($jobService);
        break;

    case 'process':
        // Require POST for process action (mutates job queue state)
        if ($method !== 'POST') {
            jsonResponse(['error' => 'Method not allowed. Use POST.'], 405);
        }
        handleProcess();
        break;

    case 'run':
        handleRun();
        break;

    case 'status':
        handleStatus($jobService);
        break;

    case 'list':
        handleList($jobService);
        break;

    case 'counts':
        handleCounts($jobService);
        break;

    case 'active':
        handleActive();
        break;

    case 'pause':
        handlePause($jobService);
        break;

    case 'cancel':
        handleCancel($jobService);
        break;

    case 'logs':
        handleLogs($jobService);
        break;

    case 'resume':
        handleResume();
        break;

    case 'resume_all':
        handleResumeAll();
        break;

    case 'retry':
        handleRetry();
        break;

    case 'retry_stats':
        handleRetryStats();
        break;

    case 'recoverable':
        handleRecoverable();
        break;

    default:
        jsonResponse(['error' => 'Invalid action'], 400);
}

// ─── HANDLERS ──────────────────────────────────────────────────

function handleCreate(JobService $jobService): void
{
    global $activityLog;
    
    if (!isMethod('POST')) {
        jsonResponse(['error' => 'Method not allowed'], 405);
        return;
    }

    $projectId = (int) input('project_id');
    if (!$projectId) {
        jsonResponse(['error' => 'Project ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessProject($projectId)) {
        jsonResponse(['error' => 'Project not found'], 404);
        return;
    }

    // Parse module keys
    $modulesInput = input('modules');
    if (is_string($modulesInput)) {
        $moduleKeys = array_filter(array_map('trim', explode(',', $modulesInput)));
    } elseif (is_array($modulesInput)) {
        $moduleKeys = $modulesInput;
    } else {
        jsonResponse(['error' => 'Modules are required'], 400);
        return;
    }

    // Validate module keys
    $moduleKeys = array_values(array_filter($moduleKeys, fn($k) => ModuleRegistry::exists($k)));
    if (empty($moduleKeys)) {
        jsonResponse(['error' => 'No valid modules selected'], 400);
        return;
    }

    // Build module params
    $moduleParams = [];
    if (in_array('word', $moduleKeys, true)) {
        $keywordInput = input('keyword');
        $validator = new WordOccurrenceValidator();
        $keywords = $validator->parseKeywords($keywordInput);
        if (empty($keywords)) {
            jsonResponse(['error' => 'Keywords required for Word Occurrence audit'], 400);
            return;
        }
        $moduleParams['word'] = ['keywords' => $keywords];
    }

    // The staging check needs the site's staging address: it cannot be guessed
    if (in_array('staging', $moduleKeys, true)) {
        $hosts = \App\Modules\StagingAudit\StagingAuditProcessor::parseHosts(input('staging_urls', ''));
        if (empty($hosts)) {
            jsonResponse(['error' => 'Enter your staging URL to run the Staging check'], 400);
            return;
        }
        $moduleParams['staging'] = ['hosts' => $hosts];
    }

    // Serialise check-then-create so a double click cannot queue two jobs
    if (!$jobService->lockProject($projectId)) {
        jsonResponse(['error' => 'Project is busy, please retry.'], 409);
        return;
    }

    try {
        // Check if project already has running jobs
        if ($jobService->isProjectBusy($projectId)) {
            jsonResponse(['error' => 'Project already has running or queued jobs. Wait for them to finish.'], 422);
            return;
        }

        // Get user
        $authService = new AuthService();
        $user = $authService->user();
        $userId = $user['id'] ?? null;

        // Create the job
        $batchSize = (int) (input('batch_size') ?: \App\Services\SettingsService::getBatchSize());
        $job = $jobService->createJob($projectId, $moduleKeys, [
            'module_params' => !empty($moduleParams) ? $moduleParams : null,
            'user_id' => $userId,
            'batch_size' => max(1, min(100, $batchSize)),
            'max_retries' => \App\Services\SettingsService::getMaxRetries(),
        ]);
    } finally {
        $jobService->unlockProject($projectId);
    }

    $activityLog->log(
        'job_created',
        "Audit job created for project",
        $projectId,
        ['modules' => $moduleKeys, 'batch_size' => $job['batch_size'], 'total_pages' => $job['total_pages']],
        'job',
        $job['id']
    );

    jsonResponse([
        'success' => true,
        'message' => 'Audit job created and queued',
        'job' => $job,
    ]);
}

function handleProcess(): void
{
    global $activityLog;
    
    // Increase time limit for background processing
    set_time_limit(120);

    // Release the session lock: processing can take ~55s and would otherwise
    // block every other request from this browser (UI polling, navigation).
    session_write_close();

    $processor = new JobProcessor();
    $processor->setMaxExecutionSeconds(55);

    $jobId = $processor->processNext();

    if ($jobId === null) {
        jsonResponse([
            'success' => true,
            'message' => 'No jobs to process',
            'job_id' => null,
        ]);
    } else {
        global $authorizationService;
        $jobService = new JobService();
        // The queue is shared; only return details of a job the caller can access.
        $job = $authorizationService->canAccessJob($jobId) ? $jobService->getById($jobId) : null;
        if ($job === null) {
            $jobId = null;
        }

        if ($job) {
            $activityLog->log(
                'job_processed',
                "Job batch processed",
                $job['project_id'],
                ['job_id' => $jobId, 'status' => $job['status'], 'progress' => $job['progress_percent']],
                'job',
                $jobId
            );
        }

        jsonResponse([
            'success' => true,
            'message' => 'Processed job batch',
            'job_id' => $jobId,
            'job' => $job,
        ]);
    }
}

function handleRun(): void
{
    global $activityLog;
    
    if (!isMethod('POST')) {
        jsonResponse(['error' => 'Method not allowed'], 405);
        return;
    }

    $jobId = (int) input('job_id');
    if (!$jobId) {
        jsonResponse(['error' => 'Job ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessJob($jobId)) {
        jsonResponse(['error' => 'Job not found'], 404);
        return;
    }

    set_time_limit(120);
    session_write_close();

    $processor = new JobProcessor();
    $processor->setMaxExecutionSeconds(55);

    $result = $processor->runJob($jobId);

    $jobService = new JobService();
    $job = $jobService->getById($jobId);

    if ($job) {
        $activityLog->log(
            'job_run',
            "Job run completed",
            $job['project_id'],
            ['job_id' => $jobId, 'status' => $job['status'], 'progress' => $job['progress_percent']],
            'job',
            $jobId
        );
    }

    jsonResponse([
        'success' => true,
        'job' => $job,
    ]);
}

function handleStatus(JobService $jobService): void
{
    $jobId = (int) input('job_id');
    if (!$jobId) {
        jsonResponse(['error' => 'Job ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessJob($jobId)) {
        jsonResponse(['error' => 'Job not found'], 404);
        return;
    }

    $job = $jobService->getById($jobId);
    if (!$job) {
        jsonResponse(['error' => 'Job not found'], 404);
        return;
    }

    jsonResponse([
        'success' => true,
        'job' => $job,
    ]);
}

function handleList(JobService $jobService): void
{
    $projectId = (int) input('project_id');
    if (!$projectId) {
        jsonResponse(['error' => 'Project ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessProject($projectId)) {
        jsonResponse(['error' => 'Project not found'], 404);
        return;
    }

    $jobs = $jobService->getByProject($projectId);

    jsonResponse([
        'success' => true,
        'jobs' => $jobs,
    ]);
}

function handleCounts(JobService $jobService): void
{
    $projectId = (int) input('project_id');
    if (!$projectId) {
        jsonResponse(['error' => 'Project ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessProject($projectId)) {
        jsonResponse(['error' => 'Project not found'], 404);
        return;
    }

    $counts = $jobService->getStatusCounts($projectId);

    jsonResponse([
        'success' => true,
        'counts' => $counts,
    ]);
}

function handlePause(JobService $jobService): void
{
    global $activityLog;

    if (!isMethod('POST')) {
        jsonResponse(['error' => 'Method not allowed'], 405);
        return;
    }

    $jobId = (int) input('job_id');
    if (!$jobId) {
        jsonResponse(['error' => 'Job ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessJob($jobId)) {
        jsonResponse(['error' => 'Job not found'], 404);
        return;
    }

    $success = $jobService->pauseJob($jobId);

    if ($success) {
        $job = $jobService->getById($jobId);
        if ($job) {
            $activityLog->log(
                'job_paused',
                "Job paused by user",
                $job['project_id'],
                ['job_id' => $jobId],
                'job',
                $jobId
            );
        }
    }

    jsonResponse([
        'success' => $success,
        'message' => $success ? 'Job paused' : 'Could not pause job (may not be running)',
    ]);
}

function handleCancel(JobService $jobService): void
{
    global $activityLog;
    
    if (!isMethod('POST')) {
        jsonResponse(['error' => 'Method not allowed'], 405);
        return;
    }

    $jobId = (int) input('job_id');
    if (!$jobId) {
        jsonResponse(['error' => 'Job ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessJob($jobId)) {
        jsonResponse(['error' => 'Job not found'], 404);
        return;
    }

    // Get job details before cancellation for logging
    $job = $jobService->getById($jobId);
    $projectId = $job ? $job['project_id'] : null;

    $success = $jobService->failJob($jobId, 'Cancelled by user');

    if ($success && $job) {
        $activityLog->log(
            'job_cancelled',
            "Job cancelled by user",
            $projectId,
            ['job_id' => $jobId],
            'job',
            $jobId
        );
    }

    jsonResponse([
        'success' => $success,
        'message' => $success ? 'Job cancelled' : 'Could not cancel job',
    ]);
}

function handleLogs(JobService $jobService): void
{
    $jobId = (int) input('job_id');
    if (!$jobId) {
        jsonResponse(['error' => 'Job ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessJob($jobId)) {
        jsonResponse(['error' => 'Job not found'], 404);
        return;
    }

    $logs = $jobService->getLogs($jobId);

    jsonResponse([
        'success' => true,
        'logs' => $logs,
    ]);
}

// ─── RETRY & RESUME HANDLERS ───────────────────────────────────

function handleResume(): void
{
    global $activityLog;
    
    if (!isMethod('POST')) {
        jsonResponse(['error' => 'Method not allowed'], 405);
        return;
    }

    $jobId = (int) input('job_id');
    if (!$jobId) {
        jsonResponse(['error' => 'Job ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessJob($jobId)) {
        jsonResponse(['error' => 'Job not found'], 404);
        return;
    }

    // Get job details before resume for logging
    $jobService = new JobService();
    $job = $jobService->getById($jobId);
    $projectId = $job ? $job['project_id'] : null;

    $resumeService = new \App\Services\ResumeService();
    $success = $resumeService->resumeJob($jobId);

    if ($success && $job) {
        $activityLog->log(
            'job_resumed',
            "Job resumed and re-queued",
            $projectId,
            ['job_id' => $jobId],
            'job',
            $jobId
        );
    }

    jsonResponse([
        'success' => $success,
        'message' => $success ? 'Job resumed and re-queued' : 'Could not resume job',
    ]);
}

function handleResumeAll(): void
{
    global $activityLog;
    
    if (!isMethod('POST')) {
        jsonResponse(['error' => 'Method not allowed'], 405);
        return;
    }

    $projectId = (int) input('project_id');
    if (!$projectId) {
        jsonResponse(['error' => 'Project ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessProject($projectId)) {
        jsonResponse(['error' => 'Project not found or access denied'], 404);
        return;
    }

    $resumeService = new \App\Services\ResumeService();
    $count = $resumeService->resumeAllInterrupted($projectId);

    if ($count > 0) {
        $activityLog->log(
            'jobs_resumed_bulk',
            "{$count} interrupted job(s) resumed for project",
            $projectId,
            ['resumed_count' => $count],
            'job',
            null
        );
    }

    jsonResponse([
        'success' => true,
        'message' => "{$count} job(s) resumed",
        'resumed_count' => $count,
    ]);
}

function handleRetry(): void
{
    global $activityLog;
    
    if (!isMethod('POST')) {
        jsonResponse(['error' => 'Method not allowed'], 405);
        return;
    }

    $projectId = (int) input('project_id');
    if (!$projectId) {
        jsonResponse(['error' => 'Project ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessProject($projectId)) {
        jsonResponse(['error' => 'Project not found or access denied'], 404);
        return;
    }

    // Parse modules
    $modulesInput = input('modules');
    if (is_string($modulesInput)) {
        $moduleKeys = array_filter(array_map('trim', explode(',', $modulesInput)));
    } elseif (is_array($modulesInput)) {
        $moduleKeys = $modulesInput;
    } else {
        jsonResponse(['error' => 'Modules are required'], 400);
        return;
    }

    $moduleKeys = array_values(array_filter($moduleKeys, fn($k) => \App\Services\ModuleRegistry::exists($k)));
    if (empty($moduleKeys)) {
        jsonResponse(['error' => 'No valid modules selected'], 400);
        return;
    }

    // Build module params for word module
    $moduleParams = null;
    if (in_array('word', $moduleKeys, true)) {
        $keywordInput = input('keyword');
        if ($keywordInput) {
            $validator = new \App\Modules\WordOccurrenceAudit\WordOccurrenceValidator();
            $keywords = $validator->parseKeywords($keywordInput);
            if (!empty($keywords)) {
                $moduleParams = ['word' => ['keywords' => $keywords]];
            }
        }
    }
    if (in_array('staging', $moduleKeys, true)) {
        $hosts = \App\Modules\StagingAudit\StagingAuditProcessor::parseHosts(input('staging_urls', ''));
        if ($hosts) {
            $moduleParams = ($moduleParams ?? []) + ['staging' => ['hosts' => $hosts]];
        }
    }

    $authService = new \App\Services\AuthService();
    $user = $authService->user();

    $resumeService = new \App\Services\ResumeService();
    $job = $resumeService->createRetryJob($projectId, $moduleKeys, [
        'user_id' => $user['id'] ?? null,
        'module_params' => $moduleParams,
    ]);

    if (!$job) {
        jsonResponse([
            'success' => true,
            'message' => 'No pages need retrying',
            'job' => null,
        ]);
        return;
    }

    $activityLog->log(
        'job_retry_created',
        "Retry job created for project",
        $projectId,
        ['modules' => $moduleKeys, 'original_job_id' => $job['id']],
        'job',
        $job['id']
    );

    jsonResponse([
        'success' => true,
        'message' => 'Retry job created',
        'job' => $job,
    ]);
}

function handleRetryStats(): void
{
    $projectId = (int) input('project_id');
    if (!$projectId) {
        jsonResponse(['error' => 'Project ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessProject($projectId)) {
        jsonResponse(['error' => 'Project not found or access denied'], 404);
        return;
    }

    $retryService = new \App\Services\RetryService();
    $stats = $retryService->getRetryStats($projectId);
    $errorTypes = $retryService->getErrorTypeStats($projectId);

    jsonResponse([
        'success' => true,
        'stats' => $stats,
        'error_types' => $errorTypes,
    ]);
}

function handleRecoverable(): void
{
    $projectId = (int) input('project_id');
    if (!$projectId) {
        jsonResponse(['error' => 'Project ID is required'], 400);
        return;
    }

    global $authorizationService;
    if (!$authorizationService->canAccessProject($projectId)) {
        jsonResponse(['error' => 'Project not found or access denied'], 404);
        return;
    }

    $resumeService = new \App\Services\ResumeService();
    $info = $resumeService->hasRecoverableWork($projectId);

    jsonResponse([
        'success' => true,
        'recoverable' => $info,
    ]);
}

/**
 * Running and queued jobs across every project the caller can see.
 * Drives the background-activity indicator in the top bar.
 */
function handleActive(): void
{
    global $authorizationService;
    $ids = $authorizationService->getAccessibleProjectIds();
    if (empty($ids)) {
        jsonResponse(['success' => true, 'jobs' => []]);
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $rows = \Database\Database::getInstance()->query(
        "SELECT aj.id, aj.project_id, aj.status, aj.processed_pages, aj.total_pages, aj.selected_modules,
                p.project_name, p.uuid AS project_uuid
         FROM audit_jobs aj INNER JOIN projects p ON p.id = aj.project_id
         WHERE aj.status IN ('queued', 'processing') AND aj.project_id IN ($ph)
         ORDER BY aj.created_at ASC LIMIT 10",
        array_values($ids)
    ) ?: [];
    foreach ($rows as &$row) {
        $row['selected_modules'] = json_decode($row['selected_modules'] ?? '[]', true) ?: [];
        $row['progress_percent'] = (int) $row['total_pages'] > 0
            ? round(((int) $row['processed_pages'] / (int) $row['total_pages']) * 100, 1) : 0;
    }
    jsonResponse(['success' => true, 'jobs' => $rows]);
}
