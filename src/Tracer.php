<?php

namespace Wepesi\Zamu;

use Throwable;


/**
 * Tracer class for PHP application instrumentation
 * Provides easy-to-use methods for logging traces
 */
class Tracer
{
    private $database;
    private $traceId;
    private $startTime;
    private $component;
    private $appId;
    private $config;

    public function __construct(Database $database, $config = [])
    {
        $this->database = $database;
        $this->config = $config;
        $this->startTime = microtime(true);
    }

    /**
     * Set the trace ID (usually received from frontend)
     */
    public function setTraceId($traceId)
    {
        $this->traceId = $traceId;
        return $this;
    }

    /**
     * Get or generate trace ID
     */
    public function getTraceId()
    {
        if (!$this->traceId) {
            $this->traceId = $this->generateTraceId();
        }
        return $this->traceId;
    }

    /**
     * Generate a new trace ID
     */
    public static function generateTraceId()
    {
        return bin2hex(random_bytes(16)) . '-' . time();
    }

    /**
     * Set the current component
     */
    public function setComponent($component)
    {
        $this->component = $component;
        return $this;
    }

    /**
     * Get the current component
     */
    public function getComponent()
    {
        return $this->component;
    }

    /**
     * Set the app ID
     */
    public function setAppId($appId)
    {
        $this->appId = $appId;
        return $this;
    }

    /**
     * Get the app ID
     */
    public function getAppId()
    {
        return $this->appId;
    }

    /**
     * Record an action. It is stored as an "action" event under the trace;
     * the trace record is created if needed but never replaced, so the
     * browser's record and earlier PHP actions are kept.
     */
    public function recordAction($action, $metadata = null, $durationMs = null)
    {
        try {
            if (!$durationMs) {
                $durationMs = $this->getElapsedMs();
            }

            $this->database->ensureTrace($this->getTraceId(), 'backend', $this->component, $action, $durationMs, $this->appId);
            $this->storeEvent('action', $action, $durationMs, $metadata);
        } catch (Throwable $e) {
            // Silently fail to avoid breaking the application
            error_log("Trace recording failed: " . $e->getMessage());
        }

        return $this;
    }

    /**
     * Record an error. It is stored as an "error" event under the trace, and
     * the trace is marked as failed if it was not already.
     */
    public function recordError($errorMessage, $errorStack = null, $metadata = null)
    {
        try {
            $this->database->ensureTrace($this->getTraceId(), 'backend', $this->component, null, null, $this->appId);
            $this->storeEvent('error', $errorMessage, $this->getElapsedMs(), $metadata, $errorMessage, $errorStack);
            $this->database->markTraceError($this->getTraceId(), $errorMessage, $errorStack);
        } catch (Throwable $e) {
            error_log("Error trace recording failed: " . $e->getMessage());
        }

        return $this;
    }

    /**
     * Record a whole exception as an error: its message, and in the metadata
     * its class, file, line, code and previous exceptions. The stack holds the
     * stack traces of the exception and of each previous one.
     */
    public function recordException(Throwable $exception, $metadata = null)
    {
        $details = [
            'exception' => get_class($exception),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'code' => $exception->getCode(),
        ];
        $stack = self::describe($exception) . "\n" . $exception->getTraceAsString();

        $previous = [];
        for ($cause = $exception->getPrevious(); $cause !== null && count($previous) < 10; $cause = $cause->getPrevious()) {
            $previous[] = [
                'exception' => get_class($cause),
                'message' => $cause->getMessage(),
                'file' => $cause->getFile(),
                'line' => $cause->getLine(),
            ];
            $stack .= "\n\nCaused by " . self::describe($cause) . "\n" . $cause->getTraceAsString();
        }
        if ($previous) {
            $details['previous'] = $previous;
        }

        $message = $exception->getMessage() !== '' ? $exception->getMessage() : get_class($exception);

        return $this->recordError($message, $stack, array_merge($details, is_array($metadata) ? $metadata : []));
    }

    private static function describe(Throwable $exception): string
    {
        return get_class($exception) . ': ' . $exception->getMessage()
            . ' in ' . $exception->getFile() . ':' . $exception->getLine();
    }

