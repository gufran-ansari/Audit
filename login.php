<?php
/**
 * Login Page
 * 
 * Entry point for user authentication
 */

require __DIR__ . '/app/bootstrap.php';

use App\Controllers\AuthController;

$controller = new AuthController();

if (input('action') === 'logout') {
    // Logout must be a POST with a CSRF token so other sites cannot log users out.
    if (isMethod('POST')) {
        (new \App\Middleware\CsrfMiddleware())->handle();
        $controller->logout();
    }
    redirect('/dashboard.php');
}

if (isMethod('POST')) {
    $controller->login();
}

$controller->showLogin();
