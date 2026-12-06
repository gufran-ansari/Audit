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

use Database\Database;

$db = Database::getInstance();
$pdo = $db->getConnection();

$hasColumn = function (string $table, string $column) use ($db): bool {
    $r = $db->query(
        "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
        [$table, $column]
    );
    return (int) ($r[0]['cnt'] ?? 0) > 0;
};

// 1. username + phone
if (!$hasColumn('users', 'username')) {
    $pdo->exec("ALTER TABLE `users` ADD COLUMN `username` VARCHAR(60) NULL AFTER `id`");
    $taken = [];
    foreach ($db->query("SELECT id, email FROM users ORDER BY id") as $u) {
        $base = strtolower(preg_replace('/[^a-z0-9._-]/i', '', strstr($u['email'], '@', true) ?: 'user')) ?: 'user';
        $name = $base;
        for ($i = 2; isset($taken[$name]); $i++) {
            $name = $base . $i;
        }
        $taken[$name] = true;
        $db->execute("UPDATE users SET username = ? WHERE id = ?", [$name, $u['id']]);
    }
    $pdo->exec("ALTER TABLE `users` MODIFY `username` VARCHAR(60) NOT NULL, ADD UNIQUE KEY `uniq_username` (`username`)");
    echo "Added users.username.\n";
}
if (!$hasColumn('users', 'phone')) {
    $pdo->exec("ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(30) NULL AFTER `email`");
    echo "Added users.phone.\n";
}

// 2. roles
$roleCol = $db->query(
    "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'"
);
if ($roleCol && strpos($roleCol[0]['COLUMN_TYPE'], "'admin'") !== false) {
    $pdo->exec("ALTER TABLE `users` MODIFY `role` ENUM('super_admin','admin','user') NOT NULL DEFAULT 'user'");
    $pdo->exec("UPDATE `users` SET `role` = 'user' WHERE `role` = 'admin'");
    $pdo->exec("ALTER TABLE `users` MODIFY `role` ENUM('super_admin','user') NOT NULL DEFAULT 'user'");
    echo "Roles are now super_admin / user.\n";
}

// 3. tables
$pdo->exec("CREATE TABLE IF NOT EXISTS `project_users` (
    `project_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `assigned_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`project_id`, `user_id`),
    INDEX `idx_user` (`user_id`),
    FOREIGN KEY (`project_id`) REFERENCES `projects`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`assigned_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS `password_resets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user` (`user_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS `user_otps` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `purpose` VARCHAR(40) NOT NULL,
    `code_hash` VARCHAR(255) NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user_purpose` (`user_id`, `purpose`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// 4. keep existing access, then make the super admin the owner of every project
$super = $db->query("SELECT id FROM users WHERE role = 'super_admin' ORDER BY id LIMIT 1");
if ($super) {
    $superId = (int) $super[0]['id'];
    $assigned = $db->execute(
        "INSERT IGNORE INTO project_users (project_id, user_id, assigned_by)
         SELECT p.id, p.created_by, ? FROM projects p
         INNER JOIN users u ON u.id = p.created_by AND u.role = 'user'",
        [$superId]
    );
    $reowned = $db->execute(
        "UPDATE projects p INNER JOIN users u ON u.id = p.created_by AND u.role = 'user'
         SET p.created_by = ?",
        [$superId]
    );
    echo "Assigned {$assigned} project(s) to their creators; {$reowned} re-owned by super admin.\n";
}

// 5. email settings
$mail = [
    ['mail_host', '', 'text', 'SMTP server, e.g. smtp.hostinger.com'],
    ['mail_port', '587', 'number', 'SMTP port: 587 (TLS) or 465 (SSL)'],
    ['mail_encryption', 'tls', 'select', 'tls, ssl or none'],
    ['mail_username', '', 'text', 'SMTP username (usually the mailbox address)'],
    ['mail_password', '', 'password', 'SMTP password'],
    ['mail_from_address', '', 'text', 'Sender address for password resets and codes'],
    ['mail_from_name', 'Audit withGufran', 'text', 'Sender name'],
];
foreach ($mail as [$key, $value, $type, $desc]) {
    $db->execute(
        "INSERT IGNORE INTO settings (setting_key, category, setting_value, setting_type, description)
         VALUES (?, 'mail', ?, ?, ?)",
        [$key, $value, $type, $desc]
    );
}

echo "Done.\n";
