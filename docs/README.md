# Zamu - Lightweight Monitoring & Tracing Solution

A self-hosted, lightweight monitoring and tracing system for web applications. Track user interactions, backend operations, database queries, and API calls with correlation across frontend and backend.

## 🚀 Quick Start (10 Steps)

### 1. **System Requirements**
- PHP 7.4 or higher
- SQLite 3 (bundled with most PHP installations)
- Modern web browser (Chrome, Firefox, Safari, Edge)

### 2. **Clone or Download**
```bash
# Navigate to the project directory
cd /path/to/zamu
```

### 3. **Create Data Directory**
```bash
mkdir -p data
chmod 755 data
```

### 4. **Configure the Application**
Edit `config/config.json`:
```json
{
  "database": {
    "path": "./data/traces.sqlite",
    "retention_days": 30
  },
  "alerts": {
    "slow_request_threshold_ms": 500
  }
}
```

### 5. **Start PHP Server**
```bash
# Navigate to project root
cd /path/to/zamu

# Start the built-in PHP server
php -S localhost:8000
```

### 6. **Open Dashboard**
Open your browser and go to:
```
http://localhost:8000/public/dashboard.html
```

### 7. **Instrument Your Frontend**
Add to your HTML `<head>`:
```html
<script src="http://localhost:8000/frontend/trace.js"></script>
<script>
  Zamu.init({
    collectUrl: 'http://localhost:8000/backend/index.php/trace-collector',
    environment: 'development'
  });
</script>
```

### 8. **Instrument Your PHP Backend**

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);

// Get trace ID from request header or generate new one
$traceId = $_SERVER['HTTP_X_TRACE_ID'] ?? Tracer::generateTraceId();
$tracer->setTraceId($traceId);
$tracer->setComponent('UserController');

// Record an action
$tracer->recordAction('user_login', ['user_id' => 123]);

// Or wrap a function
$tracer->trace('fetch_user_data', function() {
    // Your code here
});
?>
```

### 9. **View Traces**
- Go to the dashboard: `http://localhost:8000/public/dashboard.html`
- Search by trace ID, source, or component
- View timeline of events

### 10. **Export & Analyze**
- Export data as JSON or CSV
- Use the cleanup feature to maintain database size

---

## 📋 API Reference

### Endpoints

#### **POST `/backend/index.php/trace-collector`**
Collect trace data from frontend or backend.

**Request:**
```json
{
  "trace_id": "abc123def456-1234567890",
  "source": "frontend",
  "component": "CheckoutForm",
  "action": "form_submit",
  "duration_ms": 245.5,
  "error_message": null,
  "metadata": {
    "formId": "checkout",
    "fieldCount": 5
  }
}
```

**Response:**
```json
{
  "success": true,
  "trace_id": "abc123def456-1234567890"
}
```

#### **GET `/backend/index.php/traces`**
Fetch traces with optional filtering.

**Query Parameters:**
- `trace_id` - Get specific trace
- `limit` - Number of results (default: 100)
- `offset` - Pagination offset
- `source` - Filter by source (frontend/backend)
- `component` - Filter by component
- `start_date` - Filter by date range (ISO format)
- `end_date` - Filter by date range

**Example:**
```
GET /backend/index.php/traces?source=backend&limit=50
```

#### **GET `/backend/index.php/traces/errors`**
Fetch error traces.

**Query Parameters:**
- `limit` - Default: 50
- `offset` - Default: 0

#### **GET `/backend/index.php/traces/slow`**
Fetch slow traces (exceeding threshold).

**Query Parameters:**
- `threshold` - Duration threshold in ms (default: 500)
- `limit` - Default: 50

#### **GET `/backend/index.php/metrics`**
Get performance metrics.

**Response:**
```json
{
  "total_traces": 1523,
  "avg_duration_ms": 234.5,
  "error_count": 12,
  "total_queries": 4532,
  "avg_query_ms": 15.3,
  "max_duration_ms": 2341.5
}
```

#### **GET `/backend/index.php/export`**
Export traces.

**Query Parameters:**
- `format` - `json` or `csv` (default: json)
- `source` - Filter by source
- `component` - Filter by component

**Example:**
```
GET /backend/index.php/export?format=csv&source=backend
```

#### **POST `/backend/index.php/cleanup`**
Remove old traces based on retention policy.

---

## 💻 Frontend JavaScript API

### Initialization

```javascript
Zamu.init({
  collectUrl: '/backend/index.php/trace-collector',
  environment: 'production',
  enableAutoCapture: true,        // Capture clicks, forms, requests
  enableErrors: true,             // Capture JavaScript errors
  enablePerformance: true,        // Capture performance metrics
  batchSize: 10,                  // Number of events before sending
  batchTimeout: 5000,             // Milliseconds before sending batch
  sampleRate: 1.0                 // 0-1, 1 = 100% of traces
});
```

### Methods

#### **Record Custom Event**
```javascript
Zamu.recordEvent('page_loaded', 'home', {
  url: window.location.href,
  loadTime: 1234
});
```

