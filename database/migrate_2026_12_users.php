<?php
/**
 * Migration: users, roles and project assignments (December 2026).
 *
 * Fresh installs get these from database/install.sql. On an existing
 * database run once (after migrate_2026_12_fixes.php):
 *
 *   php database/migrate_2026_12_users.php
 *
 *  1. users.username (filled from the email address) and users.phone
 *  2. roles become super_admin / user (existing 'admin' accounts -> 'user')
 *  3. project_users, password_resets, user_otps tables
 *  4. existing projects created by a user are assigned to that user, and
 *     every project is re-owned by the first super admin
 *  5. email (SMTP) settings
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
