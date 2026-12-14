<?php

namespace Wepesi\Zamu;

use PDO;
use PDOException;
use Exception;

/**
 * Database Manager for lightweight tracing solution
 * Handles SQLite operations for traces and metrics
 */
class Database
{
    private $db;
    private $dbPath;
    private $initialized = false;

    public function __construct($dbPath)
    {
        $this->dbPath = $dbPath;
        $this->connect();
        $this->initializeSchema();
    }

    /**
     * The file this database is stored in.
     */
    public function path(): string
    {
        return (string)$this->dbPath;
    }

    /**
     * Connect to SQLite database
     */
    private function connect()
    {
        try {
            $this->db = new PDO('sqlite:' . $this->dbPath);
            $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (PDOException $e) {
            throw new Exception("Database connection failed: " . $e->getMessage());
        }
    }

    /**
     * Initialize database schema if not exists
     */
    private function initializeSchema()
    {
        if ($this->initialized) {
            return;
        }

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS traces (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trace_id TEXT NOT NULL UNIQUE,
                app_id TEXT,
                timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
                source TEXT NOT NULL,
                component TEXT,
                action TEXT,
                duration_ms REAL,
                error_message TEXT,
                error_stack TEXT,
                metadata TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trace_id TEXT NOT NULL,
                app_id TEXT,
                event_type TEXT NOT NULL,
                event_name TEXT,
                timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
                duration_ms REAL,
                metadata TEXT,
                FOREIGN KEY (trace_id) REFERENCES traces(trace_id)
            );

            CREATE TABLE IF NOT EXISTS db_queries (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trace_id TEXT NOT NULL,
                query TEXT NOT NULL,
                duration_ms REAL,
                rows_affected INTEGER,
                error_message TEXT,
                timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (trace_id) REFERENCES traces(trace_id)
            );

            CREATE TABLE IF NOT EXISTS api_calls (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trace_id TEXT NOT NULL,
                endpoint TEXT NOT NULL,
                method TEXT,
                status_code INTEGER,
                duration_ms REAL,
                response_size INTEGER,
                error_message TEXT,
                timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (trace_id) REFERENCES traces(trace_id)
            );

            CREATE INDEX IF NOT EXISTS idx_trace_id ON traces(trace_id);
            CREATE INDEX IF NOT EXISTS idx_timestamp ON traces(timestamp);
            CREATE INDEX IF NOT EXISTS idx_source ON traces(source);
            CREATE INDEX IF NOT EXISTS idx_error_message ON traces(error_message);
            CREATE INDEX IF NOT EXISTS idx_events_trace ON events(trace_id);
            CREATE INDEX IF NOT EXISTS idx_events_type ON events(event_type);
            CREATE INDEX IF NOT EXISTS idx_queries_trace ON db_queries(trace_id);
            CREATE INDEX IF NOT EXISTS idx_api_trace ON api_calls(trace_id);
        ");

        // Migration: add app_id column to traces table if it doesn't exist
        try {
            $this->db->exec("ALTER TABLE traces ADD COLUMN app_id TEXT");
        } catch (\Exception $e) {
            // Column already exists
        }

        // Migration: add new columns to events table if they don't exist
        $newColumns = ['user_agent', 'url', 'status', 'error_message', 'error_stack', 'app_id', 'source', 'component'];
        foreach ($newColumns as $col) {
            try {
                $this->db->exec("ALTER TABLE events ADD COLUMN $col TEXT");
            } catch (\Exception $e) {
                // Column already exists
            }
        }

        // Create indexes for app_id (after migration ensures columns exist)
        try {
            $this->db->exec("CREATE INDEX IF NOT EXISTS idx_app_id ON traces(app_id)");
            $this->db->exec("CREATE INDEX IF NOT EXISTS idx_events_app_id ON events(app_id)");
        } catch (\Exception $e) {
            // Indexes already exist or column issue
        }

        $this->initialized = true;
    }

    /**
     * Create or update a trace record
     */
    public function createTrace(
        $traceId,
        $source,
        $component = null,
        $action = null,
        $durationMs = null,
        $errorMessage = null,
        $errorStack = null,
        $metadata = null,
        $appId = null
    ) {
        $stmt = $this->db->prepare("
            INSERT OR REPLACE INTO traces
            (trace_id, source, component, action, duration_ms, error_message, error_stack, metadata, app_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $traceId,
            $source,
            $component,
            $action,
            $durationMs,
            $errorMessage,
            $errorStack,
            $metadata ? json_encode($metadata) : null,
            $appId
        ]);
    }

    /**
     * Make sure the trace record exists without replacing it: a new record is
     * created, an existing one only gets the fields it does not have yet. The
     * trace duration keeps the longest duration seen.
     *
     * The browser and PHP share one trace ID, so neither may overwrite what
     * the other recorded.
     */
    public function ensureTrace($traceId, $source, $component = null, $action = null, $durationMs = null, $appId = null)
    {
        $this->createTraceIfNotExists($traceId, $source, null, $appId);

        $stmt = $this->db->prepare("
            UPDATE traces SET
                component = COALESCE(component, ?),
                action = COALESCE(action, ?),
                app_id = COALESCE(app_id, ?),
                duration_ms = CASE
                    WHEN ? IS NULL THEN duration_ms
                    WHEN duration_ms IS NULL OR duration_ms < ? THEN ?
                    ELSE duration_ms
                END
            WHERE trace_id = ?
        ");

        return $stmt->execute([$component, $action, $appId, $durationMs, $durationMs, $durationMs, $traceId]);
    }

    /**
     * Mark a trace as failed with its first error; later errors are kept as
     * events and do not replace it.
     */
    public function markTraceError($traceId, $errorMessage, $errorStack = null)
    {
        $stmt = $this->db->prepare("
            UPDATE traces SET error_message = ?, error_stack = ?
            WHERE trace_id = ? AND error_message IS NULL
        ");

        return $stmt->execute([$errorMessage, $errorStack, $traceId]);
    }

    /**
     * Create a trace record only if it doesn't already exist
     */
    public function createTraceIfNotExists($traceId, $source, $metadata = null, $appId = null)
    {
        $stmt = $this->db->prepare("
            INSERT OR IGNORE INTO traces (trace_id, source, metadata, app_id)
            VALUES (?, ?, ?, ?)
        ");

        return $stmt->execute([
            $traceId,
            $source,
            $metadata ? json_encode($metadata) : null,
            $appId
        ]);
    }

    /**
     * Record a frontend/backend event
     */
    public function recordEvent(
        $traceId,
        $eventType,
        $eventName = null,
        $durationMs = null,
        $metadata = null,
        $userAgent = null,
        $url = null,
        $status = null,
        $errorMessage = null,
        $errorStack = null,
        $timestamp = null,
        $appId = null,
        $source = null,
        $component = null
    ) {
        $stmt = $this->db->prepare("
            INSERT INTO events (trace_id, event_type, event_name, duration_ms, metadata, user_agent, url, status, error_message, error_stack, timestamp, app_id, source, component)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $traceId,
            $eventType,
            $eventName,
            $durationMs,
            $metadata ? (is_string($metadata) ? $metadata : json_encode($metadata)) : null,
            $userAgent,
            $url,
            $status,
            $errorMessage,
            $errorStack,
            $timestamp ?? self::now(),
            $appId,
            $source,
            $component
        ]);
    }

    /**
     * The current time in the format the browser SDK sends (UTC, ISO 8601
     * with milliseconds), so PHP and browser events sort together.
     */
    public static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\\TH:i:s.v\\Z');
    }

    /**
     * Record a database query
     */
    public function recordQuery(
        $traceId,
        $query,
        $durationMs,
        $rowsAffected = null,
        $errorMessage = null
    ) {
        $stmt = $this->db->prepare("
            INSERT INTO db_queries (trace_id, query, duration_ms, rows_affected, error_message)
            VALUES (?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $traceId,
            $query,
            $durationMs,
            $rowsAffected,
            $errorMessage
        ]);
    }

    /**
     * Record an API call
     */
    public function recordApiCall(
        $traceId,
        $endpoint,
        $method,
        $statusCode,
        $durationMs,
        $responseSize = null,
        $errorMessage = null
    ) {
        $stmt = $this->db->prepare("
            INSERT INTO api_calls (trace_id, endpoint, method, status_code, duration_ms, response_size, error_message)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $traceId,
            $endpoint,
            $method,
            $statusCode,
            $durationMs,
            $responseSize,
            $errorMessage
        ]);
    }

    /**
     * Get trace by ID with all related events
     */
    public function getTrace($traceId)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM traces WHERE trace_id = ?
        ");
        $stmt->execute([$traceId]);
        $trace = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$trace) {
            return null;
        }

