<?php

namespace App\Modules\Users;

use App\Models\User;
use App\Services\AuthService;
use App\Services\PasswordResetService;
use App\Services\ProjectAssignmentService;
use Database\Database;

/**
 * User management (Super Admin only; enforced by UserController).
 */
class UserService
{
    private User $users;
    private UserValidator $validator;
    private ProjectAssignmentService $assignments;
    private AuthService $auth;

    public function __construct()
    {
        $this->users = new User();
        $this->validator = new UserValidator($this->users);
        $this->assignments = new ProjectAssignmentService();
        $this->auth = new AuthService();
    }

    public function listUsers(string $tab = 'all', string $search = ''): array
    {
        $filters = ['search' => $search];
        switch ($tab) {
            case 'super_admin':
            case 'user':
                $filters['role'] = $tab;
                break;
            case 'active':
            case 'inactive':
                $filters['status'] = $tab;
                break;
        }
        $rows = $this->users->getAll($filters);
        foreach ($rows as &$row) {
            $row['initials'] = User::initials($row['name']);
        }
        return ['users' => $rows, 'counts' => $this->users->getCounts()];
    }

    public function get(int $id): ?array
    {
        $user = $this->users->findPublicById($id);
        if (!$user) {
            return null;
        }
        $user['initials'] = User::initials($user['name']);
        $user['projects'] = $this->assignments->getUserProjects($id);
        return $user;
    }

    public function create(array $input): array
    {
        $data = UserValidator::normalise($input);
        $data['role'] = $data['role'] ?? 'user';
        $data['status'] = $data['status'] ?? 'active';

        if (!$this->validator->validate($data, null, ['username', 'name', 'phone', 'email', 'password'])) {
            return ['success' => false, 'errors' => $this->validator->getErrors()];
        }

        $id = $this->users->create($data);

        if ($data['role'] === 'user' && !empty($input['project_ids']) && is_array($input['project_ids'])) {
            $this->assignments->setUserProjects($id, $input['project_ids'], $this->currentUserId());
        }

        $mail = null;
        if (!empty($input['notify'])) {
            $mail = (new PasswordResetService())->sendResetLink($this->users->findById($id), true);
        }

        return ['success' => true, 'user' => $this->get($id), 'mail' => $mail];
    }

    public function update(int $id, array $input): array
    {
        $existing = $this->users->findById($id);
        if (!$existing) {
            return ['success' => false, 'error' => 'User not found'];
        }

        $data = UserValidator::normalise($input);
        if (($data['password'] ?? '') === '') {
            unset($data['password']); // blank = keep current password
        }

        if (!$this->validator->validate($data, $id)) {
            return ['success' => false, 'errors' => $this->validator->getErrors()];
        }

        $self = $id === $this->currentUserId();
        $losesSuper = $existing['role'] === 'super_admin'
            && ((isset($data['role']) && $data['role'] !== 'super_admin') || (isset($data['status']) && $data['status'] !== 'active'));

        if ($self && $losesSuper) {
            return ['success' => false, 'error' => 'You cannot remove your own Super Admin access or deactivate yourself.'];
        }
        if ($losesSuper && $existing['status'] === 'active' && $this->users->countActiveSuperAdmins() <= 1) {
            return ['success' => false, 'error' => 'At least one active Super Admin is required.'];
        }

        $this->users->update($id, $data);

        $role = $data['role'] ?? $existing['role'];
        if ($role === 'super_admin') {
            // Super admins see everything; assignments are meaningless for them
            $this->assignments->setUserProjects($id, [], $this->currentUserId());
        } elseif (array_key_exists('project_ids', $input) && is_array($input['project_ids'])) {
            $this->assignments->setUserProjects($id, $input['project_ids'], $this->currentUserId());
        }

        return ['success' => true, 'user' => $this->get($id)];
    }

    /**
     * Delete a user. Like WordPress, records that must keep an author
     * (projects they own, override history) are attributed to the
     * Super Admin performing the deletion.
     */
    public function delete(int $id): array
    {
        $existing = $this->users->findById($id);
        if (!$existing) {
            return ['success' => false, 'error' => 'User not found'];
        }
        $me = $this->currentUserId();
        if ($id === $me) {
            return ['success' => false, 'error' => 'You cannot delete your own account.'];
        }
        if ($existing['role'] === 'super_admin' && $existing['status'] === 'active' && $this->users->countActiveSuperAdmins() <= 1) {
            return ['success' => false, 'error' => 'At least one active Super Admin is required.'];
        }

        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $db->execute("UPDATE projects SET created_by = ? WHERE created_by = ?", [$me, $id]);
            $db->execute("UPDATE project_activity_logs SET user_id = ? WHERE user_id = ?", [$me, $id]);
            $db->execute("UPDATE page_manual_overrides SET updated_by = ? WHERE updated_by = ?", [$me, $id]);
            $db->execute("UPDATE override_history SET changed_by = ? WHERE changed_by = ?", [$me, $id]);
            $this->users->delete($id);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }

        return ['success' => true, 'deleted' => ['id' => $id, 'username' => $existing['username'], 'email' => $existing['email']]];
    }

    public function sendResetLink(int $id): array
    {
        $user = $this->users->findById($id);
        if (!$user) {
            return ['success' => false, 'error' => 'User not found'];
        }
        $result = (new PasswordResetService())->sendResetLink($user, true);
        return $result['sent']
            ? ['success' => true, 'message' => 'Password reset link sent to ' . $user['email']]
            : ['success' => false, 'error' => 'Could not send the email: ' . $result['error']];
    }

    private function currentUserId(): int
    {
        return (int) ($this->auth->user()['id'] ?? 0);
    }
}
