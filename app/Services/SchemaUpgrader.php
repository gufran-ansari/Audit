<?php

namespace App\Services;

use Database\Database;

/**
 * Brings an existing database up to the current schema. Every step is
 * idempotent, so it is safe to run repeatedly. Used by:
 *   - upgrade.php (Super Admin button, for hosts without SSH)
 *   - php database/migrate_2026_12_fixes.php / migrate_2026_12_users.php
 *
 * Steps:
 *   1. create any table from database/install.sql that does not exist
 *   2. users: username, phone, roles super_admin/user
 *   3. override_history keeps rows when an override is removed
 *   4. project_pages.last_seen_at stops auto-updating
 *   5. projects created by a user are assigned to them, owned by a super admin
 *   6. add any default settings that are missing (never overwrites values)
 */
class SchemaUpgrader
{
    private $db;
    private $pdo;
    private array $log = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->pdo = $this->db->getConnection();
    }

    /**
     * Cheap check used to show the "upgrade needed" banner.
     */
    public function needsUpgrade(): bool
    {
        try {
            $tables = $this->db->query(
                "SELECT COUNT(*) AS cnt FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name IN ('project_users','password_resets','user_otps','notification_reads','activity_log')"
            );
            if ((int) ($tables[0]['cnt'] ?? 0) < 5) {
                return true;
            }
            $cols = $this->db->query(
                "SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME IN ('username','phone','role')"
            ) ?: [];
            $byName = array_column($cols, 'COLUMN_TYPE', 'COLUMN_NAME');
            return !isset($byName['username'], $byName['phone']) || strpos($byName['role'] ?? '', "'admin'") !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Run every step. Returns the log lines.
     */
    public function run(): array
    {
        $this->log = [];
        $this->ensureTables();
        $this->upgradeUsers();
        $this->upgradeOverrideHistory();
        $this->upgradeLastSeen();
        $this->assignExistingProjects();
        $this->seedSettings();
        $this->log[] = 'Done.';
        return $this->log;
    }

    // ─── steps ────────────────────────────────────────────────────

    private function ensureTables(): void
    {
        $sql = $this->installSql();
        preg_match_all('/CREATE TABLE IF NOT EXISTS `([a-z_]+)`.*?\)\s*ENGINE=[^;]*;/s', $sql, $m, PREG_SET_ORDER);

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($m as [$statement, $table]) {
                if ($this->tableExists($table)) {
                    continue;
                }
                $this->pdo->exec($statement);
                $this->log[] = "Created table {$table}.";
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    private function upgradeUsers(): void
    {
        if (!$this->hasColumn('users', 'username')) {
            $this->pdo->exec("ALTER TABLE `users` ADD COLUMN `username` VARCHAR(60) NULL AFTER `id`");
            $taken = [];
            foreach ($this->db->query("SELECT id, email FROM users ORDER BY id") ?: [] as $u) {
                $base = strtolower(preg_replace('/[^a-z0-9._-]/i', '', (string) strstr($u['email'], '@', true))) ?: 'user';
                $name = $base;
                for ($i = 2; isset($taken[$name]); $i++) {
                    $name = $base . $i;
                }
                $taken[$name] = true;
                $this->db->execute("UPDATE users SET username = ? WHERE id = ?", [$name, $u['id']]);
            }
            $this->pdo->exec("ALTER TABLE `users` MODIFY `username` VARCHAR(60) NOT NULL, ADD UNIQUE KEY `uniq_username` (`username`)");
            $this->log[] = 'Added usernames (taken from each email address).';
        }

        if (!$this->hasColumn('users', 'phone')) {
            $this->pdo->exec("ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(30) NULL AFTER `email`");
            $this->log[] = 'Added contact number to users.';
        }

        $role = $this->db->query(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'"
        );
        if ($role && strpos($role[0]['COLUMN_TYPE'], "'admin'") !== false) {
            $this->pdo->exec("ALTER TABLE `users` MODIFY `role` ENUM('super_admin','admin','user') NOT NULL DEFAULT 'user'");
            $this->pdo->exec("UPDATE `users` SET `role` = 'user' WHERE `role` = 'admin'");
            $this->pdo->exec("ALTER TABLE `users` MODIFY `role` ENUM('super_admin','user') NOT NULL DEFAULT 'user'");
            $this->log[] = "Roles are now Super Admin / User (former admins are Users).";
        }
    }

    private function upgradeOverrideHistory(): void
    {
        if (!$this->tableExists('override_history')) {
            return;
        }
        $fk = $this->db->query(
            "SELECT rc.CONSTRAINT_NAME AS name, rc.DELETE_RULE AS rule
             FROM information_schema.REFERENTIAL_CONSTRAINTS rc
             JOIN information_schema.KEY_COLUMN_USAGE k
               ON k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME AND k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
             WHERE rc.CONSTRAINT_SCHEMA = DATABASE() AND k.TABLE_NAME = 'override_history'
               AND k.COLUMN_NAME = 'override_id'"
        );
        if ($fk && $fk[0]['rule'] !== 'SET NULL') {
            $name = str_replace('`', '', $fk[0]['name']);
            $this->pdo->exec("ALTER TABLE `override_history` DROP FOREIGN KEY `{$name}`");
            $this->pdo->exec("ALTER TABLE `override_history` MODIFY `override_id` INT UNSIGNED NULL");
            $this->pdo->exec("ALTER TABLE `override_history` ADD CONSTRAINT `fk_override_history_override`
                              FOREIGN KEY (`override_id`) REFERENCES `page_manual_overrides`(`id`) ON DELETE SET NULL");
            $this->log[] = 'Override history is now kept when an override is removed.';
        }
    }

    private function upgradeLastSeen(): void
    {
        $col = $this->db->query(
            "SELECT EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'project_pages' AND COLUMN_NAME = 'last_seen_at'"
        );
        if ($col && stripos($col[0]['EXTRA'] ?? '', 'on update') !== false) {
            $this->pdo->exec("ALTER TABLE `project_pages` MODIFY `last_seen_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP");
            $this->log[] = 'project_pages.last_seen_at no longer changes on every update.';
        }
    }

    private function assignExistingProjects(): void
    {
        $super = $this->db->query("SELECT id FROM users WHERE role = 'super_admin' ORDER BY id LIMIT 1");
        if (!$super) {
            return;
        }
        $superId = (int) $super[0]['id'];
        $assigned = $this->db->execute(
            "INSERT IGNORE INTO project_users (project_id, user_id, assigned_by)
             SELECT p.id, p.created_by, ? FROM projects p
             INNER JOIN users u ON u.id = p.created_by AND u.role = 'user'",
            [$superId]
        );
        $reowned = $this->db->execute(
            "UPDATE projects p INNER JOIN users u ON u.id = p.created_by AND u.role = 'user'
             SET p.created_by = ?",
            [$superId]
        );
        if ($assigned || $reowned) {
            $this->log[] = "Gave {$assigned} former admin(s) access to the projects they created; {$reowned} project(s) now owned by the Super Admin.";
        }
    }

    private function seedSettings(): void
    {
        $sql = $this->installSql();
        preg_match_all('/INSERT INTO `settings`.*?ON DUPLICATE KEY UPDATE `setting_key`=`setting_key`;/s', $sql, $m);
        $before = (int) ($this->db->query("SELECT COUNT(*) AS cnt FROM settings")[0]['cnt'] ?? 0);
        foreach ($m[0] as $statement) {
            $this->pdo->exec($statement); // only inserts keys that are missing
        }
        $added = (int) ($this->db->query("SELECT COUNT(*) AS cnt FROM settings")[0]['cnt'] ?? 0) - $before;
        if ($added > 0) {
            $this->log[] = "Added {$added} missing default setting(s).";
        }
    }

    // ─── helpers ──────────────────────────────────────────────────

    private function installSql(): string
    {
        static $sql = null;
        return $sql ??= (string) file_get_contents(__DIR__ . '/../../database/install.sql');
    }

    private function tableExists(string $table): bool
    {
        $r = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$table]
        );
        return (int) ($r[0]['cnt'] ?? 0) > 0;
    }

    private function hasColumn(string $table, string $column): bool
    {
        $r = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?",
            [$table, $column]
        );
        return (int) ($r[0]['cnt'] ?? 0) > 0;
    }
}
