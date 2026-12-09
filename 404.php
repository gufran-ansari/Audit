<?php
/**
 * 404 page. Apache sends every missing address here (ErrorDocument in .htaccess);
 * PHP pages call renderNotFound() for records that don't exist.
 */
require_once __DIR__ . '/app/bootstrap.php';

http_response_code(404);
$errorCode = 404;
require __DIR__ . '/resources/views/errors/error.php';
