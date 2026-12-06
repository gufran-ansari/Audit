<?php
/**
 * Report Management Routes (admin, auth-protected)
 */

require_once __DIR__ . '/../app/bootstrap.php';

use App\Modules\Reports\ReportController;

$controller = new ReportController();
$controller->handle();
