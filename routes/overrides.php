<?php
/**
 * Override API Routes (admin, auth-protected)
 */

require_once __DIR__ . '/../app/bootstrap.php';

use App\Modules\Overrides\OverrideController;

$controller = new OverrideController();
$controller->handle();
