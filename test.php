<?php

/**
 * Quick Test Script for Zamu Monitoring Solution
 * Run this to verify everything is working correctly
 */

use backend\Database;
use backend\Tracer;

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "═══════════════════════════════════════════════════════\n";
echo "Zamu Monitoring & Tracing Solution - Test Script\n";
echo "═══════════════════════════════════════════════════════\n\n";

// Test 1: Check PHP version
echo "[1/7] Checking PHP version...\n";
$version = phpversion();
if (version_compare($version, '7.4.0', '>=')) {
    echo "✓ PHP $version (OK)\n\n";
} else {
    echo "✗ PHP $version (Requires PHP 7.4 or higher)\n\n";
    exit(1);
}

// Test 2: Check SQLite extension
echo "[2/7] Checking SQLite extension...\n";
if (extension_loaded('pdo_sqlite')) {
    echo "✓ SQLite PDO extension loaded\n\n";
} else {
    echo "✗ SQLite PDO extension not found\n\n";
    exit(1);
}

// Test 3: Check file permissions
echo "[3/7] Checking file permissions...\n";
$dataDir = './data';
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
    echo "✓ Data directory created\n";
} else {
    echo "✓ Data directory exists\n";
}

if (is_writable($dataDir)) {
    echo "✓ Data directory is writable\n\n";
} else {
    echo "✗ Data directory is not writable\n\n";
    exit(1);
}

// Test 4: Load classes
echo "[4/7] Loading backend classes...\n";
try {
    require_once './backend/Database.php';
    require_once './backend/Tracer.php';
    require_once './backend/TraceCollector.php';
    echo "✓ All classes loaded successfully\n\n";
} catch (Exception $e) {
    echo "✗ Error loading classes: " . $e->getMessage() . "\n\n";
    exit(1);
}

// Test 5: Initialize database
echo "[5/7] Initializing database...\n";
try {
    $database = new Database('./data/traces.sqlite');
    echo "✓ Database initialized\n\n";
} catch (Exception $e) {
    echo "✗ Database initialization failed: " . $e->getMessage() . "\n\n";
    exit(1);
}

// Test 6: Test basic operations
echo "[6/7] Testing basic operations...\n";
try {
    $tracer = new Tracer($database);
    $traceId = Tracer::generateTraceId();
    $tracer->setTraceId($traceId);
    $tracer->setComponent('TestComponent');

    // Record a test trace
    $tracer->recordAction('test_action', ['test' => true], 10.5);
    $database->recordEvent($traceId, 'test_event', 'test_name', 5.2);
    $database->recordQuery($traceId, "SELECT * FROM test", 2.1, 1);
    $database->recordApiCall($traceId, 'https://test.api/endpoint', 'GET', 200, 50.5, 1024);

    // Retrieve trace
    $trace = $database->getTrace($traceId);
    if ($trace && $trace['trace_id'] === $traceId) {
        echo "✓ Trace recording and retrieval working\n\n";
    } else {
        echo "✗ Trace retrieval failed\n\n";
        exit(1);
    }
} catch (Exception $e) {
    echo "✗ Operation failed: " . $e->getMessage() . "\n\n";
    exit(1);
}

// Test 7: Test metrics
echo "[7/7] Testing metrics...\n";
try {
    $metrics = $database->getMetrics();
    echo "✓ Metrics retrieved:\n";
    echo "  - Total traces: " . $metrics['total_traces'] . "\n";
    echo "  - Total events: " . count($trace['events']) . "\n";
    echo "  - Total queries: " . count($trace['queries']) . "\n";
    echo "  - Total API calls: " . count($trace['api_calls']) . "\n\n";
} catch (Exception $e) {
    echo "✗ Metrics retrieval failed: " . $e->getMessage() . "\n\n";
    exit(1);
}

echo "═══════════════════════════════════════════════════════\n";
echo "✓ All tests passed! System is ready to use.\n";
echo "═══════════════════════════════════════════════════════\n\n";

echo "Next steps:\n";
echo "1. Start the PHP server:\n";
echo "   Windows: start.bat\n";
echo "   Linux/macOS: chmod +x start.sh && ./start.sh\n\n";
echo "2. Open dashboard: http://localhost:8000/public/dashboard.html\n";
echo "3. Try demo app: http://localhost:8000/public/demo.html\n";
echo "4. Read documentation: ./docs/README.md\n";