        // Decode metadata
        if ($trace['metadata']) {
            $trace['metadata'] = json_decode($trace['metadata'], true);
        }

        // Get all events
        $stmt = $this->db->prepare("SELECT * FROM events WHERE trace_id = ? ORDER BY timestamp, id");
        $stmt->execute([$traceId]);
        $trace['events'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($trace['events'] as &$event) {
            if ($event['metadata']) {
                $event['metadata'] = json_decode($event['metadata'], true);
            }
        }

        // Get database queries
        $stmt = $this->db->prepare("SELECT * FROM db_queries WHERE trace_id = ? ORDER BY timestamp");
        $stmt->execute([$traceId]);
        $trace['queries'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get API calls
        $stmt = $this->db->prepare("SELECT * FROM api_calls WHERE trace_id = ? ORDER BY timestamp");
        $stmt->execute([$traceId]);
        $trace['api_calls'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $trace;
    }

    /**
     * Get all traces with optional filtering
     */
    public function getTraces($limit = 100, $offset = 0, $filters = [])
    {
        $query = "SELECT * FROM traces WHERE 1=1";
        $params = [];

        if (!empty($filters['source'])) {
            $query .= " AND source = ?";
            $params[] = $filters['source'];
        }

        if (!empty($filters['component'])) {
            $query .= " AND component = ?";
            $params[] = $filters['component'];
        }

        if (!empty($filters['app_id'])) {
            $query .= " AND app_id = ?";
            $params[] = $filters['app_id'];
        }

        if (!empty($filters['start_date'])) {
            $query .= " AND timestamp >= ?";
            $params[] = $filters['start_date'];
        }

        if (!empty($filters['end_date'])) {
            $query .= " AND timestamp <= ?";
            $params[] = $filters['end_date'];
        }

        $query .= " ORDER BY timestamp DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get error traces
     */
    public function getErrors($limit = 50, $offset = 0)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM traces 
            WHERE error_message IS NOT NULL 
            ORDER BY timestamp DESC 
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$limit, $offset]);
        $errors = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($errors as &$error) {
            if ($error['metadata']) {
                $error['metadata'] = json_decode($error['metadata'], true);
            }
        }

        return $errors;
    }

