<?php

namespace Wepesi\Zamu;

/**
 * Zamu PHP SDK - Single-class facade for application tracing
 *
 * Mirrors the frontend JS SDK pattern (Zamu.init / Zamu.recordEvent).
 * Wraps Database and Tracer internally so users never touch them directly.
 *
 * Usage:
 *   require 'vendor/autoload.php';
 *   use Wepesi\Zamu\Zamu;
 *
 *   Zamu::init(['component' => 'OrderController']);
 *
 *   Zamu::recordAction('page_load', ['page' => 'home']);
 *   Zamu::recordEvent('custom', 'user_signup', ['plan' => 'premium']);
 *   Zamu::recordError('Something failed', $e->getTraceAsString());
 *   Zamu::recordQuery('SELECT * FROM users', 2.5, 10);
 *   Zamu::recordApiCall('/api/users', 'GET', 200, 45.2, 1024);
 *
 *   $result = Zamu::trace('heavy_work', function() {
 *       return doExpensiveComputation();
 *   });
 */
class Zamu
{
    /** @var Tracer|null */
    private static $tracer = null;

    /** @var Database|null */
    private static $database = null;

    /** @var bool */
    private static $initialized = false;

    /** @var array */
    private static $config = [];

    /**
     * Initialize the Zamu SDK.
     *
     * Call once at the start of your application. Automatically loads config,
     * sets up the database connection, and reads the trace ID from the
     * frontend X-Trace-ID header if available.
     *
     * Options:
     *   'configPath'  => string  Path to config.json (Zamu's config/config.json if omitted)
     *   'dataPath'    => string  Path to traces.sqlite (else ZAMU_DATABASE, then the config)
     *   'component'   => string  Component name (e.g. 'OrderController')
     *   'traceId'     => string  Manual trace ID (auto-read from header if omitted)
     *   'appId'       => string  Application identifier for multi-app tracing
     *   'environment' => string  Environment label (e.g. 'production')
     *
     * @param array $options Configuration options
     */
    public static function init($options = [])
    {
        if (self::$initialized) {
            return;
        }

        // Same config and database as the API (see Config)
        self::$config = Config::load($options['configPath'] ?? null);
        $dbPath = Config::databasePath(self::$config, $options['dataPath'] ?? null);

        // Initialize Database and Tracer
        self::$database = new Database($dbPath);
        self::$tracer = new Tracer(self::$database, self::$config);

        // Set trace ID: manual > frontend header > auto-generate
        $traceId = $options['traceId']
            ?? $_SERVER['HTTP_X_TRACE_ID']
            ?? Tracer::generateTraceId();
        self::$tracer->setTraceId($traceId);

        // Set component if provided
        if (isset($options['component'])) {
            self::$tracer->setComponent($options['component']);
        }

        // Set app ID: manual > the browser's X-App-ID header > the request's host,
        // which is also the browser's default, so both sides name the app alike
        $appId = $options['appId']
            ?? $_SERVER['HTTP_X_APP_ID']
            ?? $_SERVER['HTTP_HOST']
            ?? null;
        if (is_string($appId) && $appId !== '') {
            self::$tracer->setAppId($appId);
        }

        self::$initialized = true;
    }

    // ========================================
    // Recording Methods
    // ========================================

    /**
     * Record an action (page load, user operation, etc.)
     *
     * @param string $action Action name
     * @param array|null $metadata Additional context
     * @param float|null $durationMs Duration in milliseconds
     */
    public static function recordAction($action, $metadata = null, $durationMs = null)
    {
        self::ensureInitialized();
        self::$tracer->recordAction($action, $metadata, $durationMs);
    }

    /**
     * Record a custom event
     *
     * @param string $eventType Event type (e.g. 'custom', 'order', 'auth')
     * @param string|null $eventName Event name (e.g. 'user_signup')
     * @param array|null $metadata Additional context
     */
    public static function recordEvent($eventType, $eventName = null, $metadata = null)
    {
        self::ensureInitialized();
        self::$tracer->recordEvent($eventType, $eventName, $metadata);
    }

    /**
     * Record an error
     *
     * @param string $message Error message
     * @param string|null $stack Stack trace
     * @param array|null $metadata Additional context
     */
    public static function recordError($message, $stack = null, $metadata = null)
    {
        self::ensureInitialized();
        self::$tracer->recordError($message, $stack, $metadata);
    }

