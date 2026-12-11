<?php

namespace Wepesi\Zamu;

use Exception;

/**
 * Zamu HTTP API: receives traces from the browser SDK and serves the data
 * shown by the dashboard. All routes are under /api, for example
 * POST /api/trace-collector or GET /api/traces.
 */
class Server
{
    /**
     * Handle the current request and write the JSON response.
     */
    public static function handle(): void
    {
        header('Content-Type: application/json');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-Trace-ID, X-App-ID');

        // Handle preflight
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            return;
        }

        try {
            // Load configuration
            $configPath = __DIR__ . '/../config/config.json';
            if (!file_exists($configPath)) {
                throw new Exception("Config file not found at $configPath");
            }
            $config = json_decode(file_get_contents($configPath), true);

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
            // Routes live under /api
            $path = preg_replace('#^/api#', '', $path);

            // Route requests
            if ($path === '/trace-collector' && $method === 'POST') {
                self::handleTraceCollection($collector);
            } elseif (preg_match('#^/traces(?:/(?P<traceId>[a-f0-9\-]+))?$#', $path, $matches) && $method === 'GET') {
                self::handleTraceQuery($database, $matches['traceId'] ?? null);
            } elseif ($path === '/traces/errors' && $method === 'GET') {
                self::handleErrorQuery($database);
            } elseif ($path === '/traces/slow' && $method === 'GET') {
                self::handleSlowQuery($database);
            } elseif ($path === '/queries/slow' && $method === 'GET') {
                self::handleSlowQueriesQuery($database);
            } elseif ($path === '/metrics' && $method === 'GET') {
                self::handleMetricsQuery($database);
            } elseif ($path === '/events/summary' && $method === 'GET') {
                self::handleEventsSummary($database);
            } elseif ($path === '/events/web-vitals' && $method === 'GET') {
                self::handleWebVitals($database);
            } elseif ($path === '/events/errors' && $method === 'GET') {
                self::handleErrorEvents($database);
            } elseif ($path === '/events/timeline' && $method === 'GET') {
                self::handleEventTimeline($database);
            } elseif ($path === '/events' && $method === 'GET') {
                self::handleEventsQuery($database);
            } elseif ($path === '/export' && $method === 'GET') {
                self::handleExport($database);
            } elseif ($path === '/apps' && $method === 'GET') {
                self::handleApps($database);
            } elseif ($path === '/cleanup' && $method === 'POST') {
                self::handleCleanup($database, $config);
            } elseif ($path === '/demo-trace' && $method === 'POST') {
                self::handleDemoTrace();
            } elseif ($path === '/health' && $method === 'GET') {
                self::handleHealth();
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
    }

    private static function handleTraceCollection($collector)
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

    private static function handleTraceQuery($database, $traceId = null)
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

    private static function handleErrorQuery($database)
    {
        $limit = $_GET['limit'] ?? 50;
        $offset = $_GET['offset'] ?? 0;

        $errors = $database->getErrors((int)$limit, (int)$offset);
        echo json_encode(['errors' => $errors]);
    }

    private static function handleSlowQuery($database)
    {
        $threshold = $_GET['threshold'] ?? 500;
        $limit = $_GET['limit'] ?? 50;
        $offset = $_GET['offset'] ?? 0;

        // Parse threshold (e.g., "500ms" → 500)
        $threshold = (int)preg_replace('/[^0-9]/', '', $threshold);

        $traces = $database->getSlowTraces($threshold, (int)$limit, (int)$offset);
        echo json_encode(['slow_traces' => $traces, 'threshold' => $threshold]);
    }

    private static function handleSlowQueriesQuery($database)
    {
        $threshold = $_GET['threshold'] ?? 100;
        $limit = $_GET['limit'] ?? 50;

        $threshold = (int)preg_replace('/[^0-9]/', '', $threshold);

        $queries = $database->getSlowQueries($threshold, (int)$limit);
        echo json_encode(['slow_queries' => $queries, 'threshold' => $threshold]);
    }

    private static function handleMetricsQuery($database)
    {
        $appId = $_GET['app_id'] ?? null;
        $metrics = $database->getMetrics($appId);
        $eventMetrics = $database->getEventMetrics($appId);
        $metrics['events'] = $eventMetrics;
        echo json_encode($metrics);
    }

    private static function handleEventsQuery($database)
    {
        $traceId = $_GET['trace_id'] ?? null;
        $type = $_GET['type'] ?? null;
        $limit = (int)($_GET['limit'] ?? 100);
        $offset = (int)($_GET['offset'] ?? 0);

        $events = $database->getEvents($traceId, $type, $limit, $offset);
        echo json_encode(['events' => $events]);
    }

    private static function handleEventsSummary($database)
    {
        $traceId = $_GET['trace_id'] ?? null;
        $summary = $database->getEventsSummary($traceId);
        echo json_encode(['summary' => $summary]);
    }

    private static function handleWebVitals($database)
    {
        $traceId = $_GET['trace_id'] ?? null;
        $vitals = $database->getWebVitals($traceId);
        echo json_encode(['vitals' => $vitals]);
    }

    private static function handleErrorEvents($database)
    {
        $limit = (int)($_GET['limit'] ?? 50);
        $offset = (int)($_GET['offset'] ?? 0);
        $errors = $database->getErrorEvents($limit, $offset);
        echo json_encode(['errors' => $errors]);
    }

    private static function handleEventTimeline($database)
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

    private static function handleExport($database)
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

    private static function handleCleanup($database, $config)
    {
        $retentionDays = $config['database']['retention_days'] ?? 30;
        $database->cleanup((int)$retentionDays);
        echo json_encode(['success' => true, 'message' => "Cleaned up traces older than $retentionDays days"]);
    }

    private static function handleDemoTrace()
    {
        // Generate a unique trace_id for this backend trace
        // (don't reuse the frontend trace_id from X-Trace-ID header)
        $backendTraceId = bin2hex(random_bytes(16)) . '-' . time();
        Zamu::init([
            'component' => 'DemoController',
            'traceId' => $backendTraceId
        ]);
        $traceId = Zamu::getTraceId();

        // Record a page action
        Zamu::recordAction('process_order', [
            'order_id' => 'ORD-' . rand(1000, 9999),
            'customer' => 'demo_user'
        ]);

        // Record successful DB query
        Zamu::recordQuery(
            'SELECT * FROM users WHERE email = ? AND active = 1',
            2.34, 1, null
        );

        // Record failed DB query
        Zamu::recordQuery(
            'INSERT INTO orders (user_id, total) VALUES (?, ?)',
            0.8, 0,
            'SQLSTATE[23000]: Integrity constraint violation: UNIQUE constraint failed'
        );

        // Record successful API call
        Zamu::recordApiCall(
            'https://api.stripe.com/v1/charges', 'POST', 200, 145.7, 2048, null
        );

        // Record failed API call
        Zamu::recordApiCall(
            'https://api.inventory.example.com/stock/check', 'GET', 503, 3200.0, 0,
            'Service Unavailable: inventory service down'
        );

        // Record a custom event
        Zamu::recordEvent('order', 'order_processed', [
            'total' => 149.99, 'items' => 3, 'payment' => 'stripe'
        ]);

        // Record an error as event (not recordError which overwrites the trace action)
        Zamu::recordEvent('error', 'Inventory check failed for SKU-789', [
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

    private static function handleApps($database)
    {
        $appIds = $database->getAppIds();
        echo json_encode(['apps' => $appIds]);
    }

    private static function handleHealth()
    {
        echo json_encode([
            'status' => 'healthy',
            'timestamp' => date('c'),
            'version' => '1.0.0'
        ]);
    }
}