#### **Record Timing**
```javascript
const startTime = performance.now();
// ... do something ...
const duration = performance.now() - startTime;
Zamu.recordTiming('data_processing', duration, {
  itemsProcessed: 100
});
```

#### **Record Error**
```javascript
try {
  // Your code
} catch (error) {
  Zamu.recordError(error.message, error.stack);
}
```

#### **Flush Traces**
```javascript
// Send all pending traces immediately
await Zamu.flush();
```

#### **Get Current Trace ID**
```javascript
const currentTraceId = Zamu.getTraceId();
console.log(currentTraceId); // e.g., abc123def456-1234567890
```

#### **Set Trace ID**
```javascript
// Useful when you want to correlate with backend trace ID
Zamu.setTraceId(backendTraceId);
```

---

## 🖥️ Backend PHP API

### Class: Database

#### **Constructor**

```php
use backend\Database;$database = new Database($dbPath);
```

#### **createTrace()**
```php
$database->createTrace(
  $traceId,
  $source,
  $component,
  $action,
  $durationMs,
  $errorMessage,
  $errorStack,
  $metadata
);
```

#### **recordEvent()**
```php
$database->recordEvent(
  $traceId,
  $eventType,
  $eventName,
  $durationMs,
  $metadata
);
```

#### **recordQuery()**
```php
$database->recordQuery(
  $traceId,
  $query,
  $durationMs,
  $rowsAffected,
  $errorMessage
);
```

#### **recordApiCall()**
```php
$database->recordApiCall(
  $traceId,
  $endpoint,
  $method,
  $statusCode,
  $durationMs,
  $responseSize,
  $errorMessage
);
```

#### **getTrace()**
```php
$trace = $database->getTrace($traceId);
// Returns complete trace with events, queries, and API calls
```

#### **getMetrics()**
```php
$metrics = $database->getMetrics();
```

### Class: Tracer

#### **Constructor**

```php
use backend\Tracer;$tracer = new Tracer($database, $config);
```

#### **setTraceId() / getTraceId()**
```php
$tracer->setTraceId($id);
$id = $tracer->getTraceId();
```

#### **setComponent() / getComponent()**
```php
$tracer->setComponent('UserController');
$component = $tracer->getComponent();
```

#### **recordAction()**
```php
$tracer->recordAction('user_created', ['user_id' => 123], $durationMs);
```

#### **recordError()**
```php
$tracer->recordError('Database connection failed', $exception->getTraceAsString());
```

#### **recordEvent()**
```php
$tracer->recordEvent('cache_hit', 'user_data', ['cache_key' => 'user_123']);
```

#### **recordQuery()**
```php
$tracer->recordQuery('SELECT * FROM users WHERE id=?', 15.5, 1);
```

#### **trace() - Wrapper**
```php
$result = $tracer->trace('complex_operation', function() {
  // Your code here
  return $result;
});
```

#### **traceQuery() - Database Wrapper**
```php
$stmt = $tracer->traceQuery($query, function() use ($pdo) {
  return $pdo->prepare($query)->execute();
});
```

---

## 📊 Database Schema

### Traces Table
```sql
CREATE TABLE traces (
  id INTEGER PRIMARY KEY,
  trace_id TEXT UNIQUE NOT NULL,
  timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
  source TEXT NOT NULL,          -- 'frontend' or 'backend'
  component TEXT,                -- Component/controller name
  action TEXT,                   -- Action or event name
  duration_ms REAL,              -- Total duration
  error_message TEXT,            -- Error if any
  error_stack TEXT,              -- Stack trace
  metadata TEXT                  -- JSON metadata
);
```

### Events Table
```sql
CREATE TABLE events (
  id INTEGER PRIMARY KEY,
  trace_id TEXT NOT NULL,        -- FK to traces
  event_type TEXT NOT NULL,      -- click, fetch, submit, etc.
  event_name TEXT,               -- Specific event name
  timestamp DATETIME,
  duration_ms REAL,
  metadata TEXT                  -- JSON metadata
);
```

### DB Queries Table
```sql
CREATE TABLE db_queries (
  id INTEGER PRIMARY KEY,
  trace_id TEXT NOT NULL,        -- FK to traces
  query TEXT NOT NULL,           -- SQL query
  duration_ms REAL,
  rows_affected INTEGER,
  error_message TEXT,
  timestamp DATETIME
);
```

### API Calls Table
```sql
CREATE TABLE api_calls (
  id INTEGER PRIMARY KEY,
  trace_id TEXT NOT NULL,        -- FK to traces
  endpoint TEXT NOT NULL,        -- URL
  method TEXT,                   -- GET, POST, etc.
  status_code INTEGER,
  duration_ms REAL,
  response_size INTEGER,
  error_message TEXT,
  timestamp DATETIME
);
```

---

## 🔧 Configuration

### config/config.json

