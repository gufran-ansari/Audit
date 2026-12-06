<?php

namespace App\Modules\Users;

use App\Middleware\ApiAuthMiddleware;
use App\Services\ActivityLogService;
use App\Services\AuthorizationService;
use App\Services\ProjectAssignmentService;
use Database\Database;

/**
 * /api/users — user management and project assignment. Super Admin only.
 */
class UserController
{
    private UserService $service;
    private ActivityLogService $activityLog;

    public function __construct()
    {
        $this->service = new UserService();
        $this->activityLog = ActivityLogService::getInstance();
    }

    public function handle(): void
    {
        (new ApiAuthMiddleware(['auth' => true, 'csrf' => true, 'api' => true]))->handle();
        if (!(new \App\Services\AuthService())->isSuperAdmin()) {
            jsonResponse(['error' => 'Only a Super Admin can manage users'], 403);
        }

        $action = input('action', 'list');
        $post = isMethod('POST');

        $mutating = ['create', 'update', 'delete', 'send_reset', 'set_project_users'];
        if (in_array($action, $mutating, true) && !$post) {
            jsonResponse(['error' => 'Method not allowed'], 405);
        }

        switch ($action) {
            case 'list':
                $tab = (string) input('tab', 'all');
                if (!in_array($tab, ['all', 'super_admin', 'user', 'active', 'inactive'], true)) {
                    $tab = 'all';
                }
                jsonResponse(['success' => true] + $this->service->listUsers($tab, trim((string) input('search', ''))));
                break;

            case 'get':
                $user = $this->service->get((int) input('id'));
                $user ? jsonResponse(['success' => true, 'user' => $user]) : jsonResponse(['error' => 'User not found'], 404);
                break;

            case 'create':
                $result = $this->service->create(inputs());
                if ($result['success']) {
                    $u = $result['user'];
                    $this->activityLog->log('user_created', "User {$u['username']} created ({$u['role']})", null, ['email' => $u['email'], 'role' => $u['role']], 'user', (int) $u['id']);
                }
                $this->respond($result, 201);
                break;

            case 'update':
                $id = (int) input('id');
                $result = $this->service->update($id, inputs());
                if ($result['success']) {
                    $this->activityLog->log('user_updated', "User {$result['user']['username']} updated", null, ['fields' => array_keys(UserValidator::normalise(inputs()))], 'user', $id);
                }
                $this->respond($result);
                break;

            case 'delete':
                $id = (int) input('id');
                $result = $this->service->delete($id);
                if ($result['success']) {
                    $this->activityLog->log('user_deleted', "User {$result['deleted']['username']} deleted", null, $result['deleted'], 'user', $id);
                }
                $this->respond($result);
                break;

            case 'send_reset':
                $this->respond($this->service->sendResetLink((int) input('id')));
                break;

            case 'projects':
                // All projects, for the assignment picker in the user form
                $rows = Database::getInstance()->query(
                    "SELECT id, project_name, primary_domain, project_status FROM projects ORDER BY project_status = 'active' DESC, project_name"
                ) ?: [];
                jsonResponse(['success' => true, 'projects' => $rows]);
                break;

            case 'project_users':
                $projectId = (int) input('project_id');
                if (!AuthorizationService::getInstance()->canAccessProject($projectId)) {
                    jsonResponse(['error' => 'Project not found'], 404);
                }
                $assigned = (new ProjectAssignmentService())->getProjectUsers($projectId);
                $all = Database::getInstance()->query(
                    "SELECT id, username, name, email, status FROM users WHERE role = 'user' ORDER BY name"
                ) ?: [];
                jsonResponse(['success' => true, 'assigned' => $assigned, 'users' => $all]);
                break;

            case 'set_project_users':
                $projectId = (int) input('project_id');
                $userIds = input('user_ids', []);
                if (!AuthorizationService::getInstance()->canAccessProject($projectId) || !is_array($userIds)) {
                    jsonResponse(['error' => 'Project ID and user_ids are required'], 400);
                }
                $me = (int) ((new \App\Services\AuthService())->user()['id'] ?? 0);
                (new ProjectAssignmentService())->setProjectUsers($projectId, $userIds, $me);
                $assigned = (new ProjectAssignmentService())->getProjectUsers($projectId);
                $this->activityLog->log('project_users_updated', 'Project access updated', $projectId, ['user_ids' => array_column($assigned, 'id')], 'project', $projectId);
                jsonResponse(['success' => true, 'assigned' => $assigned]);
                break;

            default:
                jsonResponse(['error' => 'Invalid action'], 400);
        }
    }

    private function respond(array $result, int $okStatus = 200): void
    {
        if ($result['success']) {
            jsonResponse($result, $okStatus);
        }
        jsonResponse($result, isset($result['errors']) ? 422 : 400);
    }
}
