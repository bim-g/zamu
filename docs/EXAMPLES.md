# Usage Examples - Zamu Monitoring Solution

## Table of Contents
1. [Frontend Examples](#frontend-examples)
2. [Backend Examples](#backend-examples)
3. [Real-World Scenarios](#real-world-scenarios)

---

## Frontend Examples

### Example 1: Basic Setup with Auto-Capture

```html
<!DOCTYPE html>
<html>
<head>
  <title>My App</title>
  <script src="/frontend/trace.js"></script>
  <script>
    Zamu.init({
      collectUrl: 'http://localhost:8000/backend/index.php/trace-collector',
      environment: 'production',
      enableAutoCapture: true    // Automatically captures clicks, forms, requests
    });
  </script>
</head>
<body>
  <button id="submit">Submit</button>
  <script>
    // Zamu is now capturing:
    // - All button clicks
    // - All form submissions
    // - All fetch/AJAX requests
    // - All JavaScript errors
  </script>
</body>
</html>
```

### Example 2: Custom Event Tracking

```html
<script src="/frontend/trace.js"></script>
<script>
Zamu.init({ collectUrl: 'http://localhost:8000/backend/index.php/trace-collector' });

// Track page sections
document.addEventListener('scroll', () => {
  const scrollPercent = (window.scrollY / (document.body.scrollHeight - window.innerHeight)) * 100;
  
  if (scrollPercent > 25 && scrollPercent < 35) {
    Zamu.recordEvent('scroll_milestone', 'scrolled_25_percent', {
      scrollPercent: 25,
      timestamp: new Date().toISOString()
    });
  }
});

// Track video playback
const video = document.getElementById('my-video');
video.addEventListener('play', () => {
  Zamu.recordEvent('video', 'play_started', {
    videoId: 'my-video',
    duration: video.duration
  });
});

video.addEventListener('pause', () => {
  Zamu.recordEvent('video', 'play_paused', {
    videoId: 'my-video',
    currentTime: video.currentTime
  });
});
</script>
```

### Example 3: Performance Monitoring

```html
<script src="/frontend/trace.js"></script>
<script>
Zamu.init({ collectUrl: 'http://localhost:8000/backend/index.php/trace-collector' });

// Measure custom operations
async function fetchAndRender() {
  const startTime = performance.now();
  
  try {
    const response = await fetch('/api/data');
    const data = await response.json();
    
    // Render to DOM
    document.getElementById('content').innerHTML = renderData(data);
    
    const duration = performance.now() - startTime;
    Zamu.recordTiming('fetch_and_render', duration, {
      dataSize: JSON.stringify(data).length,
      itemCount: data.items?.length || 0
    });
    
  } catch (error) {
    Zamu.recordError('Fetch failed: ' + error.message);
  }
}

// Or use automatic timing
const tracer = {
  start: null,
  begin() {
    this.start = performance.now();
  },
  end(name) {
    const duration = performance.now() - this.start;
    Zamu.recordTiming(name, duration);
  }
};

tracer.begin();
expensiveComputation();
tracer.end('expensive_computation');
```

### Example 4: Error Handling

```html
<script src="/frontend/trace.js"></script>
<script>
Zamu.init({ collectUrl: 'http://localhost:8000/backend/index.php/trace-collector' });

// Manual error tracking
function riskyOperation() {
  try {
    // Code that might fail
    const result = JSON.parse(someString);
  } catch (error) {
    // Report to monitoring
    Zamu.recordError(
      'JSON parse failed: ' + error.message,
      error.stack,
      {
        operation: 'parse_config',
        input: someString.substring(0, 100)
      }
    );
    
    // Still throw for normal error handling
    throw error;
  }
}

// Automatic error handling is also enabled
window.addEventListener('error', (event) => {
  console.log('Zamu caught error:', event.message);
  // This is automatically tracked by Zamu
});
</script>
```

### Example 5: SPA Navigation Tracking

```html
<script src="/frontend/trace.js"></script>
<script>
Zamu.init({ collectUrl: 'http://localhost:8000/backend/index.php/trace-collector' });

// Single Page Application (SPA) example
class Router {
  constructor() {
    window.addEventListener('popstate', () => this.handleNavigation());
    document.addEventListener('click', (e) => {
      if (e.target.matches('[data-link]')) {
        e.preventDefault();
        this.navigate(e.target.getAttribute('href'));
      }
    });
  }

  navigate(path) {
    const startTime = performance.now();
    
    // Record navigation start
    Zamu.recordEvent('navigation', 'start', {
      from: window.location.pathname,
      to: path
    });

    // Simulate load
    this.loadPage(path).then(() => {
      const duration = performance.now() - startTime;
      
      // Record navigation complete
      Zamu.recordEvent('navigation', 'complete', {
        path: path,
        duration: duration
      });

      window.history.pushState(null, '', path);
    });
  }

  async loadPage(path) {
    // Load page content
  }

  handleNavigation() {
    Zamu.recordEvent('navigation', 'back_button', {
      path: window.location.pathname
    });
  }
}

new Router();
</script>
```

### Example 6: A/B Testing with Tracing

```html
<script src="/frontend/trace.js"></script>
<script>
Zamu.init({ collectUrl: 'http://localhost:8000/backend/index.php/trace-collector' });

// A/B test variant tracking
class ABTest {
  constructor(testName) {
    this.testName = testName;
    this.variant = this.getVariant();
    
    Zamu.recordEvent('experiment', 'variant_assigned', {
      test: testName,
      variant: this.variant
    });
  }

  getVariant() {
    // Determine variant (A or B)
    const seed = sessionStorage.getItem(`ab_${this.testName}`);
    if (!seed) {
      const newVariant = Math.random() > 0.5 ? 'B' : 'A';
      sessionStorage.setItem(`ab_${this.testName}`, newVariant);
      return newVariant;
    }
    return seed;
  }

  recordConversion(type = 'click') {
    Zamu.recordEvent('conversion', type, {
      test: this.testName,
      variant: this.variant
    });
  }
}

const checkoutTest = new ABTest('checkout_flow');
document.getElementById('checkout-btn').addEventListener('click', () => {
  checkoutTest.recordConversion('checkout_initiated');
});
</script>
```

---

## Backend Examples

### Example 1: Basic Request Instrumentation

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

// Initialize
$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);

// Set trace ID from frontend (via X-Trace-ID header)
$traceId = $_SERVER['HTTP_X_TRACE_ID'] ?? null;
if ($traceId) {
    $tracer->setTraceId($traceId);
}

// Set component name
$tracer->setComponent('UserController');

try {
    // Record the action
    $tracer->recordAction('process_login');

} catch (Exception $e) {
    $tracer->recordError($e->getMessage(), $e->getTraceAsString());
    http_response_code(500);
}
?>
```

### Example 2: Database Query Tracking

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);
$tracer->setComponent('UserRepository');
$tracer->setTraceId($_SERVER['HTTP_X_TRACE_ID'] ?? Tracer::generateTraceId());

try {
    // Track a single query
    $start = microtime(true);
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([123]);
    $duration = (microtime(true) - $start) * 1000;

    $user = $stmt->fetch();
    $tracer->recordQuery(
        "SELECT * FROM users WHERE id = ?",
        $duration,
        $stmt->rowCount()
    );

    // Or use the automatic wrapper
    $result = $tracer->traceQuery("SELECT * FROM posts WHERE user_id = ?", function() use ($pdo) {
        $stmt = $pdo->prepare("SELECT * FROM posts WHERE user_id = ?");
        $stmt->execute([123]);
        return $stmt->fetchAll();
    });

} catch (Exception $e) {
    $tracer->recordError('Database error', $e->getTraceAsString());
}
?>
```

### Example 3: External API Calls

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);
$tracer->setComponent('PaymentService');
$tracer->setTraceId($_SERVER['HTTP_X_TRACE_ID'] ?? Tracer::generateTraceId());

try {
    // Call external payment API
    $start = microtime(true);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://api.stripe.com/v1/charges');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'amount' => 9999,
        'currency' => 'usd',
        'source' => 'tok_visa'
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $responseSize = strlen($response);
    curl_close($ch);
    
    $duration = (microtime(true) - $start) * 1000;
    
    // Record the API call
    $tracer->recordApiCall(
        'https://api.stripe.com/v1/charges',
        'POST',
        $httpCode,
        $duration,
        $responseSize,
        $httpCode >= 400 ? 'HTTP ' . $httpCode : null
    );

    if ($httpCode >= 400) {
        throw new Exception("Payment API error: HTTP $httpCode");
    }

} catch (Exception $e) {
    $tracer->recordError($e->getMessage(), $e->getTraceAsString());
}
?>
```

### Example 4: Multi-Step Operation Tracing

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);
$tracer->setComponent('OrderProcessor');
$tracer->setTraceId($_SERVER['HTTP_X_TRACE_ID'] ?? Tracer::generateTraceId());

function processOrder($orderId, $tracer) {
    try {
        // Step 1: Validate order
        $tracer->recordEvent('validation', 'start');
        
        $tracer->traceQuery(
            "SELECT * FROM orders WHERE id = ?",
            function() use ($orderId) {
                global $pdo;
                $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
                $stmt->execute([$orderId]);
                return $stmt->fetch();
            }
        );
        
        $tracer->recordEvent('validation', 'complete');

        // Step 2: Calculate shipping
        $tracer->recordEvent('shipping', 'calculation_start');
        
        $result = $tracer->trace('calculate_shipping', function() {
            // Expensive calculation
            return calculateShippingCost();
        });
        
        $tracer->recordEvent('shipping', 'calculation_complete');

        // Step 3: Process payment
        $tracer->recordEvent('payment', 'processing_start');
        
        $tracer->recordApiCall(
            'https://payment.api.com/charge',
            'POST',
            200,
            45.5,
            1024
        );
        
        $tracer->recordEvent('payment', 'processing_complete');

        // Record final action
        $tracer->recordAction('order_processed', [
            'order_id' => $orderId,
            'status' => 'success'
        ]);

    } catch (Exception $e) {
        $tracer->recordError($e->getMessage(), $e->getTraceAsString());
        $tracer->recordAction('order_failed', [
            'order_id' => $orderId,
            'error' => $e->getMessage()
        ]);
        throw $e;
    }
}

processOrder(123, $tracer);
?>
```

### Example 5: Middleware Integration

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

class TracingMiddleware {
    private $database;
    private $tracer;

    public function __construct() {
        $this->database = new Database('./data/traces.sqlite');
        $this->tracer = new Tracer($this->database);

        // Get trace ID from request
        $traceId = $_SERVER['HTTP_X_TRACE_ID'] ?? Tracer::generateTraceId();
        $this->tracer->setTraceId($traceId);

        // Add trace ID to response
        header('X-Trace-ID: ' . $traceId);
    }

    public function handle($component) {
        $this->tracer->setComponent($component);
        return $this->tracer;
    }

    public function recordRequest() {
        $this->tracer->recordEvent('http', 'request_received', [
            'method' => $_SERVER['REQUEST_METHOD'],
            'path' => $_SERVER['REQUEST_URI'],
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
    }

    public function recordResponse($statusCode, $responseTime) {
        $this->tracer->recordEvent('http', 'response_sent', [
            'status_code' => $statusCode,
            'response_time_ms' => $responseTime
        ]);
    }

    public function getTracer() {
        return $this->tracer;
    }
}

// Usage in application
$middleware = new TracingMiddleware();
$tracer = $middleware->handle('ProductController');

$middleware->recordRequest();

$startTime = microtime(true);
// ... handle request ...
$responseTime = (microtime(true) - $startTime) * 1000;

$middleware->recordResponse(200, $responseTime);
?>
```

### Example 6: Error Monitoring

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);
$tracer->setComponent('ErrorHandler');

// Custom error handler
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    $tracer->recordError(
        "$errstr in $errfile:$errline",
        "Error #$errno",
        [
            'errno' => $errno,
            'errfile' => $errfile,
            'errline' => $errline
        ]
    );
    
    // Continue with default handling
    return false;
});

// Exception handler
set_exception_handler(function($exception) {
    $tracer->recordError(
        $exception->getMessage(),
        $exception->getTraceAsString(),
        [
            'exception_class' => get_class($exception),
            'code' => $exception->getCode()
        ]
    );
    
    http_response_code(500);
    echo json_encode(['error' => 'Internal Server Error']);
});
?>
```

---

## Real-World Scenarios

### Scenario 1: E-Commerce Checkout Flow

**Frontend:**
```javascript
const checkout = {
  async processPayment() {
    Zamu.recordEvent('checkout', 'started');
    
    // Get trace ID for backend correlation
    const traceId = Zamu.getTraceId();
    
    const response = await fetch('/api/checkout', {
      method: 'POST',
      headers: { 'X-Trace-ID': traceId },
      body: JSON.stringify({ items: this.items })
    });
    
    // Zamu automatically tracks the fetch request
  }
};
```

**Backend:**

```php
<?php
use backend\Tracer;$tracer->setComponent('CheckoutController');
$tracer->setTraceId($_SERVER['HTTP_X_TRACE_ID'] ?? Tracer::generateTraceId());

// Validate items
$tracer->traceQuery("SELECT * FROM products WHERE id IN (...)", function() { /* ... */ });

// Calculate totals
$total = $tracer->trace('calculate_total', function() {
    return calculateOrderTotal($_POST['items']);
});

// Process payment
$tracer->recordApiCall(
    'https://payment-provider.com/charge',
    'POST',
    $paymentResponse->status_code,
    $paymentTime
);

// Update database
$tracer->traceQuery("INSERT INTO orders ...", function() { /* ... */ });
?>
```

**Analysis:**
- Full trace from frontend click → backend processing → external API → database
- Performance bottleneck: payment API takes 2.5 seconds
- Error tracking: Payment failures captured automatically

### Scenario 2: Multi-User Real-Time Application

**Frontend:**
```javascript
Zamu.init({
  collectUrl: '/backend/trace-collector',
  sampleRate: 0.1  // Sample 10% to avoid overwhelming server
});

// Track user actions
socket.on('message', (msg) => {
  Zamu.recordEvent('realtime', 'message_received', {
    sender: msg.from,
    type: msg.type
  });
});
```

**Backend:**
```php
<?php
$tracer->setComponent('WebSocketHandler');

foreach ($clients as $client) {
    $tracer->recordEvent('ws', 'send_message', [
        'client_id' => $client->id,
        'message_size' => strlen($message)
    ]);
}
?>
```

---

For more examples and troubleshooting, see the main README.md file.
