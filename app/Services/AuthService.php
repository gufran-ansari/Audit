<?php
/**
 * Authentication Service
 * 
 * Handles authentication logic
 */

namespace App\Services;

use App\Models\User;

class AuthService {
    private $userModel;
    
    public function __construct() {
        $this->userModel = new User();
    }
    
    /**
     * Attempt to login user
     */
    public function attempt($login, $password) {
        // Username or email
        $user = $this->userModel->findByLogin($login);
        
        if (!$user) {
            // Same work as a real check so response time doesn't reveal unknown accounts
            password_verify((string) $password, '$2y$10$ViXFxJB6pPQ/R0hO9DVkq.HvqgsQK1Ezi0KY.weCD2Rt601r77h2O');
            return [
                'success' => false,
                'message' => 'Incorrect username/email or password.'
            ];
        }
        
        // Verify password first so the response never reveals whether an
        // account exists or is deactivated to someone without the password.
        if (!$this->userModel->verifyPassword($password, $user['password'])) {
            return [
                'success' => false,
                'message' => 'Incorrect username/email or password.'
            ];
        }

        if (!$this->userModel->isActive($user)) {
            return [
                'success' => false,
                'message' => 'Your account has been deactivated.'
            ];
        }
        
        // Login successful - start session
        $this->login($user);
        
        return [
            'success' => true,
            'message' => 'Login successful.',
            'user' => $this->getUserData($user)
        ];
    }
    
    /**
     * Login user (create session)
     */
    private function login($user) {
        // Regenerate session ID for security
        session_regenerate_id(true);
        
        // Store user data in session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_username'] = $user['username'] ?? '';
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['logged_in'] = true;
        $_SESSION['login_time'] = time();

        // New privilege level => new CSRF token
        \App\Middleware\CsrfMiddleware::regenerateToken();
    }
    
    /**
     * Logout user
     */
    public function logout() {
        // Clear session data
        $_SESSION = [];
        
        // Destroy session cookie
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        
        // Destroy session
        session_destroy();

        // Start a fresh anonymous session so post-logout flash messages persist
        session_start();
        session_regenerate_id(true);
        
        return true;
    }
    
    /**
     * Check if user is logged in
     */
    public function check() {
        if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            return false;
        }

        // Re-validate the session against the database once per request so a
        // deactivated/deleted user or a changed role takes effect immediately.
        static $validatedFor = null;
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($validatedFor !== $userId) {
            $user = $userId ? $this->userModel->findById($userId) : null;
            if (!$user || !$this->userModel->isActive($user)) {
                $this->logout();
                return false;
            }
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_username'] = $user['username'] ?? '';
            $validatedFor = $userId;
        }
        return true;
    }
    
    /**
     * Get current user
     */
    public function user() {
        if (!$this->check()) {
            return null;
        }
        
        return [
            'id' => $_SESSION['user_id'] ?? null,
            'name' => $_SESSION['user_name'] ?? null,
            'email' => $_SESSION['user_email'] ?? null,
            'role' => $_SESSION['user_role'] ?? null,
            'username' => $_SESSION['user_username'] ?? '',
            'initials' => User::initials($_SESSION['user_name'] ?? ''),
        ];
    }
    
    /**
     * Get user data without sensitive information
     */
    private function getUserData($user) {
        return [
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
    }
    
    /**
     * Check if user has specific role
     */
    public function hasRole($role) {
        if (!$this->check()) {
            return false;
        }
        
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
    }
    
    /**
     * Check if user is super admin
     */
    public function isSuperAdmin() {
        return $this->hasRole('super_admin');
    }
    
    /**
     * Any signed-in account role (super_admin or user). Kept for older
     * callers that required the former 'admin' role.
     */
    public function isAdmin() {
        return $this->hasRole('user') || $this->hasRole('super_admin');
    }

    public function isUser() {
        return $this->hasRole('user');
    }
}
