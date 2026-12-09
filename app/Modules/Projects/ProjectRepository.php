<?php

namespace App\Modules\Projects;

use Database\Database;
use PDO;

/**
 * Project Repository
 * 
 * Handles all database operations for projects
 */
class ProjectRepository
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Find project by ID
     */
    public function findById(int $id): ?array
    {
        $query = "SELECT * FROM projects WHERE id = :id LIMIT 1";
        $result = $this->db->query($query, ['id' => $id]);
        return $result ? $result[0] : null;
    }

    /**
     * Find project by UUID
     */
    public function findByUuid(string $uuid): ?array
    {
        $query = "SELECT * FROM projects WHERE uuid = :uuid LIMIT 1";
        $result = $this->db->query($query, ['uuid' => $uuid]);
        return $result ? $result[0] : null;
    }

    /**
     * Find project by report slug
     */
    public function findBySlug(string $slug): ?array
    {
        $query = "SELECT * FROM projects WHERE report_slug = :slug LIMIT 1";
        $result = $this->db->query($query, ['slug' => $slug]);
        return $result ? $result[0] : null;
    }

    /**
     * Check if domain already exists
     */
    public function domainExists(string $normalizedDomain, ?int $excludeId = null): bool
    {
        $query = "SELECT COUNT(*) as count FROM projects 
                  WHERE normalized_domain = :domain 
                  AND project_status != 'archived'";
        
        $params = ['domain' => $normalizedDomain];
        
        if ($excludeId) {
            $query .= " AND id != :id";
            $params['id'] = $excludeId;
        }
        
        $result = $this->db->query($query, $params);
        return $result && $result[0]['count'] > 0;
    }

    /**
     * Get all projects with filters and pagination
     */
    public function getAll(array $filters = [], int $page = 1, int $perPage = 10): array
    {
        $offset = ($page - 1) * $perPage;
        $params = [];
        
        $query = "SELECT p.*, u.name as creator_name,
                         (SELECT COUNT(*) FROM project_users pu WHERE pu.project_id = p.id) AS member_count
                  FROM projects p
                  LEFT JOIN users u ON p.created_by = u.id
                  WHERE 1=1";
        
        // Filter by status
        if (!empty($filters['status'])) {
            $query .= " AND p.project_status = :status";
            $params['status'] = $filters['status'];
        }
        
        // Filter by search term
        if (!empty($filters['search'])) {
            $query .= " AND (p.project_name LIKE :search1 OR p.primary_domain LIKE :search2)";
            $params['search1'] = $params['search2'] = '%' . $filters['search'] . '%';
        }
        
        // Users only see projects assigned to them
        if (!empty($filters['assigned_to'])) {
            $query .= " AND p.id IN (SELECT project_id FROM project_users WHERE user_id = :assigned_to)";
            $params['assigned_to'] = (int) $filters['assigned_to'];
        }

        if (!empty($filters['created_by'])) {
            $query .= " AND p.created_by = :created_by";
            $params['created_by'] = $filters['created_by'];
        }
        
        // Order by newest first
        $query .= " ORDER BY p.created_at DESC";
        
        // Add pagination
        $query .= " LIMIT :limit OFFSET :offset";
        $params['limit'] = $perPage;
        $params['offset'] = $offset;
        
        return $this->db->query($query, $params) ?: [];
    }

    /**
     * Get total count with filters
     */
    public function getTotalCount(array $filters = []): int
    {
        $params = [];
        
        $query = "SELECT COUNT(*) as count FROM projects WHERE 1=1";
        
        // Filter by status
        if (!empty($filters['status'])) {
            $query .= " AND project_status = :status";
            $params['status'] = $filters['status'];
        }
        
        // Filter by search term
        if (!empty($filters['search'])) {
            $query .= " AND (project_name LIKE :search1 OR primary_domain LIKE :search2)";
            $params['search1'] = $params['search2'] = '%' . $filters['search'] . '%';
        }
        
        if (!empty($filters['assigned_to'])) {
            $query .= " AND id IN (SELECT project_id FROM project_users WHERE user_id = :assigned_to)";
            $params['assigned_to'] = (int) $filters['assigned_to'];
        }

        if (!empty($filters['created_by'])) {
            $query .= " AND created_by = :created_by";
            $params['created_by'] = $filters['created_by'];
        }
        
        $result = $this->db->query($query, $params);
        return $result ? (int)$result[0]['count'] : 0;
    }

    /**
     * Create new project
     */
    public function create(array $data): ?int
    {
        $query = "INSERT INTO projects (
                    uuid, project_name, primary_domain, normalized_domain, 
                    report_slug, project_status, created_by
                  ) VALUES (
                    :uuid, :project_name, :primary_domain, :normalized_domain,
                    :report_slug, :project_status, :created_by
                  )";
        
        return $this->db->insert($query, $data);
    }

    /**
     * Update project
     */
    public function update(int $id, array $data): bool
    {
        $setClauses = [];
        $params = ['id' => $id];
        
        foreach ($data as $key => $value) {
            $setClauses[] = "$key = :$key";
            $params[$key] = $value;
        }
        
        $query = "UPDATE projects SET " . implode(', ', $setClauses) . " WHERE id = :id";
        
        return $this->db->execute($query, $params);
    }

    /**
     * Archive project (soft delete)
     */
    public function archive(int $id): bool
    {
        $query = "UPDATE projects SET project_status = 'archived' WHERE id = :id";
        return $this->db->execute($query, ['id' => $id]);
    }

    /**
     * Set project status ('active', 'paused' or 'archived')
     */
    public function setStatus(int $id, string $status): bool
    {
        $query = "UPDATE projects SET project_status = :status WHERE id = :id";
        return $this->db->execute($query, ['status' => $status, 'id' => $id]);
    }

    /**
     * Restore archived project
     */
    public function restore(int $id): bool
    {
        $query = "UPDATE projects SET project_status = 'active' WHERE id = :id";
        return $this->db->execute($query, ['id' => $id]);
    }

    /**
     * Get projects by user (for admin role)
     */
    public function getByUser(int $userId, array $filters = [], int $page = 1, int $perPage = 10): array
    {
        $filters['assigned_to'] = $userId;
        return $this->getAll($filters, $page, $perPage);
    }

    /**
     * Get project statistics
     */
    public function getStats(int $projectId): array
    {
        // Each active page counted once by its worst module result
        $query = "SELECT
                    COUNT(*) AS total_urls,
                    SUM(w.worst = 'PASS') AS passed,
                    SUM(w.worst = 'WARNING') AS warnings,
                    SUM(w.worst IN ('FAIL', 'ERROR')) AS failed,
                    SUM(pp.page_status = 'processing') AS processing,
                    MAX(w.last_checked) AS last_audit
                  FROM project_pages pp
                  LEFT JOIN (
                      SELECT project_page_id,
                             CASE
                                 WHEN SUM(result_status = 'ERROR') > 0 THEN 'ERROR'
                                 WHEN SUM(result_status = 'FAIL') > 0 THEN 'FAIL'
                                 WHEN SUM(result_status = 'WARNING') > 0 THEN 'WARNING'
                                 WHEN SUM(result_status = 'PASS') > 0 THEN 'PASS'
                             END AS worst,
                             MAX(checked_at) AS last_checked
                      FROM page_audit_results
                      GROUP BY project_page_id
                  ) w ON w.project_page_id = pp.id
                  WHERE pp.project_id = :project_id AND pp.url_status = 'active'";
        $r = $this->db->query($query, ['project_id' => $projectId]);
        $r = $r ? $r[0] : [];

        return [
            'total_urls' => (int) ($r['total_urls'] ?? 0),
            'passed' => (int) ($r['passed'] ?? 0),
            'failed' => (int) ($r['failed'] ?? 0),
            'warnings' => (int) ($r['warnings'] ?? 0),
            'processing' => (int) ($r['processing'] ?? 0),
            'last_audit' => $r['last_audit'] ?? null
        ];
    }
}
