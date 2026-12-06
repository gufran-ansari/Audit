<?php

namespace App\Modules\Settings;

use App\Middleware\ApiAuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\ActivityLogService;

/**
 * Settings Controller
 * 
 * Handles all settings and admin management API requests.
 * Super Admin only.
 */
class SettingsController
{
    private SettingsService $service;
    private ApiAuthMiddleware $apiAuth;
    private RoleMiddleware $roleMiddleware;
    private ActivityLogService $activityLog;

    public function __construct()
    {
        $this->service = new SettingsService();
        $this->apiAuth = new ApiAuthMiddleware(['auth' => true, 'csrf' => true, 'api' => true]);
        $this->roleMiddleware = new RoleMiddleware();
        $this->activityLog = ActivityLogService::getInstance();
    }

    public function handle(): void
    {
        // Require authentication and CSRF
        $this->apiAuth->handle();

        // Require super_admin role
        $this->roleMiddleware->superAdmin();

        $action = input('action', 'list');
        $method = isMethod('POST') ? 'POST' : 'GET';

        switch ($action) {
            // --- Settings ---
            case 'list':
                $this->listSettings();
                break;

            case 'category':
                $this->getCategory();
                break;

            case 'update':
                if ($method === 'POST') $this->updateSettings();
                else jsonResponse(['error' => 'Method not allowed'], 405);
                break;

            case 'get':
                $this->getSetting();
                break;

            // --- Email ---
            case 'mail_test':
                if ($method === 'POST') $this->sendTestEmail();
                else jsonResponse(['error' => 'Method not allowed'], 405);
                break;

            // Account management moved to /api/users (Users page)
            case 'admins':
            case 'admin_create':
            case 'admin_update':
            case 'admin_deactivate':
            case 'admin_activate':
            case 'admin_reset_password':
                jsonResponse(['error' => 'User management has moved to the Users page (/api/users).'], 410);
                break;

            // --- System Info ---
            case 'system_info':
                $this->systemInfo();
                break;

            case 'categories':
                $this->listCategories();
                break;

            default:
                jsonResponse(['error' => 'Invalid action'], 400);
        }
    }

    // ==========================================
    // SETTINGS ENDPOINTS
    // ==========================================

    private function listSettings(): void
    {
        $grouped = $this->service->getAllGrouped();
        jsonResponse(['success' => true, 'settings' => $grouped]);
    }

    private function getCategory(): void
    {
        $category = input('category');
        if (!$category) {
            jsonResponse(['error' => 'Category required'], 400);
            return;
        }

        $settings = $this->service->getCategory($category);
        jsonResponse(['success' => true, 'settings' => $settings, 'category' => $category]);
    }

    private function updateSettings(): void
    {
        $category = input('category');
        $values = input('values');

        if (!$category || !is_array($values)) {
            jsonResponse(['error' => 'Category and values required'], 400);
            return;
        }

        $result = $this->service->updateCategory($category, $values);

        if ($result['success']) {
            $this->activityLog->log(
                'settings_updated',
                "Settings updated: {$category}",
                null,
                ['category' => $category, 'keys' => array_keys($values)],
                'settings',
                null
            );
            
            jsonResponse(['success' => true, 'updated' => $result['updated']]);
        } else {
            jsonResponse(['success' => false, 'errors' => $result['errors']], 422);
        }
    }

    private function getSetting(): void
    {
        $key = input('key');
        if (!$key) {
            jsonResponse(['error' => 'Key required'], 400);
            return;
        }

        $value = $this->service->get($key);
        if ($this->service->isSecret($key)) {
            $value = $value ? '********' : '';
        }
        jsonResponse(['success' => true, 'key' => $key, 'value' => $value]);
    }

    private function listCategories(): void
    {
        $categories = $this->service->getCategories();
        jsonResponse(['success' => true, 'categories' => $categories]);
    }

    // ==========================================

    private function sendTestEmail(): void
    {
        $user = (new \App\Services\AuthService())->user();
        $to = trim((string) (input('to') ?: ($user['email'] ?? '')));
        $mailer = new \App\Services\Mailer();
        $appName = getenv('APP_NAME') ?: 'Audit withGufran';
        $ok = $mailer->send($to, "[{$appName}] Test email", "This is a test email from {$appName}.\n\nIf you can read this, outgoing email works.");
        $ok
            ? jsonResponse(['success' => true, 'message' => "Test email sent to {$to}"])
            : jsonResponse(['success' => false, 'error' => 'Sending failed: ' . $mailer->getLastError()], 400);
    }

    private function systemInfo(): void
    {
        $info = $this->service->getSystemInfo();
        jsonResponse(['success' => true, 'info' => $info]);
    }
}
