<?php

/**
 * Builds the live demo of the documentation site: the real dashboard and
 * trace page, with the answers of Zamu's API for sample traces saved as
 * static data.
 *
 *   php docs/demo/build.php <output folder>
 *
 * The sample traces are recorded by seed.php into a temporary database. Every
 * API request the two pages can make is then answered by Zamu's own
 * Server::handle(), in this process, and saved in api.js. static-api.js
 * serves those answers to the pages in place of the API.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Wepesi\Zamu\Database;
use Wepesi\Zamu\Server;

$out = $argv[1] ?? null;
if ($out === null) {
    fwrite(STDERR, "Usage: php docs/demo/build.php <output folder>\n");
    exit(1);
}
if (!is_dir($out) && !mkdir($out, 0777, true)) {
    fwrite(STDERR, "Cannot create $out\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
$database = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zamu-demo-' . getmypid() . '.sqlite';

// 1. Record the sample traces.
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/seed.php');
putenv('ZAMU_DATABASE=' . $database);
// The sample traces come from a shop called duka: the dashboard shows its name.
putenv('ZAMU_PROJECT=duka');
exec($command, $output, $status);
if ($status !== 0 || $output === []) {
    fwrite(STDERR, "seed.php failed\n");
    exit(1);
}
$traceIds = $output;

// 2. Answer every request the pages can make.
$db = new Database($database);

/** Same key as static-api.js: the path, then the parameters sorted by name. */
function demoKey(string $path, array $query): string
{
    ksort($query);
    return $query === [] ? $path : $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

$answers = [];
$ask = static function (string $path, array $query = []) use ($db, &$answers): void {
    $key = demoKey($path, $query);
    if (isset($answers[$key])) {
        return;
    }
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $key;
    $_GET = $query;
    http_response_code(200);
    ob_start();
    Server::handle($db);
    $body = (string)ob_get_clean();
    $answers[$key] = ['status' => http_response_code() ?: 200, 'body' => $body];
};

$eventTypes = ['', 'click', 'form_submit', 'fetch', 'fetch_error', 'xhr', 'xhr_error', 'error', 'unhandled_rejection',
    'console_error', 'console_warn', 'web_vital', 'lifecycle', 'session_context'];

$ask('/api/apps');
$ask('/api/health');
// The demo's database is a temporary file of the build machine: show the
// paths an app that installed Zamu would see.
$health = json_decode($answers['/api/health']['body'], true);
$health['database'] = 'vendor/wepesi/zamu/data/traces.sqlite';
$health['config'] = 'vendor/wepesi/zamu/config/config.json';
$answers['/api/health']['body'] = json_encode($health);
foreach (['', 'duka', 'blog'] as $app) {
    $filter = $app === '' ? [] : ['app_id' => $app];
    $ask('/api/metrics', $filter);
    $ask('/api/events/web-vitals', $filter);
    $ask('/api/events/summary', $filter);
    $ask('/api/traces', ['limit' => '10', 'offset' => '0'] + $filter);
    foreach (['', 'frontend', 'backend'] as $source) {
        $ask('/api/traces', ['limit' => '20', 'offset' => '0'] + ($source === '' ? [] : ['source' => $source]) + $filter);
    }
    $ask('/api/events', ['type' => 'web_vital', 'limit' => '50'] + $filter);
    foreach ($eventTypes as $type) {
        $ask('/api/events', ['limit' => '50', 'offset' => '0'] + ($type === '' ? [] : ['type' => $type]) + $filter);
    }
    $ask('/api/events/errors', ['limit' => '50'] + $filter);
    foreach ([100, 250, 500, 1000, 2000, 3000] as $threshold) {
        $ask('/api/traces/slow', ['threshold' => $threshold . 'ms', 'limit' => '20', 'offset' => '0'] + $filter);
    }
}
// Exports are large: only the unfiltered ones, served for every filter.
$ask('/api/export', ['format' => 'json']);
$ask('/api/export', ['format' => 'csv']);
foreach ($traceIds as $id) {
    $ask('/api/traces/' . $id);
    $ask('/api/events/summary', ['trace_id' => $id]);
    $ask('/api/events/timeline', ['trace_id' => $id]);
    $ask('/api/events', ['trace_id' => $id, 'limit' => '500']);
    $ask('/api/events', ['limit' => '50', 'offset' => '0', 'trace_id' => $id]);
}

// A request with parameters the demo did not foresee (another threshold, a
// trace ID typed by hand) gets the answer for the same path, filtered by app
// when it was, then without parameters.
foreach (array_keys($answers) as $key) {
    $parts = parse_url($key);
    parse_str($parts['query'] ?? '', $query);
    if (preg_match('#^/api/traces/[^/]+$#', $parts['path']) && !in_array($parts['path'], ['/api/traces/slow', '/api/traces/errors'], true)) {
        continue;
    }
    $fallbacks = [demoKey($parts['path'], array_intersect_key($query, ['app_id' => true])), $parts['path']];
    if ($parts['path'] === '/api/export') {
        $fallbacks = [];
    }
    foreach ($fallbacks as $fallback) {
        $answers[$fallback] = $answers[$fallback] ?? $answers[$key];
    }
}

foreach ($answers as $key => $answer) {
    if ($answer['status'] !== 200) {
        fwrite(STDERR, "The demo API answered $key with {$answer['status']}: {$answer['body']}\n");
        exit(1);
    }
}

$db = null;
@unlink($database);

file_put_contents(
    $out . '/api.js',
    "// Answers of Zamu's API for the sample traces, recorded by docs/demo/build.php.\n"
    . 'window.ZAMU_DEMO_API = ' . json_encode($answers, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . ";\n"
);

// The failed checkout, the first sample trace, at a fixed address for the home page.
$checkout = 'trace-detail.html?id=' . rawurlencode($traceIds[0]);
file_put_contents($out . '/checkout.html', <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Zamu demo: a failed checkout</title>
    <meta http-equiv="refresh" content="0; url=$checkout">
</head>
<body>
    <p><a href="$checkout">Open the failed checkout trace</a></p>
</body>
</html>

HTML);
copy(__DIR__ . '/static-api.js', $out . '/static-api.js');
copy($root . '/public/zamu.css', $out . '/zamu.css');

// 3. The pages themselves, loading the static API before their own scripts.
$inject = "<meta charset=\"UTF-8\">\n    <script src=\"api.js\"></script>\n    <script src=\"static-api.js\"></script>";
foreach (['dashboard.html', 'trace-detail.html'] as $page) {
    $html = (string)file_get_contents($root . '/public/' . $page);
    $count = 0;
    $html = preg_replace('#<meta charset="UTF-8">#i', $inject, $html, 1, $count);
    // The examples page is not part of the website: link to the documentation.
    $html = str_replace('href="examples.html"', 'href="../setup.html"', $html);
    if ($count !== 1) {
        fwrite(STDERR, "No <meta charset> in public/$page\n");
        exit(1);
    }
    file_put_contents($out . '/' . $page, $html);
}

echo 'Demo built with ' . count($traceIds) . ' traces and ' . count($answers) . " API answers.\n";
