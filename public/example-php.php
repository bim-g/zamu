<?php

/**
 * Zamu - PHP Integration Example
 *
 * This page demonstrates how to use the Zamu SDK
 * to instrument your PHP backend. Each section runs live
 * and records real traces visible in the dashboard.
 */

// Load the Zamu SDK
require_once __DIR__ . '/../backend/Zamu.php';

use backend\Zamu;

// Initialize — that's it! Config, database, and trace ID are handled automatically.
Zamu::init(['component' => 'ExamplePage']);
$traceId = Zamu::getTraceId();

// Collect results from each example
$results = [];

// --- Example 1: Record an Action ---
try {
    Zamu::recordAction('page_load', ['page' => 'example-php', 'method' => $_SERVER['REQUEST_METHOD']]);
    $results['recordAction'] = ['success' => true, 'msg' => 'Action "page_load" recorded'];
} catch (Exception $e) {
    $results['recordAction'] = ['success' => false, 'msg' => $e->getMessage()];
}

// --- Example 2: Record a Custom Event ---
try {
    Zamu::recordEvent('custom', 'user_signup', ['plan' => 'premium', 'source' => 'landing_page']);
    $results['recordEvent'] = ['success' => true, 'msg' => 'Event "user_signup" recorded'];
} catch (Exception $e) {
    $results['recordEvent'] = ['success' => false, 'msg' => $e->getMessage()];
}

// --- Example 3: Record an Error ---
try {
    Zamu::recordError(
        'Payment gateway timeout',
        "PaymentService.php:42\nCheckoutController.php:108\nRouter.php:55",
        ['gateway' => 'stripe', 'amount' => 99.99, 'currency' => 'USD']
    );
    $results['recordError'] = ['success' => true, 'msg' => 'Error "Payment gateway timeout" recorded'];
} catch (Exception $e) {
    $results['recordError'] = ['success' => false, 'msg' => $e->getMessage()];
}

// --- Example 4: Record a Database Query ---
try {
    Zamu::recordQuery(
        'SELECT * FROM users WHERE email = ? AND active = 1',
        2.34,  // duration in ms
        1,     // rows affected
        null   // no error
    );
    $results['recordQuery'] = ['success' => true, 'msg' => 'Query recorded (2.34ms, 1 row)'];
} catch (Exception $e) {
    $results['recordQuery'] = ['success' => false, 'msg' => $e->getMessage()];
}

// --- Example 5: Record an API Call ---
try {
    Zamu::recordApiCall(
        'https://api.example.com/users/123',
        'GET',
        200,
        145.7,  // duration in ms
        2048,   // response size in bytes
        null    // no error
    );
    $results['recordApiCall'] = ['success' => true, 'msg' => 'API call to /users/123 recorded (200, 145.7ms)'];
} catch (Exception $e) {
    $results['recordApiCall'] = ['success' => false, 'msg' => $e->getMessage()];
}

// --- Example 6: Trace a Wrapped Operation ---
try {
    $result = Zamu::trace('compute_report', function () {
        // Simulate work
        usleep(5000); // 5ms
        return ['rows' => 42, 'total' => 1250.00];
    }, ['report_type' => 'monthly_sales']);
    $results['trace'] = ['success' => true, 'msg' => 'Wrapped operation completed: ' . json_encode($result)];
} catch (Exception $e) {
    $results['trace'] = ['success' => false, 'msg' => $e->getMessage()];
}

// --- Example 7: Record a Failed Query ---
try {
    Zamu::recordQuery(
        'INSERT INTO orders (user_id, total) VALUES (?, ?)',
        0.5,
        0,
        'SQLSTATE[23000]: Integrity constraint violation: UNIQUE constraint failed'
    );
    $results['recordQueryError'] = ['success' => true, 'msg' => 'Failed query recorded with error'];
} catch (Exception $e) {
    $results['recordQueryError'] = ['success' => false, 'msg' => $e->getMessage()];
}

// --- Example 8: Record a Failed API Call ---
try {
    Zamu::recordApiCall(
        'https://api.example.com/payments/charge',
        'POST',
        503,
        3200.0,
        0,
        'Service Unavailable: payment gateway down'
    );
    $results['recordApiCallError'] = ['success' => true, 'msg' => 'Failed API call recorded (503)'];
} catch (Exception $e) {
    $results['recordApiCallError'] = ['success' => false, 'msg' => $e->getMessage()];
}

// Read theme preference
$theme = 'light';
if (isset($_COOKIE['zamu-theme'])) {
    $theme = $_COOKIE['zamu-theme'] === 'dark' ? 'dark' : 'light';
}

