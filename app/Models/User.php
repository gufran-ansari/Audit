<?php
/**
 * User Model
 *
 * Handles user data operations. Roles: 'super_admin' (sees and manages
 * everything) and 'user' (sees only projects assigned to them).
 */

namespace App\Models;

use Database\Database;

class User {
    public const ROLES = ['super_admin', 'user'];
    public const STATUSES = ['active', 'inactive'];

    /** Columns safe to return to the browser */
    private const PUBLIC_COLUMNS = 'id, username, name, email, phone, role, status, created_at, updated_at';

    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function findByEmail($email) {
        return $this->db->fetch("SELECT * FROM users WHERE email = ? LIMIT 1", [$email]);
    }

    public function findByUsername($username) {
        return $this->db->fetch("SELECT * FROM users WHERE username = ? LIMIT 1", [$username]);
    }

    /**
     * Find by username or email (login and "lost password" accept either).
     */
    public function findByLogin($login) {
        $login = trim((string) $login);
        if ($login === '') {
            return null;
        }
        return strpos($login, '@') !== false ? $this->findByEmail($login) : $this->findByUsername($login);
    }

    public function findById($id) {
        return $this->db->fetch("SELECT * FROM users WHERE id = ? LIMIT 1", [$id]);
    }

    public function findPublicById($id) {
        return $this->db->fetch("SELECT " . self::PUBLIC_COLUMNS . " FROM users WHERE id = ? LIMIT 1", [$id]);
    }

    public function emailTaken(string $email, ?int $exceptId = null): bool {
        $row = $this->db->fetch("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1", [$email, (int) $exceptId]);
        return $row !== null;
    }

    public function usernameTaken(string $username, ?int $exceptId = null): bool {
        $row = $this->db->fetch("SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1", [$username, (int) $exceptId]);
        return $row !== null;
    }

    public function create($data) {
        return (int) $this->db->insert(
            "INSERT INTO users (username, name, email, phone, password, role, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $data['username'],
                $data['name'],
                $data['email'],
                $data['phone'] ?? null,
                password_hash($data['password'], PASSWORD_DEFAULT),
                $data['role'] ?? 'user',
                $data['status'] ?? 'active',
            ]
        );
    }

    public function update($id, $data) {
        $fields = [];
        $values = [];

        foreach (['username', 'name', 'email', 'phone', 'role', 'status'] as $column) {
            if (array_key_exists($column, $data)) {
                $fields[] = "{$column} = ?";
                $values[] = $data[$column];
            }
        }

        if (isset($data['password']) && $data['password'] !== '') {
            $fields[] = "password = ?";
            $values[] = password_hash($data['password'], PASSWORD_DEFAULT);
        }

        if (empty($fields)) {
            return false;
        }

        $values[] = $id;
        return $this->db->execute("UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?", $values);
    }

    public function delete($id) {
        return $this->db->execute("DELETE FROM users WHERE id = ?", [$id]);
    }

    /**
     * List users. Filters: role, status, search (username/name/email/phone).
     */
    public function getAll($filters = []) {
        $sql = "SELECT u." . str_replace(', ', ', u.', self::PUBLIC_COLUMNS) . ",
                       (SELECT COUNT(*) FROM project_users pu WHERE pu.user_id = u.id) AS project_count
                FROM users u WHERE 1=1";
        $params = [];

        if (!empty($filters['role'])) {
            $sql .= " AND u.role = ?";
            $params[] = $filters['role'];
        }

        if (!empty($filters['status'])) {
            $sql .= " AND u.status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['search'])) {
            $like = '%' . addcslashes($filters['search'], '%_\\') . '%';
            $sql .= " AND (u.username LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
            array_push($params, $like, $like, $like, $like);
        }

        $sql .= " ORDER BY u.role = 'super_admin' DESC, u.name ASC";

        return $this->db->fetchAll($sql, $params);
    }

    /**
     * Counts for the Users page filter tabs.
     */
    public function getCounts(): array {
        $row = $this->db->fetch(
            "SELECT COUNT(*) AS total,
                    SUM(role = 'super_admin') AS super_admin,
                    SUM(role = 'user') AS user,
                    SUM(status = 'active') AS active,
                    SUM(status = 'inactive') AS inactive
             FROM users"
        ) ?: [];
        return array_map('intval', $row + ['total' => 0, 'super_admin' => 0, 'user' => 0, 'active' => 0, 'inactive' => 0]);
    }

    public function countActiveSuperAdmins(): int {
        $row = $this->db->fetch("SELECT COUNT(*) AS cnt FROM users WHERE role = 'super_admin' AND status = 'active'");
        return (int) ($row['cnt'] ?? 0);
    }

    public function verifyPassword($plainPassword, $hashedPassword) {
        return password_verify((string) $plainPassword, (string) $hashedPassword);
    }

    public function isActive($user) {
        return isset($user['status']) && $user['status'] === 'active';
    }

    public function hasRole($user, $role) {
        return isset($user['role']) && $user['role'] === $role;
    }

    /**
     * Two-letter initials for avatars: first letters of the first and last
     * words of the name ("Gufran Ansari" -> "GA", "Gufran" -> "GU").
     */
    public static function initials(?string $name): string {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$words) {
            return '?';
        }
        // UTF-8 safe "first N characters" without requiring mbstring
        $chars = function (string $w, int $n): string {
            preg_match('/^.{1,' . $n . '}/u', $w, $m);
            return $m[0] ?? '';
        };
        $initials = count($words) === 1
            ? $chars($words[0], 2)
            : $chars($words[0], 1) . $chars($words[count($words) - 1], 1);
        return function_exists('mb_strtoupper') ? mb_strtoupper($initials, 'UTF-8') : strtoupper($initials);
    }
}