```json
{
  "app_name": "Zamu Monitoring & Tracing",
  "environment": "development",
  
  "database": {
    "path": "./data/traces.sqlite",
    "retention_days": 30,
    "auto_cleanup": true
  },
  
  "collector": {
    "batch_size": 10,
    "batch_timeout_ms": 5000,
    "sample_rate": 1.0
  },
  
  "alerts": {
    "slow_request_threshold_ms": 500,
    "error_threshold": 10,
    "enabled": true
  },
  
  "ui": {
    "items_per_page": 50,
    "timezone": "UTC"
  }
}
```

---

## 📝 Example Usage

### Example 1: Frontend Button Click Tracking

```html
<!DOCTYPE html>
<html>
<head>
  <script src="/frontend/trace.js"></script>
  <script>
    Zamu.init({
      collectUrl: 'http://localhost:8000/backend/index.php/trace-collector'
    });
  </script>
</head>
<body>
  <button id="submit-btn">Submit Order</button>
  
  <script>
    document.getElementById('submit-btn').addEventListener('click', function() {
      Zamu.recordEvent('button_click', 'submit_order', {
        button: 'submit-btn',
        timestamp: new Date().toISOString()
      });
    });
  </script>
</body>
</html>
```

### Example 2: Backend Login Trace

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);

// Get trace ID from frontend
$traceId = $_SERVER['HTTP_X_TRACE_ID'] ?? null;
if ($traceId) {
    $tracer->setTraceId($traceId);
}
$tracer->setComponent('AuthController');

try {
    $tracer->trace('user_login', function() {
        global $tracer;
        
        $email = $_POST['email'] ?? '';
        
        // Database query
        $tracer->recordQuery(
            "SELECT * FROM users WHERE email = ?",
            5.2,
            1
        );
        
        // Record successful login
        $tracer->recordAction('login_success', [
            'email' => $email,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
    });
} catch (Exception $e) {
    $tracer->recordError($e->getMessage(), $e->getTraceAsString());
}
?>
```

### Example 3: API Call Instrumentation

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);
$tracer->setComponent('PaymentService');

try {
    $tracer->traceHttpRequest('https://api.payment-provider.com/charge', function() {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.payment-provider.com/charge');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
            'amount' => 9999,
            'currency' => 'USD'
        ]));
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return [
            'http_code' => $httpCode,
            'content' => $response
        ];
    });
} catch (Exception $e) {
    $tracer->recordError('Payment API error: ' . $e->getMessage());
}
?>
```

---

## 🐳 Docker Deployment (Optional)

Create `Dockerfile`:
```dockerfile
FROM php:8.0-apache
COPY . /var/www/html
RUN mkdir -p /var/www/html/data && chmod 755 /var/www/html/data
EXPOSE 80
```

Build and run:
```bash
docker build -t zamu .
docker run -p 80:80 -v zamu-data:/var/www/html/data zamu
```

---

## 📈 Performance Considerations

- **Batch traces**: Frontend batches traces to reduce HTTP requests
- **Sample rate**: Use sample rate < 1.0 for high-traffic sites
- **Retention policy**: Automatically clean up old traces
- **Indexes**: Database is indexed for fast queries
- **Lightweight**: No heavy dependencies, minimal overhead

---

## 🔒 Security Notes

1. **CORS**: Configure CORS headers appropriately for your domain
2. **Authentication**: Consider adding authentication to the dashboard
3. **Data Privacy**: Don't log sensitive data (passwords, tokens, etc.)
4. **Database**: Protect the SQLite file from unauthorized access
5. **Rate Limiting**: Implement rate limiting on the collector endpoint

---

## 📦 File Structure

```
zamu/
├── backend/
│   ├── index.php              # Main API endpoint
│   ├── Database.php           # Database manager
│   ├── Tracer.php             # Tracer class
│   └── TraceCollector.php     # Collector class
├── frontend/
│   └── trace.js               # Frontend instrumentation library
├── public/
│   └── dashboard.html         # Web dashboard
├── config/
│   └── config.json            # Configuration
├── data/                      # SQLite database (auto-created)
├── docs/
│   ├── README.md              # This file
│   ├── API.md                 # Detailed API documentation
│   └── EXAMPLES.md            # Code examples
└── composer.json              # PHP dependencies (optional)
```

---

## 🤝 Contributing

Contributions welcome! Areas for enhancement:
- Support for other languages/frameworks
- OpenTelemetry compatibility
- Advanced analytics
- Real-time alerts
- Integration with external monitoring systems

---

## 📄 License

MIT License - Use freely in your projects

---

## ❓ FAQ

**Q: Can I use this in production?**
A: Yes! It's designed for production use with proper configuration.

**Q: How much data can SQLite handle?**
A: SQLite can handle millions of records. Use retention policies to manage size.

**Q: Can I correlate frontend and backend traces?**
A: Yes! The X-Trace-ID header carries the frontend trace ID to the backend.

**Q: Is there authentication?**
A: Currently no built-in auth. Consider adding reverse proxy authentication.

**Q: Can I export to ELK/Datadog?**
A: The data structure is compatible. You can write exporters.

---

## 📞 Support

For issues or questions, check the examples and API documentation in the docs folder.
