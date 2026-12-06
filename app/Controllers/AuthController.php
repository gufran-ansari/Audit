<?php
/**
 * Authentication Controller
 * 
 * Handles login and logout requests
 */

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\ActivityLogService;
use App\Middleware\CsrfMiddleware;

class AuthController {
    private $authService;
    private $activityLog;
    
    public function __construct() {
        $this->authService = new AuthService();
        $this->activityLog = ActivityLogService::getInstance();
    }
    
    /**
     * Show login form
     */
    public function showLogin() {
        // If already logged in, redirect to dashboard
        if ($this->authService->check()) {
            redirect('/dashboard.php');
        }
        
        // Generate CSRF token
        $csrfToken = CsrfMiddleware::generateToken();
        
        // Load login view
        require __DIR__ . '/../../resources/views/auth/login.php';
    }
    
    /**
     * Handle login request
     */
    public function login() {
        // Validate CSRF token
        (new CsrfMiddleware())->handle();
        
        // Rate limiting
        $ip = \App\Services\SecurityService::getClientIp();
        $rateLimiter = new \App\Services\RateLimiter();
        $rateLimitKey = 'login:' . $ip;

        if (!$rateLimiter->attempt($rateLimitKey, 5, 900)) {
            $retryAfter = $rateLimiter->retryAfter($rateLimitKey, 900);
            flash('error', 'Too many login attempts. Please try again in ' . ceil($retryAfter / 60) . ' minutes.');
            redirect('/login.php');
        }

        // Get input
        $email = trim((string) (input('login') ?? input('email') ?? '')); // username or email
        $password = (string) input('password');
        $remember = input('remember') === 'on';
        
        // Validate input
        if ($email === '' || $password === '') {
            flash('error', 'Enter your username or email and your password.');
            setOld(['login' => $email]);
            redirect('/login.php');
        }
        
        // Attempt login
        $result = $this->authService->attempt($email, $password);
        
        if (!$result['success']) {
            // Log failed authentication attempt
            $this->activityLog->logSecurity('auth_failed', 'Failed login attempt', [
                'login' => $email,
                'reason' => $result['message'],
            ], '/login.php', 'POST');
            
            flash('error', $result['message']);
            setOld(['login' => $email]);
            redirect('/login.php');
        }

        // Successful login — clear rate limit
        $rateLimiter->clear($rateLimitKey);
        
        // Clear old input
        clearOld();
        
        // Set remember me cookie if checked (secure flags)
        if ($remember) {
            setcookie('remember_user', $email, [
                'expires' => time() + (86400 * 30),
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        
        // Flash success message
        flash('success', 'Welcome back, ' . $result['user']['name'] . '!');
        
        // Redirect to dashboard
        redirect('/dashboard.php');
    }
    
    /**
     * Handle logout request
     */
    public function logout() {
        $this->authService->logout();
        flash('success', 'You have been logged out successfully.');
        redirect('/login.php');
    }
    
    /**
     * API login (for AJAX requests)
     */
    public function apiLogin() {
        // Validate CSRF token
        (new CsrfMiddleware())->handle();

        // Rate limiting
        $ip = \App\Services\SecurityService::getClientIp();
        $rateLimiter = new \App\Services\RateLimiter();
        $rateLimitKey = 'login:' . $ip;

        if (!$rateLimiter->attempt($rateLimitKey, 5, 900)) {
            $retryAfter = $rateLimiter->retryAfter($rateLimitKey, 900);
            jsonResponse([
                'success' => false,
                'message' => 'Too many login attempts. Try again in ' . ceil($retryAfter / 60) . ' minutes.'
            ], 429);
        }
        
        // Get input
        $email = trim((string) (input('login') ?? input('email') ?? ''));
        $password = (string) input('password');
        
        // Validate input
        if ($email === '' || $password === '') {
            jsonResponse([
                'success' => false,
                'message' => 'Enter your username or email and your password.'
            ], 400);
        }
        
        // Attempt login
        $result = $this->authService->attempt($email, $password);
        
        if (!$result['success']) {
            // Log failed authentication attempt
            $this->activityLog->logSecurity('auth_failed', 'Failed API login attempt', [
                'login' => $email,
                'reason' => $result['message'],
            ], '/api/auth', 'POST');
            
            jsonResponse($result, 401);
        }

        // Clear rate limit on success
        $rateLimiter->clear($rateLimitKey);

        jsonResponse($result, 200);
    }
}
