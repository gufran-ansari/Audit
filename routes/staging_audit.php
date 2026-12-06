<?php
/**
 * Staging Audit Routes
 * 
 * Handles staging URL audit module requests
 */

require_once __DIR__ . '/../app/bootstrap.php';

use App\Modules\StagingAudit\StagingAuditController;

$controller = new StagingAuditController();
$controller->handle();