    /**
     * Record an event (action that occurred)
     */
    public function recordEvent($eventType, $eventName = null, $metadata = null)
    {
        try {
            $this->database->ensureTrace($this->getTraceId(), 'backend', $this->component, null, null, $this->appId);
            $this->storeEvent($eventType, $eventName, $this->getElapsedMs(), $metadata);
        } catch (Throwable $e) {
            error_log("Event recording failed: " . $e->getMessage());
        }

        return $this;
    }

    private function storeEvent($eventType, $eventName, $durationMs, $metadata, $errorMessage = null, $errorStack = null)
    {
        $this->database->recordEvent(
            $this->getTraceId(),
            $eventType,
            $eventName,
            $durationMs,
            $metadata,
            null, // userAgent
            null, // url
            null, // status
            $errorMessage,
            $errorStack,
            null, // timestamp (now)
            $this->appId,
            'backend',
            $this->component
        );
    }

    /**
     * Record a database query
     */
    public function recordQuery($query, $durationMs, $rowsAffected = null, $error = null)
    {
        try {
            $this->database->ensureTrace($this->getTraceId(), 'backend', $this->component, null, null, $this->appId);
            $this->database->recordQuery(
                $this->getTraceId(),
                $query,
                $durationMs,
                $rowsAffected,
                $error
            );
        } catch (Throwable $e) {
            error_log("Query trace recording failed: " . $e->getMessage());
        }

        return $this;
    }

    /**
     * Record an external API call
     */
    public function recordApiCall(
        $endpoint,
        $method,
        $statusCode,
        $durationMs,
        $responseSize = null,
        $error = null
    ) {
        try {
            $this->database->ensureTrace($this->getTraceId(), 'backend', $this->component, null, null, $this->appId);
            $this->database->recordApiCall(
                $this->getTraceId(),
                $endpoint,
                $method,
                $statusCode,
                $durationMs,
                $responseSize,
                $error
            );
        } catch (Throwable $e) {
            error_log("API call trace recording failed: " . $e->getMessage());
        }

        return $this;
    }

    /**
     * Get elapsed time in milliseconds
     */
    public function getElapsedMs()
    {
        return (microtime(true) - $this->startTime) * 1000;
    }

    /**
     * Wrap a closure with tracing
     */
    public function trace($name, callable $callback, $metadata = null)
    {
        $start = microtime(true);
        try {
            $result = $callback();
            $duration = (microtime(true) - $start) * 1000;
            $this->recordAction($name, $metadata, $duration);
            return $result;
        } catch (Throwable $e) {
            $duration = (microtime(true) - $start) * 1000;
            $this->recordException($e, $metadata);
            throw $e;
        }
    }

    /**
     * Wrap a database query
     */
    public function traceQuery($query, callable $callback)
    {
        $start = microtime(true);
        try {
            $result = $callback();
            $duration = (microtime(true) - $start) * 1000;
            $rowsAffected = null;
            if (is_object($result) && method_exists($result, 'rowCount')) {
                $rowsAffected = $result->rowCount();
            }
            $this->recordQuery($query, $duration, $rowsAffected);
            return $result;
        } catch (Throwable $e) {
            $duration = (microtime(true) - $start) * 1000;
            $this->recordQuery($query, $duration, null, $e->getMessage());
            throw $e;
        }
    }

    /**
     * Wrap an HTTP request
     */
    public function traceHttpRequest($url, callable $callback)
    {
        $start = microtime(true);
        try {
            $result = $callback();
            $duration = (microtime(true) - $start) * 1000;
            $statusCode = isset($result['http_code']) ? $result['http_code'] : 200;
            $responseSize = isset($result['content']) ? strlen($result['content']) : 0;
            $this->recordApiCall($url, 'GET', $statusCode, $duration, $responseSize);
            return $result;
        } catch (Throwable $e) {
            $duration = (microtime(true) - $start) * 1000;
            $this->recordApiCall($url, 'GET', 0, $duration, null, $e->getMessage());
            throw $e;
        }
    }
}