// Helper to escape HTML
function e($str)
{
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function statusBadge($success)
{
    if ($success) {
        return '<span style="background: #10b981; color: white; padding: 2px 8px; border-radius: 4px; font-size: 10px; font-weight: 700;">OK</span>';
    }
    return '<span style="background: #dc2626; color: white; padding: 2px 8px; border-radius: 4px; font-size: 10px; font-weight: 700;">FAIL</span>';
}

?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($theme) ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PHP Integration Example - Zamu</title>
    <script>
        (function() {
            var t = localStorage.getItem('zamu-theme') || 'light';
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
    <link rel="stylesheet" href="zamu.css">
    <style>
        .example-container {
            max-width: 1100px;
            margin: 0 auto;
            padding: 20px;
        }

        .example-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
        }

        .example-header h1 {
            font-size: 24px;
            margin: 0;
        }

        .example-header-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .example-header-right a {
            color: var(--accent-link);
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }

        .example-section {
            margin-bottom: 32px;
        }

        .example-section h2 {
            font-size: 18px;
            color: var(--text-heading);
            margin-bottom: 12px;
            padding-bottom: 6px;
            border-bottom: 1px solid var(--border);
        }

        .example-section p {
            font-size: 13px;
            color: var(--text-secondary);
            margin-bottom: 12px;
            line-height: 1.6;
        }

        .example-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 12px;
        }

        .example-card h4 {
            font-size: 13px;
            color: var(--text-heading);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .code-snippet {
            background: var(--bg-inset);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 12px;
            font-family: 'Monaco', 'Menlo', 'Consolas', monospace;
            font-size: 12px;
            color: var(--text-primary);
            overflow-x: auto;
            white-space: pre;
            line-height: 1.5;
            margin-bottom: 10px;
        }

        .result-box {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            background: var(--bg-inset);
            border-radius: 4px;
            font-size: 12px;
            color: var(--text-secondary);
            font-family: 'Monaco', 'Menlo', monospace;
        }

        .trace-id-box {
            background: var(--bg-inset);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 12px;
            font-family: 'Monaco', 'Menlo', monospace;
            font-size: 13px;
            color: var(--accent-link);
            word-break: break-all;
            margin-bottom: 12px;
        }

        .info-box {
            background: var(--bg-inset);
            border-left: 3px solid var(--accent);
            padding: 12px 16px;
            border-radius: 0 6px 6px 0;
            font-size: 12px;
            color: var(--text-secondary);
            margin-bottom: 12px;
            line-height: 1.6;
        }
    </style>
</head>

<body>
    <div class="example-container">
        <div class="example-header">
            <h1>PHP Integration Example</h1>
            <div class="example-header-right">
                <a href="/public/dashboard.html">Dashboard</a>
                <a href="/public/example-js.html">JS Example</a>
                <button class="theme-toggle" onclick="toggleTheme()" title="Toggle theme">
                    <span class="theme-icon"></span>
                </button>
            </div>
        </div>

        <div class="info-box">
            This page runs real PHP tracing code on every load.
            All examples below executed with trace ID:
        </div>
        <div class="trace-id-box"><?= e($traceId) ?></div>
        <p style="font-size: 12px; color: var(--text-tertiary); margin-bottom: 24px;">
            <a href="/public/trace-detail.html?id=<?= e(urlencode($traceId)) ?>" style="color: var(--accent-link);">View
                this trace in the dashboard</a>
        </p>

        <!-- Section 1: Setup -->
        <div class="example-section">
            <h2>1. Setup</h2>
            <p>Include the Zamu SDK and initialize it. One require, one call &mdash; that's it.</p>

            <div class="example-card">
                <h4>Initialization</h4>
                <div class="code-snippet">require_once __DIR__ . '/../backend/Zamu.php';
                    use backend\Zamu;

                    Zamu::init(['component' => 'MyController']);</div>
                <p style="font-size: 11px; color: var(--text-tertiary); margin: 0;">
                    Config, database, and trace ID (from the frontend <code>X-Trace-ID</code> header) are handled
                    automatically.
                </p>
            </div>
        </div>

        <!-- Section 2: Record Actions -->
        <div class="example-section">
            <h2>2. Record Actions</h2>
            <p>Track high-level actions in your application (page loads, user operations, etc.).</p>

            <div class="example-card">
                <h4><?= statusBadge($results['recordAction']['success']) ?> recordAction()</h4>
                <div class="code-snippet">Zamu::recordAction('page_load', [
                    'page' => 'example-php',
                    'method' => $_SERVER['REQUEST_METHOD']
                    ]);</div>
                <div class="result-box"><?= e($results['recordAction']['msg']) ?></div>
            </div>
        </div>

        <!-- Section 3: Custom Events -->
        <div class="example-section">
            <h2>3. Custom Events</h2>
            <p>Record any custom event with a type, name, and metadata.</p>

            <div class="example-card">
                <h4><?= statusBadge($results['recordEvent']['success']) ?> recordEvent()</h4>
                <div class="code-snippet">Zamu::recordEvent('custom', 'user_signup', [
                    'plan' => 'premium',
                    'source' => 'landing_page'
                    ]);</div>
                <div class="result-box"><?= e($results['recordEvent']['msg']) ?></div>
            </div>
        </div>

        <!-- Section 4: Error Recording -->
        <div class="example-section">
            <h2>4. Error Recording</h2>
            <p>Capture errors with message, stack trace, and context metadata.</p>

            <div class="example-card">
                <h4><?= statusBadge($results['recordError']['success']) ?> recordError()</h4>
                <div class="code-snippet">try {
                    $gateway->charge($amount);
                    } catch (Exception $e) {
                    Zamu::recordError(
                    $e->getMessage(),
                    $e->getTraceAsString(),
                    ['gateway' => 'stripe', 'amount' => 99.99]
                    );
                    }</div>
                <div class="result-box"><?= e($results['recordError']['msg']) ?></div>
            </div>
        </div>

        <!-- Section 5: Database Queries -->
        <div class="example-section">
            <h2>5. Database Queries</h2>
            <p>Track individual database queries with timing, row count, and errors.</p>

            <div class="example-card">
                <h4><?= statusBadge($results['recordQuery']['success']) ?> recordQuery() &mdash; success</h4>
                <div class="code-snippet">Zamu::recordQuery(
                    'SELECT * FROM users WHERE email = ? AND active = 1',
                    2.34, // duration in ms
                    1, // rows affected
                    null // no error
                    );</div>
                <div class="result-box"><?= e($results['recordQuery']['msg']) ?></div>
            </div>

            <div class="example-card">
                <h4><?= statusBadge($results['recordQueryError']['success']) ?> recordQuery() &mdash; with error</h4>
                <div class="code-snippet">Zamu::recordQuery(
                    'INSERT INTO orders (user_id, total) VALUES (?, ?)',
                    0.5, 0,
                    'SQLSTATE[23000]: Integrity constraint violation'
                    );</div>
                <div class="result-box"><?= e($results['recordQueryError']['msg']) ?></div>
            </div>
        </div>

        <!-- Section 6: API Calls -->
        <div class="example-section">
            <h2>6. External API Calls</h2>
            <p>Track outgoing HTTP requests to external services.</p>

            <div class="example-card">
                <h4><?= statusBadge($results['recordApiCall']['success']) ?> recordApiCall() &mdash; success</h4>
                <div class="code-snippet">Zamu::recordApiCall(
                    'https://api.example.com/users/123',
                    'GET',
                    200, // status code
                    145.7, // duration in ms
                    2048, // response size in bytes
                    null // no error
                    );</div>
                <div class="result-box"><?= e($results['recordApiCall']['msg']) ?></div>
            </div>

            <div class="example-card">
                <h4><?= statusBadge($results['recordApiCallError']['success']) ?> recordApiCall() &mdash; with error
                </h4>
                <div class="code-snippet">Zamu::recordApiCall(
                    'https://api.example.com/payments/charge',
                    'POST',
                    503,
                    3200.0,
                    0,
                    'Service Unavailable: payment gateway down'
                    );</div>
                <div class="result-box"><?= e($results['recordApiCallError']['msg']) ?></div>
            </div>
        </div>

        <!-- Section 7: Wrapper Methods -->
        <div class="example-section">
            <h2>7. Wrapper Methods</h2>
            <p>Wrap closures to automatically measure duration and capture errors.</p>

            <div class="example-card">
                <h4><?= statusBadge($results['trace']['success']) ?> trace() &mdash; wrap any operation</h4>
                <div class="code-snippet">$result = Zamu::trace('compute_report', function() {
                    // Your code here - duration is measured automatically
                    $data = fetchReportData();
                    return processReport($data);
                    }, ['report_type' => 'monthly_sales']);

                    // If the closure throws, the error is recorded automatically</div>
                <div class="result-box"><?= e($results['trace']['msg']) ?></div>
            </div>

            <div class="example-card">
                <h4>traceQuery() &mdash; wrap a database query</h4>
                <div class="code-snippet">$users = Zamu::traceQuery(
                    'SELECT * FROM users WHERE active = 1',
                    function() use ($pdo) {
                    return $pdo->query('SELECT * FROM users WHERE active = 1');
                    }
                    );
                    // Duration, row count, and errors are recorded automatically</div>
            </div>

            <div class="example-card">
                <h4>traceHttpRequest() &mdash; wrap an HTTP request</h4>
                <div class="code-snippet">$response = Zamu::traceHttpRequest(
                    'https://api.example.com/data',
                    function() {
                    $ch = curl_init('https://api.example.com/data');
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    $content = curl_exec($ch);
                    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    return ['content' => $content, 'http_code' => $httpCode];
                    }
                    );
                    // Status code, duration, response size, and errors are tracked</div>
            </div>
        </div>

        <!-- Section 8: Frontend-Backend Connection -->
        <div class="example-section">
            <h2>8. Frontend-Backend Connection</h2>
            <p>Link frontend and backend traces using the <code>X-Trace-ID</code> header. The JS SDK sends this header
                with every <code>fetch()</code> and <code>XMLHttpRequest</code> automatically.</p>

            <div class="example-card">
                <h4>Automatic trace ID linking</h4>
                <div class="code-snippet">// Zamu::init() automatically reads the X-Trace-ID header
                    // from the frontend JS SDK. No manual setup needed:
                    Zamu::init(['component' => 'MyController']);

                    // All backend traces now share the same trace ID as the frontend.
                    // Both will appear together in the Zamu dashboard.

                    // You can also get or set the trace ID manually:
                    $traceId = Zamu::getTraceId();
                    Zamu::setTraceId('custom-trace-id');</div>
            </div>

            <div class="example-card">
                <h4>Full request lifecycle example</h4>
                <div class="code-snippet">// 1. Frontend sends fetch() with X-Trace-ID header (automatic)
                    // 2. PHP initializes with the frontend trace ID (automatic)
                    Zamu::init(['component' => 'OrderController']);

                    // 3. Trace the entire request
                    Zamu::trace('process_order', function() use ($orderId) {

                    // 4. Track database queries
                    $order = Zamu::traceQuery(
                    'SELECT * FROM orders WHERE id = ?',
                    function() use ($pdo, $orderId) {
                    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
                    $stmt->execute([$orderId]);
                    return $stmt->fetch();
                    }
                    );

                    // 5. Track external API calls
                    Zamu::recordApiCall('/api/inventory/check', 'POST', 200, 45.2, 512);

                    // 6. Record business events
                    Zamu::recordEvent('order', 'order_confirmed', [
                    'order_id' => $orderId,
                    'total' => $order['total']
                    ]);

                    return $order;
                    });</div>
            </div>
        </div>

        <!-- Summary -->
        <div class="example-section">
            <h2>Results Summary</h2>
            <p>All <?= count($results) ?> trace operations executed on this page load:</p>

            <div class="example-card" style="padding: 0; overflow: hidden;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                    <thead>
                        <tr>
                            <th
                                style="text-align: left; padding: 8px 12px; background: var(--bg-inset); color: var(--text-secondary); border-bottom: 1px solid var(--border);">
                                Method</th>
                            <th
                                style="text-align: left; padding: 8px 12px; background: var(--bg-inset); color: var(--text-secondary); border-bottom: 1px solid var(--border);">
                                Status</th>
                            <th
                                style="text-align: left; padding: 8px 12px; background: var(--bg-inset); color: var(--text-secondary); border-bottom: 1px solid var(--border);">
                                Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $method => $r): ?>
                            <tr>
                                <td
                                    style="padding: 8px 12px; border-bottom: 1px solid var(--border); font-family: monospace; color: var(--text-primary);">
                                    <?= e($method) ?>()</td>
                                <td style="padding: 8px 12px; border-bottom: 1px solid var(--border);">
                                    <?= statusBadge($r['success']) ?></td>
                                <td
                                    style="padding: 8px 12px; border-bottom: 1px solid var(--border); color: var(--text-secondary);">
                                    <?= e($r['msg']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p style="margin-top: 12px;">
                <a href="/public/trace-detail.html?id=<?= e(urlencode($traceId)) ?>" class="btn"
                    style="font-size: 12px; padding: 6px 14px;">View Trace in Dashboard</a>
            </p>
        </div>
    </div>

    <script>
        function toggleTheme() {
            var current = localStorage.getItem('zamu-theme') || 'light';
            var next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('zamu-theme', next);
            document.querySelectorAll('.theme-icon').forEach(function(el) {
                el.textContent = next === 'dark' ? '\u2600' : '\uD83C\uDF19';
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            var theme = localStorage.getItem('zamu-theme') || 'light';
            document.querySelectorAll('.theme-icon').forEach(function(el) {
                el.textContent = theme === 'dark' ? '\u2600' : '\uD83C\uDF19';
            });
        });
    </script>
</body>

</html>