<?php

/**
 * Zamu Monitoring & Tracing Solution
 * Main Backend API
 */

// Enable error reporting
use backend\Database;
use backend\TraceCollector;

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Set JSON header
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Trace-ID, X-App-ID');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Load configuration
    $configPath = __DIR__ . '/../config/config.json';
    if (!file_exists($configPath)) {
        throw new Exception("Config file not found at $configPath");
    }
    $config = json_decode(file_get_contents($configPath), true);

    // Load classes
    require_once __DIR__ . '/Database.php';
    require_once __DIR__ . '/Tracer.php';
    require_once __DIR__ . '/TraceCollector.php';

    // Initialize database
    $dbPath = $config['database']['path'] ?? __DIR__ . '/../data/traces.sqlite';
    if (!is_dir(dirname($dbPath))) {
        mkdir(dirname($dbPath), 0755, true);
    }
    $database = new Database($dbPath);
    $collector = new TraceCollector($database);

    // Parse request
    $method = $_SERVER['REQUEST_METHOD'];
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    // Strip both /backend and /backend/index.php from path
    $path = preg_replace('#^/backend(/index\.php)?#', '', $path);

    // Route requests
    if ($path === '/trace-collector' && $method === 'POST') {
        handleTraceCollection($collector);
    } elseif (preg_match('#^/traces(?:/(?P<traceId>[a-f0-9\-]+))?$#', $path, $matches) && $method === 'GET') {
        handleTraceQuery($database, $matches['traceId'] ?? null);
    } elseif ($path === '/traces/errors' && $method === 'GET') {
        handleErrorQuery($database);
    } elseif ($path === '/traces/slow' && $method === 'GET') {
        handleSlowQuery($database);
    } elseif ($path === '/queries/slow' && $method === 'GET') {
        handleSlowQueriesQuery($database);
    } elseif ($path === '/metrics' && $method === 'GET') {
        handleMetricsQuery($database);
    } elseif ($path === '/events/summary' && $method === 'GET') {
        handleEventsSummary($database);
    } elseif ($path === '/events/web-vitals' && $method === 'GET') {
        handleWebVitals($database);
    } elseif ($path === '/events/errors' && $method === 'GET') {
        handleErrorEvents($database);
    } elseif ($path === '/events/timeline' && $method === 'GET') {
        handleEventTimeline($database);
    } elseif ($path === '/events' && $method === 'GET') {
        handleEventsQuery($database);
    } elseif ($path === '/export' && $method === 'GET') {
        handleExport($database);
    } elseif ($path === '/apps' && $method === 'GET') {
        handleApps($database);
    } elseif ($path === '/cleanup' && $method === 'POST') {
        handleCleanup($database, $config);
    } elseif ($path === '/demo-trace' && $method === 'POST') {
        handleDemoTrace();
    } elseif ($path === '/health' && $method === 'GET') {
        handleHealth();
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Endpoint not found']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal Server Error',
        'message' => $e->getMessage()
    ]);
}

function handleTraceCollection($collector)
{
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (!$data) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON']);
        return;
    }

    // Inject app_id from X-App-ID header if not in payload
    $headerAppId = $_SERVER['HTTP_X_APP_ID'] ?? null;
    if ($headerAppId) {
        if (isset($data['trace_id']) && empty($data['app_id'])) {
            $data['app_id'] = $headerAppId;
        } elseif (isset($data[0])) {
            foreach ($data as &$item) {
                if (empty($item['app_id'])) {
                    $item['app_id'] = $headerAppId;
                }
            }
            unset($item);
        }
    }

    // Handle both single and batch requests
    if (isset($data['trace_id'])) {
        // Single trace
        $traceId = $collector->collect($data);
        echo json_encode(['success' => true, 'trace_id' => $traceId]);
    } elseif (is_array($data) && !isset($data[0]['trace_id']) === false) {
        // Batch traces
        $results = $collector->collectBatch($data);
        echo json_encode(['success' => true, 'results' => $results]);
    } else {
        // Treat as array of traces
        if (isset($data[0])) {
            $results = $collector->collectBatch($data);
            echo json_encode(['success' => true, 'results' => $results]);
        } else {
            $traceId = $collector->collect($data);
            echo json_encode(['success' => true, 'trace_id' => $traceId]);
        }
    }
}

function handleTraceQuery($database, $traceId = null)
{
    if ($traceId) {
        $trace = $database->getTrace($traceId);
        if (!$trace) {
            http_response_code(404);
            echo json_encode(['error' => 'Trace not found']);
            return;
        }
        echo json_encode($trace);
    } else {
        $limit = $_GET['limit'] ?? 100;
        $offset = $_GET['offset'] ?? 0;
        $filters = [
            'source' => $_GET['source'] ?? null,
            'component' => $_GET['component'] ?? null,
            'app_id' => $_GET['app_id'] ?? null,
            'start_date' => $_GET['start_date'] ?? null,
            'end_date' => $_GET['end_date'] ?? null,
        ];

        $traces = $database->getTraces((int)$limit, (int)$offset, array_filter($filters));
        echo json_encode(['traces' => $traces]);
    }
}

function handleErrorQuery($database)
{
    $limit = $_GET['limit'] ?? 50;
    $offset = $_GET['offset'] ?? 0;

    $errors = $database->getErrors((int)$limit, (int)$offset);
    echo json_encode(['errors' => $errors]);
}

function handleSlowQuery($database)
{
    $threshold = $_GET['threshold'] ?? 500;
    $limit = $_GET['limit'] ?? 50;
    $offset = $_GET['offset'] ?? 0;

    // Parse threshold (e.g., "500ms" → 500)
    $threshold = (int)preg_replace('/[^0-9]/', '', $threshold);

    $traces = $database->getSlowTraces($threshold, (int)$limit, (int)$offset);
    echo json_encode(['slow_traces' => $traces, 'threshold' => $threshold]);
}

