<?php

namespace Wepesi\Zamu;

use Exception;
use Throwable;

/**
 * Trace Collector
 * Handles incoming trace data from frontend and backend
 */
class TraceCollector
{
    private $database;

    public function __construct(Database $database)
    {
        $this->database = $database;
    }

    /**
     * Process incoming trace data
     * Each item from the frontend is an event with: trace_id, source, type, name, duration_ms, metadata, etc.
     */
    public function collect($traceData)
    {
        if (!is_array($traceData)) {
            throw new Exception("Invalid trace data format");
        }

        $traceId = $traceData['trace_id'] ?? null;
        if (!$traceId) {
            throw new Exception("Trace ID is required");
        }

        $source = $traceData['source'] ?? 'frontend';
        $appId = $traceData['app_id'] ?? null;

        // Ensure the trace record exists (without overwriting)
        $this->database->createTraceIfNotExists($traceId, $source, null, $appId);

        // Map frontend fields to event storage
        $eventType = $traceData['type'] ?? $traceData['component'] ?? 'unknown';
        $eventName = $traceData['name'] ?? $traceData['action'] ?? null;
        $durationMs = $traceData['duration_ms'] ?? null;
        $metadata = $traceData['metadata'] ?? null;
        $userAgent = $traceData['user_agent'] ?? null;
        $url = $traceData['url'] ?? null;
        $status = $traceData['status'] ?? null;
        $errorMessage = $traceData['error_message'] ?? null;
        $errorStack = $traceData['error_stack'] ?? null;
        $timestamp = $traceData['timestamp'] ?? null;

        // Store as event
        $this->database->recordEvent(
            $traceId,
            $eventType,
            $eventName,
            $durationMs,
            $metadata,
            $userAgent,
            $url,
            $status !== null ? (string)$status : null,
            $errorMessage,
            $errorStack,
            $timestamp,
            $appId,
            $source
        );

        // Process nested events if present (backward compatibility)
        if (!empty($traceData['events']) && is_array($traceData['events'])) {
            foreach ($traceData['events'] as $event) {
                $this->database->recordEvent(
                    $traceId,
                    $event['type'] ?? 'unknown',
                    $event['name'] ?? null,
                    $event['duration_ms'] ?? null,
                    $event['metadata'] ?? null,
                    $event['user_agent'] ?? $userAgent,
                    $event['url'] ?? null,
                    isset($event['status']) ? (string)$event['status'] : null,
                    $event['error_message'] ?? null,
                    $event['error_stack'] ?? null,
                    $event['timestamp'] ?? null,
                    $event['app_id'] ?? $appId,
                    $source
                );
            }
        }

        return $traceId;
    }

    /**
     * Batch collect multiple traces/events
     */
    public function collectBatch($traces)
    {
        $results = [];
        $seenTraces = [];

        foreach ($traces as $traceData) {
            try {
                $traceId = $traceData['trace_id'] ?? null;

                // Create trace record once per batch for each unique trace_id
                if ($traceId && !isset($seenTraces[$traceId])) {
                    $source = $traceData['source'] ?? 'frontend';
                    $appId = $traceData['app_id'] ?? null;
                    $this->database->createTraceIfNotExists($traceId, $source, null, $appId);
                    $seenTraces[$traceId] = true;
                }

                $traceId = $this->collect($traceData);
                $results[] = [
                    'trace_id' => $traceId,
                    'success' => true
                ];
            } catch (Throwable $e) {
                $results[] = [
                    'error' => $e->getMessage(),
                    'success' => false
                ];
            }
        }
        return $results;
    }
}
