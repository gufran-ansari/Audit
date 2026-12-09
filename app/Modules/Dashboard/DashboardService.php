<?php
 
namespace App\Modules\Dashboard;
 
use Database\Database;
use App\Services\AuthService;
use App\Services\AuthorizationService;
 
/**
 * Dashboard Service
 * 
 * Aggregates data for the dashboard overview, activity feed,
 * global search, and notifications.
 */
class DashboardService
{
    private $db;
    private AuthService $auth;
    private AuthorizationService $authorization;
 
    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->auth = new AuthService();
        $this->authorization = AuthorizationService::getInstance();
    }

    /**
     * Get full dashboard overview data.
     */
    public function getOverview(): array
    {
        return [
            'stats' => $this->getStats(),
            'findings' => $this->getProjectFindings(),
            'recent_projects' => $this->getRecentProjects(),
            'recent_reports' => $this->getRecentReports(),
            'running_jobs' => $this->getRunningJobs(),
            'failed_jobs' => $this->getFailedJobs(),
            'unread_notifications' => $this->getUnreadCount(),
        ];
    }

/**
     * Global statistics (cached for 60s).
     */
    private function getStats(): array
    {
        $cache = \App\Services\CacheService::getInstance();
 
        $authorizedProjectIds = $this->authorization->getAccessibleProjectIds();
        if (empty($authorizedProjectIds)) {
            return [
                'total_projects' => 0,
                'total_pages' => 0,
                'total_audits' => 0,
                'total_overrides' => 0,
                'issue_pages' => 0,
            ];
        }
        
        $placeholders = implode(',', array_fill(0, count($authorizedProjectIds), '?'));
 
        return $cache->remember('dashboard_stats_' . implode(',', $authorizedProjectIds), 60, function () use ($authorizedProjectIds, $placeholders) {
            $projects = $this->db->query("SELECT COUNT(*) as cnt FROM projects WHERE project_status = 'active' AND id IN ($placeholders)", $authorizedProjectIds);
            $pages = $this->db->query("SELECT COUNT(*) as cnt FROM project_pages WHERE url_status = 'active' AND project_id IN ($placeholders)", $authorizedProjectIds);
            $audits = $this->db->query("SELECT COUNT(*) as cnt FROM page_audit_results par INNER JOIN project_pages pp ON pp.id = par.project_page_id WHERE pp.project_id IN ($placeholders)", $authorizedProjectIds);
            $overrides = $this->db->query("SELECT COUNT(*) as cnt FROM page_manual_overrides pmo INNER JOIN project_pages pp ON pp.id = pmo.project_page_id WHERE pp.project_id IN ($placeholders)", $authorizedProjectIds);
            $issues = $this->db->query(
                "SELECT COUNT(DISTINCT pp.id) as cnt FROM page_audit_results par
                 INNER JOIN project_pages pp ON pp.id = par.project_page_id
                 WHERE pp.url_status = 'active' AND par.result_status IN ('FAIL', 'WARNING', 'ERROR')
                   AND pp.project_id IN ($placeholders)",
                $authorizedProjectIds
            );
 
            return [
                'total_projects' => $projects ? (int) $projects[0]['cnt'] : 0,
                'total_pages' => $pages ? (int) $pages[0]['cnt'] : 0,
                'total_audits' => $audits ? (int) $audits[0]['cnt'] : 0,
                'total_overrides' => $overrides ? (int) $overrides[0]['cnt'] : 0,
                'issue_pages' => $issues ? (int) $issues[0]['cnt'] : 0,
            ];
        });
    }

    /**
     * Findings sheet: for up to 8 active projects (most recently audited
     * first), the number of pages per check that pass / warn / fail.
     */
    private function getProjectFindings(): array
    {
        $ids = $this->authorization->getAccessibleProjectIds();
        if (empty($ids)) {
            return ['modules' => [], 'projects' => []];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));

        $projects = $this->db->query(
            "SELECT p.id, p.uuid, p.project_name, p.primary_domain,
                    (SELECT COUNT(*) FROM project_pages pp WHERE pp.project_id = p.id AND pp.url_status = 'active') AS total_pages,
                    (SELECT MAX(par.checked_at) FROM page_audit_results par
                       INNER JOIN project_pages pp ON pp.id = par.project_page_id WHERE pp.project_id = p.id) AS last_audit
             FROM projects p
             WHERE p.project_status = 'active' AND p.id IN ($ph)
             ORDER BY last_audit IS NULL, last_audit DESC, p.created_at DESC
             LIMIT 8",
            $ids
        ) ?: [];
        if (!$projects) {
            return ['modules' => $this->moduleColumns(), 'projects' => []];
        }

        $pids = array_map('intval', array_column($projects, 'id'));
        $ph2 = implode(',', array_fill(0, count($pids), '?'));
        $rows = $this->db->query(
            "SELECT pp.project_id, par.module_name,
                    SUM(par.result_status = 'PASS') AS pass,
                    SUM(par.result_status = 'WARNING') AS warn,
                    SUM(par.result_status IN ('FAIL', 'ERROR')) AS fail
             FROM page_audit_results par
             INNER JOIN project_pages pp ON pp.id = par.project_page_id
             WHERE pp.url_status = 'active' AND pp.project_id IN ($ph2)
             GROUP BY pp.project_id, par.module_name",
            $pids
        ) ?: [];

        $cells = [];
        foreach ($rows as $r) {
            $cells[(int) $r['project_id']][$r['module_name']] = [
                'pass' => (int) $r['pass'], 'warn' => (int) $r['warn'], 'fail' => (int) $r['fail'],
            ];
        }
        foreach ($projects as &$p) {
            $p['cells'] = $cells[(int) $p['id']] ?? new \stdClass();
        }

        return ['modules' => $this->moduleColumns(), 'projects' => $projects];
    }

    private function moduleColumns(): array
    {
        $cols = [];
        foreach (\App\Services\ModuleRegistry::all() as $key => $m) {
            $short = ['h1' => 'H1', 'meta' => 'Meta', 'noindex' => 'Index', 'faq' => 'FAQ', 'lorem' => 'Lorem', 'staging' => 'Staging', 'word' => 'Words'][$key] ?? $m['label'];
            $cols[] = ['key' => $key, 'module_name' => $m['module_name'], 'label' => str_replace(' Audit', '', $m['label']), 'short' => $short];
        }
        return $cols;
    }