function handleSlowQueriesQuery($database)
{
    $threshold = $_GET['threshold'] ?? 100;
    $limit = $_GET['limit'] ?? 50;

    $threshold = (int)preg_replace('/[^0-9]/', '', $threshold);

    $queries = $database->getSlowQueries($threshold, (int)$limit);
    echo json_encode(['slow_queries' => $queries, 'threshold' => $threshold]);
}

function handleMetricsQuery($database)
{
    $appId = $_GET['app_id'] ?? null;
    $metrics = $database->getMetrics($appId);
    $eventMetrics = $database->getEventMetrics($appId);
    $metrics['events'] = $eventMetrics;
    echo json_encode($metrics);
}

function handleEventsQuery($database)
{
    $traceId = $_GET['trace_id'] ?? null;
    $type = $_GET['type'] ?? null;
    $limit = (int)($_GET['limit'] ?? 100);
    $offset = (int)($_GET['offset'] ?? 0);

    $events = $database->getEvents($traceId, $type, $limit, $offset);
    echo json_encode(['events' => $events]);
}

function handleEventsSummary($database)
{
    $traceId = $_GET['trace_id'] ?? null;
    $summary = $database->getEventsSummary($traceId);
    echo json_encode(['summary' => $summary]);
}

function handleWebVitals($database)
{
    $traceId = $_GET['trace_id'] ?? null;
    $vitals = $database->getWebVitals($traceId);
    echo json_encode(['vitals' => $vitals]);
}

function handleErrorEvents($database)
{
    $limit = (int)($_GET['limit'] ?? 50);
    $offset = (int)($_GET['offset'] ?? 0);
    $errors = $database->getErrorEvents($limit, $offset);
    echo json_encode(['errors' => $errors]);
}

function handleEventTimeline($database)
{
    $traceId = $_GET['trace_id'] ?? null;
    if (!$traceId) {
        http_response_code(400);
        echo json_encode(['error' => 'trace_id is required']);
        return;
    }
    $limit = (int)($_GET['limit'] ?? 1000);
    $offset = (int)($_GET['offset'] ?? 0);
    $events = $database->getEventTimeline($traceId, $limit, $offset);
    $summary = $database->getEventsSummary($traceId);
    echo json_encode(['events' => $events, 'summary' => $summary, 'trace_id' => $traceId]);
}

function handleExport($database)
{
    $format = $_GET['format'] ?? 'json';
    $filters = [
        'source' => $_GET['source'] ?? null,
        'component' => $_GET['component'] ?? null,
        'start_date' => $_GET['start_date'] ?? null,
        'end_date' => $_GET['end_date'] ?? null,
    ];

    if ($format === 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="traces.csv"');
        echo $database->exportAsCsv(array_filter($filters));
    } else {
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="traces.json"');
        echo json_encode($database->exportAsJson(array_filter($filters)));
    }
}

function handleCleanup($database, $config)
{
    $retentionDays = $config['database']['retention_days'] ?? 30;
    $database->cleanup((int)$retentionDays);
    echo json_encode(['success' => true, 'message' => "Cleaned up traces older than $retentionDays days"]);
}

function handleDemoTrace()
{
    require_once __DIR__ . '/Zamu.php';
    // Generate a unique trace_id for this backend trace
    // (don't reuse the frontend trace_id from X-Trace-ID header)
    $backendTraceId = bin2hex(random_bytes(16)) . '-' . time();
    \backend\Zamu::init([
        'component' => 'DemoController',
        'traceId' => $backendTraceId
    ]);
    $traceId = \backend\Zamu::getTraceId();

    // Record a page action
    \backend\Zamu::recordAction('process_order', [
        'order_id' => 'ORD-' . rand(1000, 9999),
        'customer' => 'demo_user'
    ]);

    // Record successful DB query
    \backend\Zamu::recordQuery(
        'SELECT * FROM users WHERE email = ? AND active = 1',
        2.34, 1, null
    );

    // Record failed DB query
    \backend\Zamu::recordQuery(
        'INSERT INTO orders (user_id, total) VALUES (?, ?)',
        0.8, 0,
        'SQLSTATE[23000]: Integrity constraint violation: UNIQUE constraint failed'
    );

    // Record successful API call
    \backend\Zamu::recordApiCall(
        'https://api.stripe.com/v1/charges', 'POST', 200, 145.7, 2048, null
    );

    // Record failed API call
    \backend\Zamu::recordApiCall(
        'https://api.inventory.example.com/stock/check', 'GET', 503, 3200.0, 0,
        'Service Unavailable: inventory service down'
    );

    // Record a custom event
    \backend\Zamu::recordEvent('order', 'order_processed', [
        'total' => 149.99, 'items' => 3, 'payment' => 'stripe'
    ]);

    // Record an error as event (not recordError which overwrites the trace action)
    \backend\Zamu::recordEvent('error', 'Inventory check failed for SKU-789', [
        'stack' => "InventoryService.php:42\nOrderController.php:108",
        'sku' => 'SKU-789',
        'requested' => 5,
        'available' => 0
    ]);

    echo json_encode([
        'success' => true,
        'trace_id' => $traceId,
        'message' => 'Backend trace recorded with 2 queries, 2 API calls, 2 events, and 1 error'
    ]);
}

function handleApps($database)
{
    $appIds = $database->getAppIds();
    echo json_encode(['apps' => $appIds]);
}

function handleHealth()
{
    echo json_encode([
        'status' => 'healthy',
        'timestamp' => date('c'),
        'version' => '1.0.0'
    ]);
}
