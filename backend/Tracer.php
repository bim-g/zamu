<?php

namespace backend;

use backend\Database;
use Exception;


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
     * Record an action
     */
    public function recordAction($action, $metadata = null, $durationMs = null)
    {
        try {
            if (!$durationMs) {
                $durationMs = $this->getElapsedMs();
            }

            $this->database->createTrace(
                $this->getTraceId(),
                'backend',
                $this->component,
                $action,
                $durationMs,
                null,
                null,
                $metadata,
                $this->appId
            );
        } catch (Exception $e) {
            // Silently fail to avoid breaking the application
            error_log("Trace recording failed: " . $e->getMessage());
        }

        return $this;
    }

    /**
     * Record an error
     */
    public function recordError($errorMessage, $errorStack = null, $metadata = null)
    {
        try {
            $this->database->createTrace(
                $this->getTraceId(),
                'backend',
                $this->component,
                'error',
                $this->getElapsedMs(),
                $errorMessage,
                $errorStack,
                $metadata,
                $this->appId
            );
        } catch (Exception $e) {
            error_log("Error trace recording failed: " . $e->getMessage());
        }

        return $this;
    }

    /**
     * Record an event (action that occurred)
     */
    public function recordEvent($eventType, $eventName = null, $metadata = null)
    {
        try {
            $this->database->recordEvent(
                $this->getTraceId(),
                $eventType,
                $eventName,
                $this->getElapsedMs(),
                $metadata,
                null, // userAgent
                null, // url
                null, // status
                null, // errorMessage
                null, // errorStack
                null, // timestamp (use default)
                $this->appId
            );
        } catch (Exception $e) {
            error_log("Event recording failed: " . $e->getMessage());
        }

        return $this;
    }

    /**
     * Record a database query
     */
    public function recordQuery($query, $durationMs, $rowsAffected = null, $error = null)
    {
        try {
            $this->database->recordQuery(
                $this->getTraceId(),
                $query,
                $durationMs,
                $rowsAffected,
                $error
            );
        } catch (Exception $e) {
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
            $this->database->recordApiCall(
                $this->getTraceId(),
                $endpoint,
                $method,
                $statusCode,
                $durationMs,
                $responseSize,
                $error
            );
        } catch (Exception $e) {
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
        } catch (Exception $e) {
            $duration = (microtime(true) - $start) * 1000;
            $this->recordError($e->getMessage(), $e->getTraceAsString(), $metadata);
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
        } catch (Exception $e) {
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
        } catch (Exception $e) {
            $duration = (microtime(true) - $start) * 1000;
            $this->recordApiCall($url, 'GET', 0, $duration, null, $e->getMessage());
            throw $e;
        }
    }
}
