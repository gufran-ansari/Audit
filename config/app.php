<?php
/**
 * Application Configuration
 * 
 * This file loads environment variables and provides application-wide configuration
 */

// Return the cached config if this file was already loaded (it may be
// required from several places; functions below must only be declared once).
if (isset($GLOBALS['__app_config'])) {
    return $GLOBALS['__app_config'];
}

// Load environment variables from .env file
if (!function_exists('loadEnv')) {
function loadEnv($path) {
    if (!file_exists($path)) {
        return;
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0 || strpos($line, '=') === false) {
            continue;
        }

        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        // Strip matching surrounding quotes: APP_NAME="Audit withGufran"
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
            $value = substr($value, 1, -1);
        }

        if (!array_key_exists($name, $_ENV)) {
            putenv(sprintf('%s=%s', $name, $value));
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}
}

// Load .env file
loadEnv(__DIR__ . '/../.env');

// Helper function to get environment variables
if (!function_exists('env')) {
function env($key, $default = null) {
    $value = getenv($key);
    
    if ($value === false) {
        return $default;
    }
    
    // Convert string booleans to actual booleans
    switch (strtolower($value)) {
        case 'true':
        case '(true)':
            return true;
        case 'false':
        case '(false)':
            return false;
        case 'empty':
        case '(empty)':
            return '';
        case 'null':
        case '(null)':
            return null;
    }
    
    return $value;
}
}

// Application configuration
return $GLOBALS['__app_config'] = [
    'name' => env('APP_NAME', 'Audit withGufran'),
    'env' => env('APP_ENV', 'production'),
    'debug' => env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),
    'key' => env('APP_KEY', ''),
    
    'paths' => [
        'base' => env('BASE_PATH', '/'),
        'assets' => env('ASSETS_PATH', '/assets'),
    ],
    
    'session' => [
        'lifetime' => (int) env('SESSION_LIFETIME', 7200),
        'name' => env('SESSION_NAME', 'audit_session'),
        'secure' => env('SESSION_SECURE', false),
    ],
    
    'csrf' => [
        'token_name' => env('CSRF_TOKEN_NAME', 'csrf_token'),
    ],
];
