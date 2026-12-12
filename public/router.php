<?php

/**
 * Entry point for PHP's built-in web server, started by `vendor/bin/zamu`:
 *
 *   php -S localhost:8765 -t public public/router.php
 *
 * Requests under /api go to the Zamu API; everything else (the dashboard,
 * trace.js, the demo pages) is served as a static file.
 */

require __DIR__ . '/autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($path === '/api' || strncmp($path, '/api/', 5) === 0) {
    \Wepesi\Zamu\Server::handle();
    return true;
}

if ($path === '/') {
    header('Content-Type: text/html; charset=UTF-8');
    readfile(__DIR__ . '/index.html');
    return true;
}

// The built-in server answers a missing file with index.html and status 200,
// which hides broken links: answer 404 instead.
$file = realpath(__DIR__ . $path);
if ($file === false || !is_file($file) || strncmp($file, realpath(__DIR__), strlen(realpath(__DIR__))) !== 0) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Not found: $path\n";
    return true;
}

// Let the built-in server send the file as it is.
return false;