    /**
     * Get slow queries/traces
     */
    public function getSlowTraces($thresholdMs = 500, $limit = 50, $offset = 0)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM traces 
            WHERE duration_ms > ? 
            ORDER BY duration_ms DESC 
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$thresholdMs, $limit, $offset]);
        $traces = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($traces as &$trace) {
            if ($trace['metadata']) {
                $trace['metadata'] = json_decode($trace['metadata'], true);
            }
        }

        return $traces;
    }

    /**
     * Get slow database queries
     */
    public function getSlowQueries($thresholdMs = 100, $limit = 50)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM db_queries 
            WHERE duration_ms > ? 
            ORDER BY duration_ms DESC 
            LIMIT ?
        ");
        $stmt->execute([$thresholdMs, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get performance metrics
     */
    public function getMetrics($appId = null)
    {
        $metrics = [];
        $appFilter = $appId ? " WHERE app_id = ?" : "";
        $appFilterAnd = $appId ? " AND app_id = ?" : "";
        $appParams = $appId ? [$appId] : [];

        // Total traces
        $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM traces" . $appFilter);
        $stmt->execute($appParams);
        $metrics['total_traces'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        // Average duration
        $stmt = $this->db->prepare("SELECT AVG(duration_ms) as avg FROM traces WHERE duration_ms IS NOT NULL" . ($appId ? " AND app_id = ?" : ""));
        $stmt->execute($appParams);
        $metrics['avg_duration_ms'] = (float)($stmt->fetch(PDO::FETCH_ASSOC)['avg'] ?? 0);

        // Error count
        $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM traces WHERE error_message IS NOT NULL" . ($appId ? " AND app_id = ?" : ""));
        $stmt->execute($appParams);
        $metrics['error_count'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        // Total queries
        $stmt = $this->db->query("SELECT COUNT(*) as count FROM db_queries");
        $metrics['total_queries'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        // Average query time
        $stmt = $this->db->query("SELECT AVG(duration_ms) as avg FROM db_queries");
        $metrics['avg_query_ms'] = (float)($stmt->fetch(PDO::FETCH_ASSOC)['avg'] ?? 0);

        // Slowest trace
        $stmt = $this->db->prepare("SELECT MAX(duration_ms) as max FROM traces" . ($appId ? " WHERE app_id = ?" : ""));
        $stmt->execute($appParams);
        $metrics['max_duration_ms'] = (float)($stmt->fetch(PDO::FETCH_ASSOC)['max'] ?? 0);

        return $metrics;
    }

    /**
     * Get events for a trace in chronological order (timeline view)
     */
    public function getEventTimeline($traceId, $limit = 1000, $offset = 0)
    {
        $stmt = $this->db->prepare("
            SELECT * FROM events
            WHERE trace_id = ?
            ORDER BY timestamp ASC, id ASC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$traceId, $limit, $offset]);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($events as &$event) {
            if ($event['metadata']) {
                $event['metadata'] = json_decode($event['metadata'], true);
            }
        }

        return $events;
    }

    /**
     * Get events for a trace, optionally filtered by type
     */
    public function getEvents($traceId = null, $type = null, $limit = 100, $offset = 0)
    {
        $query = "SELECT * FROM events WHERE 1=1";
        $params = [];

        if ($traceId) {
            $query .= " AND trace_id = ?";
            $params[] = $traceId;
        }

        if ($type) {
            $query .= " AND event_type = ?";
            $params[] = $type;
        }

        $query .= " ORDER BY timestamp DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($events as &$event) {
            if ($event['metadata']) {
                $event['metadata'] = json_decode($event['metadata'], true);
            }
        }

        return $events;
    }

    /**
     * Get event count summary by type
     */
    public function getEventsSummary($traceId = null)
    {
        $query = "SELECT event_type, COUNT(*) as count FROM events";
        $params = [];

        if ($traceId) {
            $query .= " WHERE trace_id = ?";
            $params[] = $traceId;
        }

        $query .= " GROUP BY event_type ORDER BY count DESC";

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $summary = [];
        foreach ($rows as $row) {
            $summary[$row['event_type']] = (int)$row['count'];
        }

        return $summary;
    }

    /**
     * Get web vital events
     */
    public function getWebVitals($traceId = null)
    {
        $query = "SELECT * FROM events WHERE event_type = 'web_vital'";
        $params = [];

        if ($traceId) {
            $query .= " AND trace_id = ?";
            $params[] = $traceId;
        }

        $query .= " ORDER BY timestamp DESC";

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $vitals = [];
        foreach ($events as $event) {
            $meta = $event['metadata'] ? json_decode($event['metadata'], true) : [];
            $metric = $meta['metric'] ?? $event['event_name'] ?? null;
            if ($metric && !isset($vitals[$metric])) {
                $vitals[$metric] = [
                    'value' => $meta['value'] ?? $event['duration_ms'],
                    'rating' => $meta['rating'] ?? null,
                    'timestamp' => $event['timestamp'],
                    'trace_id' => $event['trace_id']
                ];
            }
        }

        return $vitals;
    }

    /**
     * Get error-type events across all traces
     */
    public function getErrorEvents($limit = 50, $offset = 0, $appId = null)
    {
        $errorTypes = "'error','fetch_error','xhr_error','unhandled_rejection','console_error','console_warn'";
        $appFilter = $appId ? " AND app_id = ?" : "";
        $stmt = $this->db->prepare("
            SELECT * FROM events
            WHERE event_type IN ($errorTypes)$appFilter
            ORDER BY timestamp DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute(array_merge($appId ? [$appId] : [], [$limit, $offset]));
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($events as &$event) {
            if ($event['metadata']) {
                $event['metadata'] = json_decode($event['metadata'], true);
            }
        }

        return $events;
    }

    /**
     * Get network events (fetch/xhr) for a trace
     */
    public function getNetworkEvents($traceId = null, $limit = 100)
    {
        $query = "SELECT * FROM events WHERE event_type IN ('fetch','fetch_error','xhr','xhr_error')";
        $params = [];

        if ($traceId) {
            $query .= " AND trace_id = ?";
            $params[] = $traceId;
        }

        $query .= " ORDER BY timestamp DESC LIMIT ?";
        $params[] = $limit;

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($events as &$event) {
            if ($event['metadata']) {
                $event['metadata'] = json_decode($event['metadata'], true);
            }
        }

        return $events;
    }

    /**
     * Get recent events across all traces
     */
    public function getRecentEvents($limit = 100, $type = null)
    {
        $query = "SELECT * FROM events WHERE 1=1";
        $params = [];

        if ($type) {
            $query .= " AND event_type = ?";
            $params[] = $type;
        }

        $query .= " ORDER BY timestamp DESC LIMIT ?";
        $params[] = $limit;

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($events as &$event) {
            if ($event['metadata']) {
                $event['metadata'] = json_decode($event['metadata'], true);
            }
        }

        return $events;
    }

    /**
     * Get aggregate event metrics
     */
    public function getEventMetrics($appId = null)
    {
        $metrics = [];
        $appFilter = $appId ? " WHERE app_id = ?" : "";
        $appFilterAnd = $appId ? " AND app_id = ?" : "";
        $appParams = $appId ? [$appId] : [];

        $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM events" . $appFilter);
        $stmt->execute($appParams);
        $metrics['total_events'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        $errorTypes = "'error','fetch_error','xhr_error','unhandled_rejection','console_error'";
        $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM events WHERE event_type IN ($errorTypes)" . ($appId ? " AND app_id = ?" : ""));
        $stmt->execute($appParams);
        $metrics['total_errors'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM events WHERE event_type IN ('fetch','fetch_error','xhr','xhr_error')" . ($appId ? " AND app_id = ?" : ""));
        $stmt->execute($appParams);
        $metrics['total_network'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM events WHERE event_type = 'web_vital'" . ($appId ? " AND app_id = ?" : ""));
        $stmt->execute($appParams);
        $metrics['total_vitals'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['count'];

        $stmt = $this->db->prepare("SELECT event_type, COUNT(*) as count FROM events" . $appFilter . " GROUP BY event_type ORDER BY count DESC");
        $stmt->execute($appParams);
        $metrics['by_type'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $metrics;
    }

    /**
     * Cleanup old traces (retention policy)
     */
    public function cleanup($retentionDays = 30)
    {
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$retentionDays} days"));

        $traceIds = [];
        $stmt = $this->db->prepare("SELECT trace_id FROM traces WHERE timestamp < ?");
        $stmt->execute([$cutoffDate]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $traceIds[] = $row['trace_id'];
        }

        foreach ($traceIds as $traceId) {
            $this->db->prepare("DELETE FROM events WHERE trace_id = ?")->execute([$traceId]);
            $this->db->prepare("DELETE FROM db_queries WHERE trace_id = ?")->execute([$traceId]);
            $this->db->prepare("DELETE FROM api_calls WHERE trace_id = ?")->execute([$traceId]);
        }

        $stmt = $this->db->prepare("DELETE FROM traces WHERE timestamp < ?");
        return $stmt->execute([$cutoffDate]);
    }

    /**
     * Export traces as JSON
     */
    public function exportAsJson($filters = [])
    {
        $traces = $this->getTraces(PHP_INT_MAX, 0, $filters);
        foreach ($traces as &$trace) {
            $trace['full_data'] = $this->getTrace($trace['trace_id']);
        }
        return $traces;
    }

    /**
     * Export traces as CSV
     */
    public function exportAsCsv($filters = [])
    {
        $traces = $this->getTraces(PHP_INT_MAX, 0, $filters);

        $csv = "Trace ID,Timestamp,Source,Component,Action,Duration (ms),Error\n";
        foreach ($traces as $trace) {
            $error = $trace['error_message'] ? str_replace('"', '""', $trace['error_message']) : '';
            $csv .= sprintf(
                '"%s","%s","%s","%s","%s",%s,"%s"' . "\n",
                $trace['trace_id'],
                $trace['timestamp'],
                $trace['source'],
                $trace['component'] ?? '',
                $trace['action'] ?? '',
                $trace['duration_ms'] ?? '',
                $error
            );
        }

        return $csv;
    }

    /**
     * Get list of distinct app IDs
     */
    public function getAppIds()
    {
        $stmt = $this->db->query("SELECT DISTINCT app_id FROM traces WHERE app_id IS NOT NULL ORDER BY app_id");
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'app_id');
    }

    /**
     * Get database instance
     */
    public function getConnection()
    {
        return $this->db;
    }
}
