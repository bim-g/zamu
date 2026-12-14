<?php

namespace Wepesi\Zamu;

use Throwable;

/**
 * Zamu HTTP API: receives traces from the browser SDK and serves the data
 * shown by the dashboard. All routes are under /api, for example
 * POST /api/trace-collector or GET /api/traces.
 */
class Server
{
    /**
     * Handle the current request and write the JSON response.
     *
     * @param Database|null $database The trace database; by default the one
     *                                Config resolves, shared with Zamu::init().
     */
    public static function handle(?Database $database = null): void
    {
        // A PHP warning printed into the response would break its JSON: log it.
        ini_set('display_errors', '0');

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
            // Same config and database as Zamu::init() (see Config)
            $config = Config::load();
            $database = $database ?? new Database(Config::databasePath($config));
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
                self::handleHealth($database, $config);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Endpoint not found']);
            }
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'error' => 'Internal Server Error',
                'message' => $e->getMessage()
            ]);
        }
    }

    /**
     * A query string parameter that must be a non-empty string; anything
     * else (missing, empty, or an array such as ?source[]=x) gives null.
     */
    private static function stringParam(string $name): ?string
    {
        $value = $_GET[$name] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * A numeric query string parameter such as limit=50 or threshold=500ms,
     * kept between 0 and 10000; anything without a number gives the default.
     */
    private static function intParam(string $name, int $default): int
    {
        $value = $_GET[$name] ?? null;
        if (!is_string($value) || !preg_match('/\d+/', $value, $match)) {
            return $default;
        }
        return min((int)$match[0], 10000);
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
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(['error' => 'Expected a JSON object or an array of objects']);
            return;
        }

        // Inject app_id from X-App-ID header if not in payload
        $headerAppId = $_SERVER['HTTP_X_APP_ID'] ?? null;
        if ($headerAppId) {
            if (isset($data['trace_id']) && empty($data['app_id'])) {
                $data['app_id'] = $headerAppId;
            } elseif (isset($data[0])) {
                foreach ($data as &$item) {
                    // Items that are not objects are reported by the collector.
                    if (is_array($item) && empty($item['app_id'])) {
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
            $limit = self::intParam('limit', 100);
            $offset = self::intParam('offset', 0);
            $filters = [
                'source' => self::stringParam('source'),
                'component' => self::stringParam('component'),
                'app_id' => self::stringParam('app_id'),
                'start_date' => self::stringParam('start_date'),
                'end_date' => self::stringParam('end_date'),
            ];

            $traces = $database->getTraces((int)$limit, (int)$offset, array_filter($filters));
            echo json_encode(['traces' => $traces]);
        }
    }

    private static function handleErrorQuery($database)
    {
        $limit = self::intParam('limit', 50);
        $offset = self::intParam('offset', 0);

        $errors = $database->getErrors((int)$limit, (int)$offset);
        echo json_encode(['errors' => $errors]);
    }

    private static function handleSlowQuery($database)
    {
        $threshold = self::intParam('threshold', 500);
        $limit = self::intParam('limit', 50);
        $offset = self::intParam('offset', 0);

        $traces = $database->getSlowTraces($threshold, (int)$limit, (int)$offset);
        echo json_encode(['slow_traces' => $traces, 'threshold' => $threshold]);
    }

    private static function handleSlowQueriesQuery($database)
    {
        $threshold = self::intParam('threshold', 100);
        $limit = self::intParam('limit', 50);

        $queries = $database->getSlowQueries($threshold, (int)$limit);
        echo json_encode(['slow_queries' => $queries, 'threshold' => $threshold]);
    }

    private static function handleMetricsQuery($database)
    {
        $appId = self::stringParam('app_id');
        $metrics = $database->getMetrics($appId);
        $eventMetrics = $database->getEventMetrics($appId);
        $metrics['events'] = $eventMetrics;
        echo json_encode($metrics);
    }

    private static function handleEventsQuery($database)
    {
        $traceId = self::stringParam('trace_id');
        $type = self::stringParam('type');
        $limit = self::intParam('limit', 100);
        $offset = self::intParam('offset', 0);

        $events = $database->getEvents($traceId, $type, $limit, $offset);
        echo json_encode(['events' => $events]);
    }

    private static function handleEventsSummary($database)
    {
        $traceId = self::stringParam('trace_id');
        $summary = $database->getEventsSummary($traceId);
        echo json_encode(['summary' => $summary]);
    }

    private static function handleWebVitals($database)
    {
        $traceId = self::stringParam('trace_id');
        $vitals = $database->getWebVitals($traceId);
        echo json_encode(['vitals' => $vitals]);
    }

    private static function handleErrorEvents($database)
    {
        $limit = self::intParam('limit', 50);
        $offset = self::intParam('offset', 0);
        $errors = $database->getErrorEvents($limit, $offset, self::stringParam('app_id'));
        echo json_encode(['errors' => $errors]);
    }

    private static function handleEventTimeline($database)
    {
        $traceId = self::stringParam('trace_id');
        if (!$traceId) {
            http_response_code(400);
            echo json_encode(['error' => 'trace_id is required']);
            return;
        }
        $limit = self::intParam('limit', 1000);
        $offset = self::intParam('offset', 0);
        $events = $database->getEventTimeline($traceId, $limit, $offset);
        $summary = $database->getEventsSummary($traceId);
        echo json_encode(['events' => $events, 'summary' => $summary, 'trace_id' => $traceId]);
    }

    private static function handleExport($database)
    {
        $format = self::stringParam('format') ?? 'json';
        $filters = [
            'source' => self::stringParam('source'),
            'component' => self::stringParam('component'),
            'start_date' => self::stringParam('start_date'),
            'end_date' => self::stringParam('end_date'),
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
        $retentionDays = Config::retentionDays($config);
        $database->cleanup($retentionDays);
        echo json_encode(['success' => true, 'message' => "Cleaned up traces older than $retentionDays days"]);
    }

    private static function handleDemoTrace()
    {
        // Reuse the browser's trace ID from the X-Trace-ID header, so the
        // browser's click and what PHP did end up in one trace.
        Zamu::init(['component' => 'DemoController']);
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

        // Record an error
        Zamu::recordError(
            'Inventory check failed for SKU-789',
            "InventoryService.php:42\nOrderController.php:108",
            ['sku' => 'SKU-789', 'requested' => 5, 'available' => 0]
        );

        echo json_encode([
            'success' => true,
            'trace_id' => $traceId,
            'message' => 'PHP recorded 1 action, 2 queries, 2 API calls, 1 event and 1 error in this trace'
        ]);
    }

    private static function handleApps($database)
    {
        $appIds = $database->getAppIds();
        echo json_encode(['apps' => $appIds]);
    }

    private static function handleHealth(Database $database, array $config)
    {
        echo json_encode([
            'status' => 'healthy',
            'timestamp' => date('c'),
            'version' => '0.2.0',
            'project' => Config::projectName($config),
            // For the dashboard's Database Maintenance card
            // Shown relative to the project folder, not as this machine's full path
            'database' => Config::displayPath($database->path()),
            'config' => Config::displayPath(Config::defaultConfigPath()),
            'retention_days' => Config::retentionDays($config)
        ]);
    }
}
