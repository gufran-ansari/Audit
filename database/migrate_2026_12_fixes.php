<?php
/**
 * Migration: schema fixes for existing deployments (December 2026).
 *
 * Fresh installs get these from database/install.sql. Run once on a database
 * created before this change:  php database/migrate_2026_12_fixes.php
 *
 *  1. notification_reads table (per-user read state for broadcast notifications)
 *  2. override_history.override_id nullable + ON DELETE SET NULL, so removing an
 *     override no longer deletes its own history
 *  3. project_pages.last_seen_at no longer bumps on every row update
 *  4. activity_log table (if missing) via migrate_phase14_activity_log.php
 *  5. security monitoring settings (if missing) via migrate_security_monitoring.php
 *
 * Idempotent: safe to run more than once.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';

// All steps live in App\Services\SchemaUpgrader (also used by /upgrade.php).
foreach ((new \App\Services\SchemaUpgrader())->run() as $line) {
    echo $line, "\n";
}
