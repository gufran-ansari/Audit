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

use Database\Database;

$db = Database::getInstance();
$pdo = $db->getConnection();

$tableExists = function (string $table) use ($db): bool {
    $r = $db->query(
        "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
        [$table]
    );
    return (int) ($r[0]['cnt'] ?? 0) > 0;
};

// 1. notification_reads
if (!$tableExists('notification_reads')) {
    $pdo->exec("CREATE TABLE `notification_reads` (
        `notification_id` INT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `read_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`notification_id`, `user_id`),
        FOREIGN KEY (`notification_id`) REFERENCES `notifications`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "Created notification_reads.\n";
}

// 2. override_history FK -> SET NULL
$fk = $db->query(
    "SELECT rc.CONSTRAINT_NAME AS name, rc.DELETE_RULE AS rule
     FROM information_schema.REFERENTIAL_CONSTRAINTS rc
     JOIN information_schema.KEY_COLUMN_USAGE k
       ON k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME AND k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
     WHERE rc.CONSTRAINT_SCHEMA = DATABASE() AND k.TABLE_NAME = 'override_history'
       AND k.COLUMN_NAME = 'override_id'"
);
if ($fk && $fk[0]['rule'] !== 'SET NULL') {
    $name = str_replace('`', '', $fk[0]['name']);
    $pdo->exec("ALTER TABLE `override_history` DROP FOREIGN KEY `{$name}`");
    $pdo->exec("ALTER TABLE `override_history` MODIFY `override_id` INT UNSIGNED NULL");
    $pdo->exec("ALTER TABLE `override_history` ADD CONSTRAINT `fk_override_history_override`
                FOREIGN KEY (`override_id`) REFERENCES `page_manual_overrides`(`id`) ON DELETE SET NULL");
    echo "override_history.override_id now ON DELETE SET NULL.\n";
}

// 3. last_seen_at without ON UPDATE
$col = $db->query(
    "SELECT EXTRA FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'project_pages' AND COLUMN_NAME = 'last_seen_at'"
);
if ($col && stripos($col[0]['EXTRA'] ?? '', 'on update') !== false) {
    $pdo->exec("ALTER TABLE `project_pages` MODIFY `last_seen_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
    echo "project_pages.last_seen_at no longer auto-updates.\n";
}

// 4 + 5. Older one-off migrations (each is idempotent)
if (!$tableExists('activity_log')) {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/migrate_phase14_activity_log.php'));
}
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/migrate_security_monitoring.php'));

echo "Done.\n";
