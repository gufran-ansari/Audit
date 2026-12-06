<?php

namespace App\Services;

use Database\Database;

/**
 * Which users can see which projects (project_users).
 * Super admins see every project and are never stored here.
 */
class ProjectAssignmentService
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getProjectUsers(int $projectId): array
    {
        return $this->db->query(
            "SELECT u.id, u.username, u.name, u.email, u.status, pu.created_at AS assigned_at
             FROM project_users pu INNER JOIN users u ON u.id = pu.user_id
             WHERE pu.project_id = ? ORDER BY u.name",
            [$projectId]
        ) ?: [];
    }

    public function getUserProjects(int $userId): array
    {
        return $this->db->query(
            "SELECT p.id, p.uuid, p.project_name, p.primary_domain, p.project_status
             FROM project_users pu INNER JOIN projects p ON p.id = pu.project_id
             WHERE pu.user_id = ? ORDER BY p.project_name",
            [$userId]
        ) ?: [];
    }

    /**
     * Replace the users assigned to a project. Only role 'user' accounts are stored.
     */
    public function setProjectUsers(int $projectId, array $userIds, int $assignedBy): void
    {
        $userIds = $this->onlyUsers($userIds);
        $this->db->beginTransaction();
        try {
            $this->db->execute("DELETE FROM project_users WHERE project_id = ?", [$projectId]);
            foreach ($userIds as $uid) {
                $this->db->execute(
                    "INSERT INTO project_users (project_id, user_id, assigned_by) VALUES (?, ?, ?)",
                    [$projectId, $uid, $assignedBy]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Replace the projects assigned to a user.
     */
    public function setUserProjects(int $userId, array $projectIds, int $assignedBy): void
    {
        $projectIds = array_values(array_unique(array_filter(array_map('intval', $projectIds))));
        $this->db->beginTransaction();
        try {
            $this->db->execute("DELETE FROM project_users WHERE user_id = ?", [$userId]);
            foreach ($projectIds as $pid) {
                $this->db->execute(
                    "INSERT INTO project_users (project_id, user_id, assigned_by)
                     SELECT id, ?, ? FROM projects WHERE id = ?",
                    [$userId, $assignedBy, $pid]
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    private function onlyUsers(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$userIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $rows = $this->db->query("SELECT id FROM users WHERE role = 'user' AND id IN ($placeholders)", $userIds) ?: [];
        return array_map('intval', array_column($rows, 'id'));
    }
}
