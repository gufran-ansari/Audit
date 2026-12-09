<?php
/**
 * Application Entry Point
 *
 * The single dynamic entry for the app. Sends authenticated users to the
 * dashboard and everyone else to the login page. There is no static markup
 * here — all UI lives in the dynamic PHP pages (/dashboard/, /projects/,
 * project.php, /settings/, report.php).
 */

// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

// require __DIR__ . '/app/bootstrap.php';

// use App\Services\AuthService;

// $authService = new AuthService();

// if ($authService->check()) {
//     redirect('/dashboard/');
// } else {
//     redirect('/login/');
// }

require __DIR__ . '/app/bootstrap.php';

use App\Services\AuthService;

$authService = new AuthService();

if ($authService->check()) {
    redirect('/dashboard/');
} else {
    redirect('/login/');
}