/**
     * Recent projects (last 5).
     */
    private function getRecentProjects(): array
    {
        $authorizedProjectIds = $this->authorization->getAccessibleProjectIds();
        if (empty($authorizedProjectIds)) {
            return [];
        }
        
        $placeholders = implode(',', array_fill(0, count($authorizedProjectIds), '?'));
        
        return $this->db->query(
            "SELECT id, project_name, primary_domain, project_status, created_at
             FROM projects WHERE id IN ($placeholders) ORDER BY created_at DESC LIMIT 5",
            $authorizedProjectIds
        ) ?: [];
    }
 
    /**
     * Recent reports (last 5).
     */
    private function getRecentReports(): array
    {
        $authorizedProjectIds = $this->authorization->getAccessibleProjectIds();
        if (empty($authorizedProjectIds)) {
            return [];
        }
        
        $placeholders = implode(',', array_fill(0, count($authorizedProjectIds), '?'));
        
        return $this->db->query(
            "SELECT r.id, r.report_slug, r.visibility, r.last_generated_at, p.project_name
             FROM reports r
             INNER JOIN projects p ON p.id = r.project_id
             WHERE p.id IN ($placeholders)
             ORDER BY r.updated_at DESC LIMIT 5",
            $authorizedProjectIds
        ) ?: [];
    }
 
    /**
     * Running jobs.
     */
    private function getRunningJobs(): array
    {
        $authorizedProjectIds = $this->authorization->getAccessibleProjectIds();
        if (empty($authorizedProjectIds)) {
            return ['count' => 0];
        }
        
        $placeholders = implode(',', array_fill(0, count($authorizedProjectIds), '?'));
        
        $result = $this->db->query(
            "SELECT COUNT(*) as cnt FROM audit_jobs WHERE status IN ('queued', 'processing') AND project_id IN ($placeholders)",
            $authorizedProjectIds
        );
        return ['count' => $result ? (int) $result[0]['cnt'] : 0];
    }
 
    /**
     * Failed jobs.
     */
    private function getFailedJobs(): array
    {
        $authorizedProjectIds = $this->authorization->getAccessibleProjectIds();
        if (empty($authorizedProjectIds)) {
            return ['count' => 0];
        }
        
        $placeholders = implode(',', array_fill(0, count($authorizedProjectIds), '?'));
        
        $result = $this->db->query(
            "SELECT COUNT(*) as cnt FROM audit_jobs WHERE status = 'failed' AND project_id IN ($placeholders)",
            $authorizedProjectIds
        );
        return ['count' => $result ? (int) $result[0]['cnt'] : 0];
    }

    // ==========================================
    // ACTIVITY
    // ==========================================

    /**
     * Get recent activity entries for user's accessible projects.
     */
    public function getRecentActivity(int $limit = 20): array
    {
        $authorizedProjectIds = $this->authorization->getAccessibleProjectIds();
        if (empty($authorizedProjectIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($authorizedProjectIds), '?'));
        $params = array_values($authorizedProjectIds);
        $limit = max(1, min(100, $limit));

        return $this->db->query(
            "SELECT al.*, u.name as user_name, p.project_name
             FROM activity_log al
             LEFT JOIN users u ON u.id = al.user_id
             LEFT JOIN projects p ON p.id = al.project_id
             WHERE al.project_id IN ($placeholders)
             ORDER BY al.created_at DESC
             LIMIT {$limit}",
            $params
        ) ?: [];
    }

    /**
     * Log an activity (static helper for other modules to call).
     */
    public static function logActivity(string $action, ?string $description = null, ?int $projectId = null, ?array $metadata = null): void
    {
        $db = Database::getInstance();
        $userId = $_SESSION['user_id'] ?? null;

        $db->insert(
            "INSERT INTO activity_log (user_id, project_id, action, description, metadata)
             VALUES (:user, :project, :action, :desc, :meta)",
            [
                'user' => $userId,
                'project' => $projectId,
                'action' => $action,
                'desc' => $description,
                'meta' => $metadata ? json_encode($metadata) : null,
            ]
        );
    }

    // ==========================================
    // GLOBAL SEARCH
    // ==========================================

    /**
     * Search across projects, pages, and reports.
     */
    public function search(string $query): array
    {
        // Escape LIKE wildcards so user input is matched literally.
        $q = '%' . addcslashes($query, '%_\\') . '%';
        $results = [];

        // Get accessible project IDs
        $authorizedProjectIds = $this->authorization->getAccessibleProjectIds();
        if (empty($authorizedProjectIds)) {
            return [];
        }

        $projectPlaceholders = implode(',', array_fill(0, count($authorizedProjectIds), '?'));

        // Search projects
        $projects = $this->db->query(
            "SELECT id, uuid, project_name, primary_domain, 'project' as type
             FROM projects WHERE (project_name LIKE ? OR primary_domain LIKE ?)
             AND id IN ($projectPlaceholders)
             ORDER BY project_name LIMIT 5",
            array_merge([$q, $q], $authorizedProjectIds)
        ) ?: [];
        foreach ($projects as $p) {
            $results[] = [
                'type' => 'project',
                'title' => $p['project_name'],
                'subtitle' => $p['primary_domain'],
                'id' => $p['id'],
                'icon' => 'bi-folder',
                'url' => '/project/' . rawurlencode($p['uuid']) . '/',
            ];
        }

        // Search pages (URLs) — navigate to the owning project workspace
        $pages = $this->db->query(
            "SELECT pp.id, pp.original_url, p.project_name, p.uuid AS project_uuid, 'page' as type
             FROM project_pages pp
             INNER JOIN projects p ON p.id = pp.project_id
             WHERE pp.original_url LIKE ?
             AND p.id IN ($projectPlaceholders)
             ORDER BY pp.id DESC LIMIT 5",
            array_merge([$q], $authorizedProjectIds)
        ) ?: [];
        foreach ($pages as $pg) {
            $results[] = [
                'type' => 'page',
                'title' => $pg['original_url'],
                'subtitle' => $pg['project_name'],
                'id' => $pg['id'],
                'icon' => 'bi-link-45deg',
                'url' => '/project/' . rawurlencode($pg['project_uuid']) . '/',
            ];
        }

        // Search reports
        $reports = $this->db->query(
            "SELECT r.id, r.report_slug, p.project_name, 'report' as type
             FROM reports r
             INNER JOIN projects p ON p.id = r.project_id
             WHERE (r.report_slug LIKE ? OR p.project_name LIKE ?)
             AND p.id IN ($projectPlaceholders)
             LIMIT 5",
            array_merge([$q, $q], $authorizedProjectIds)
        ) ?: [];
        foreach ($reports as $r) {
            $results[] = [
                'type' => 'report',
                'title' => $r['project_name'] . ' Report',
                'subtitle' => '/report/' . $r['report_slug'],
                'id' => $r['id'],
                'icon' => 'bi-file-earmark-text',
                'url' => '/report/' . rawurlencode($r['report_slug']) . '/',
            ];
        }

        return $results;
    }

    // ==========================================
    // NOTIFICATIONS
    // ==========================================

    /**
     * Get notifications for current user.
     */
    public function getNotifications(int $limit = 20): array
    {
        $user = $this->auth->user();
        if (!$user) return [];

        // Broadcast notifications (user_id NULL) track read state per user in
        // notification_reads; the shared is_read column only applies to direct ones.
        return $this->db->query(
            "SELECT n.id, n.user_id, n.type, n.title, n.message, n.link, n.created_at,
                    CASE WHEN n.user_id IS NULL
                         THEN (nr.notification_id IS NOT NULL)
                         ELSE n.is_read END AS is_read
             FROM notifications n
             LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = :uid1
             WHERE (n.user_id = :uid2 OR n.user_id IS NULL)
             ORDER BY n.created_at DESC LIMIT :lim",
            ['uid1' => $user['id'], 'uid2' => $user['id'], 'lim' => $limit]
        ) ?: [];
    }

    /**
     * Get unread count.
     */
    public function getUnreadCount(): int
    {
        $user = $this->auth->user();
        if (!$user) return 0;

        $result = $this->db->query(
            "SELECT COUNT(*) as cnt FROM notifications n
             LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = :uid1
             WHERE (n.user_id = :uid2 AND n.is_read = 0)
                OR (n.user_id IS NULL AND nr.notification_id IS NULL)",
            ['uid1' => $user['id'], 'uid2' => $user['id']]
        );
        return $result ? (int) $result[0]['cnt'] : 0;
    }

    /**
     * Mark notification as read.
     * User can only mark their own notifications or global notifications as read.
     */
    public function markNotificationRead(int $id): void
    {
        $user = $this->auth->user();
        if (!$user) return;

        // Broadcast: record a per-user read so other users still see it unread.
        $this->db->execute(
            "INSERT IGNORE INTO notification_reads (notification_id, user_id)
             SELECT id, :uid FROM notifications WHERE id = :id AND user_id IS NULL",
            ['id' => $id, 'uid' => $user['id']]
        );

        // Direct notification: super admin may mark any, others only their own.
        if ($this->authorization->isSuperAdmin()) {
            $this->db->execute(
                "UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id IS NOT NULL",
                ['id' => $id]
            );
            return;
        }

        $this->db->execute(
            "UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid",
            ['id' => $id, 'uid' => $user['id']]
        );
    }

    /**
     * Dismiss (delete) a notification.
     * User can only dismiss their own notifications. Global notifications cannot be dismissed by regular users.
     */
    public function dismissNotification(int $id): void
    {
        $user = $this->auth->user();
        if (!$user) return;

        // Super admin can dismiss any notification
        if ($this->authorization->isSuperAdmin()) {
            $this->db->execute("DELETE FROM notifications WHERE id = :id", ['id' => $id]);
            return;
        }

        // Regular users can only dismiss their own notifications
        $this->db->execute(
            "DELETE FROM notifications WHERE id = :id AND user_id = :uid",
            ['id' => $id, 'uid' => $user['id']]
        );
    }

    /**
     * Mark all as read for current user.
     */
    public function markAllRead(): void
    {
        $user = $this->auth->user();
        if (!$user) return;

        $this->db->execute(
            "UPDATE notifications SET is_read = 1 WHERE user_id = :uid",
            ['uid' => $user['id']]
        );
        $this->db->execute(
            "INSERT IGNORE INTO notification_reads (notification_id, user_id)
             SELECT id, :uid FROM notifications WHERE user_id IS NULL",
            ['uid' => $user['id']]
        );
    }

    /**
     * Create a notification (static helper).
     */
    public static function notify(string $type, string $title, ?string $message = null, ?int $userId = null, ?string $link = null): void
    {
        $db = Database::getInstance();
        $db->insert(
            "INSERT INTO notifications (user_id, type, title, message, link)
             VALUES (:uid, :type, :title, :msg, :link)",
            ['uid' => $userId, 'type' => $type, 'title' => $title, 'msg' => $message, 'link' => $link]
        );
    }
}