    /**
     * Record a whole exception as an error in the current trace: its message,
     * class, file, line, code, stack trace and previous exceptions.
     *
     * Works as a Hitilafu error reporter:
     *   Hitilafu::register()->onError(fn (\Throwable $e) => Zamu::recordException($e));
     *
     * @param \Throwable $exception The exception or error
     * @param array|null $metadata Additional context
     */
    public static function recordException(\Throwable $exception, $metadata = null)
    {
        self::ensureInitialized();
        self::$tracer->recordException($exception, $metadata);
    }

    /**
     * Record a database query
     *
     * @param string $query SQL query string
     * @param float $durationMs Duration in milliseconds
     * @param int|null $rowsAffected Number of rows affected
     * @param string|null $error Error message if query failed
     */
    public static function recordQuery($query, $durationMs, $rowsAffected = null, $error = null)
    {
        self::ensureInitialized();
        self::$tracer->recordQuery($query, $durationMs, $rowsAffected, $error);
    }

    /**
     * Record an external API call
     *
     * @param string $endpoint API endpoint URL
     * @param string $method HTTP method (GET, POST, etc.)
     * @param int $statusCode HTTP response status code
     * @param float $durationMs Duration in milliseconds
     * @param int|null $responseSize Response body size in bytes
     * @param string|null $error Error message if the call failed
     */
    public static function recordApiCall(
        $endpoint,
        $method,
        $statusCode,
        $durationMs,
        $responseSize = null,
        $error = null
    ) {
        self::ensureInitialized();
        self::$tracer->recordApiCall($endpoint, $method, $statusCode, $durationMs, $responseSize, $error);
    }

    // ========================================
    // Wrapper Methods
    // ========================================

    /**
     * Wrap a closure with tracing - automatically measures duration and captures errors
     *
     * @param string $name Operation name
     * @param callable $callback The code to trace
     * @param array|null $metadata Additional context
     * @return mixed The return value of the callback
     */
    public static function trace($name, callable $callback, $metadata = null)
    {
        self::ensureInitialized();
        return self::$tracer->trace($name, $callback, $metadata);
    }

    /**
     * Wrap a database query - automatically measures duration, row count, and errors
     *
     * @param string $query SQL query string
     * @param callable $callback The query execution code
     * @return mixed The return value of the callback
     */
    public static function traceQuery($query, callable $callback)
    {
        self::ensureInitialized();
        return self::$tracer->traceQuery($query, $callback);
    }

    /**
     * Wrap an HTTP request - automatically tracks status, duration, size, and errors
     *
     * @param string $url Request URL
     * @param callable $callback The HTTP request code (should return ['content' => ..., 'http_code' => ...])
     * @return mixed The return value of the callback
     */
    public static function traceHttpRequest($url, callable $callback)
    {
        self::ensureInitialized();
        return self::$tracer->traceHttpRequest($url, $callback);
    }

    // ========================================
    // Utility Methods
    // ========================================

    /**
     * Get the current trace ID
     *
     * @return string
     */
    public static function getTraceId()
    {
        self::ensureInitialized();
        return self::$tracer->getTraceId();
    }

    /**
     * Set the trace ID manually
     *
     * @param string $id Trace ID
     */
    public static function setTraceId($id)
    {
        self::ensureInitialized();
        self::$tracer->setTraceId($id);
    }

    /**
     * Set the component name
     *
     * @param string $component Component name
     */
    public static function setComponent($component)
    {
        self::ensureInitialized();
        self::$tracer->setComponent($component);
    }

    /**
     * Set the app ID
     *
     * @param string $appId Application identifier
     */
    public static function setAppId($appId)
    {
        self::ensureInitialized();
        self::$tracer->setAppId($appId);
    }

    /**
     * Get the current app ID
     *
     * @return string|null
     */
    public static function getAppId()
    {
        self::ensureInitialized();
        return self::$tracer->getAppId();
    }

    /**
     * Generate a new trace ID without setting it
     *
     * @return string
     */
    public static function generateTraceId()
    {
        return Tracer::generateTraceId();
    }

    /**
     * Check if the SDK has been initialized
     *
     * @return bool
     */
    public static function isInitialized()
    {
        return self::$initialized;
    }

    /**
     * Get the loaded configuration
     *
     * @return array
     */
    public static function getConfig()
    {
        return self::$config;
    }

    // ========================================
    // Internal Methods
    // ========================================

    /**
     * Ensure init() has been called before using any SDK method
     *
     * @throws \RuntimeException if not initialized
     */
    private static function ensureInitialized()
    {
        if (!self::$initialized) {
            throw new \RuntimeException(
                'Zamu SDK not initialized. Call Zamu::init() before using any recording methods.'
            );
        }
    }
}
