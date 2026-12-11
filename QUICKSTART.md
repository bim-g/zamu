# Quick Start Guide - Zamu Monitoring Solution

## 🚀 Installation (5 Minutes)

### Step 1: Verify Requirements
```bash
# Check PHP version (7.4+)
php --version

# Check SQLite support
php -m | grep sqlite
```

### Step 2: Navigate to Project
```bash
cd /path/to/zamu
```

### Step 3: Run Tests
```bash
# Windows
php test.php

# Linux/macOS
php test.php
```

Expected output: `✓ All tests passed! System is ready to use.`

### Step 4: Start Server
```bash
# Windows
start.bat

# Linux/macOS
chmod +x start.sh
./start.sh
```

### Step 5: Access Dashboard
Open browser to: `http://localhost:8000/public/dashboard.html`

---

## 📁 Project Structure

```
zamu/
├── backend/
│   └── index.php              ← Main API endpoint
├── frontend/
│   └── trace.js               ← Include in your HTML
├── public/
│   ├── dashboard.html         ← View traces here
│   └── demo.html              ← Try demo app
├── config/
│   └── config.json            ← Configuration
├── data/
│   └── traces.sqlite          ← Auto-created database
└── docs/
    ├── README.md              ← Full documentation
    └── EXAMPLES.md            ← Code examples
```

---

## 🔧 Configuration

Edit `config/config.json` to customize:

```json
{
  "database": {
    "path": "./data/traces.sqlite",    // Database location
    "retention_days": 30                // Auto-delete old traces
  },
  "alerts": {
    "slow_request_threshold_ms": 500   // Alert if slower
  }
}
```

---

## 💻 Basic Integration

### In Your HTML
```html
<!DOCTYPE html>
<html>
<head>
<script src="https://your-zamu-server.com/frontend/trace.js"></script>
<script>
Zamu.init({
    collectUrl: 'https://your-zamu-server.com/backend/index.php/trace-collector',
    appId: 'my-ecommerce-app',
    environment: 'production'
});
</script>
</head>
<body>
  <!-- Your content -->
  <!-- Automatic tracking starts here -->
</body>
</html>
```

### In Your PHP Backend

```php
<?php
use backend\Database;
use backend\Tracer;
require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);

// Get trace ID from frontend
$traceId = $_SERVER['HTTP_X_TRACE_ID'] ?? Tracer::generateTraceId();
$tracer->setTraceId($traceId);
$tracer->setComponent('MyController');

// Record an action
$tracer->recordAction('user_login', ['user_id' => 123]);
?>
```

---

## 📊 Viewing Traces

1. **Dashboard**: `http://localhost:8000/public/dashboard.html`
   - Search by trace ID
   - View errors
   - Find slow requests
   - Export data

2. **API Endpoints**:
   - GET `/backend/index.php/traces` - List traces
   - GET `/backend/index.php/traces/errors` - Error list
   - GET `/backend/index.php/metrics` - Statistics

---

## 🎯 Common Use Cases

### Track User Interactions
```javascript
// Auto-captured: clicks, form submissions, requests
// Manual tracking:
Zamu.recordEvent('user_action', 'video_played', {
  videoId: 123,
  duration: 456
});
```

### Track Performance
```javascript
const start = performance.now();
// ... do something ...
const duration = performance.now() - start;
Zamu.recordTiming('operation_name', duration);
```

### Track Errors
```javascript
try {
  riskyOperation();
} catch (error) {
  Zamu.recordError(error.message, error.stack);
}
```

### Backend Database Tracking
```php
$tracer->recordQuery('SELECT * FROM users', 15.2, 1);
```

### Backend API Call Tracking
```php
$tracer->recordApiCall('https://api.example.com/endpoint', 'GET', 200, 45.5);
```

---

## 🔍 Troubleshooting

### "Cannot connect to backend"
- Check PHP server is running: `http://localhost:8000/backend/index.php/health`
- Check CORS headers in `backend/index.php`
- Verify correct URL in `Zamu.init()`

### "Database permission denied"
- Check `data/` directory permissions: `chmod 755 data`
- On Windows: Right-click folder → Properties → Security → Full Control

### "Traces not showing"
- Check browser console for errors
- Click "Flush All Traces" in demo app
- Verify API responses in Network tab

### "No metrics showing"
- Ensure at least one trace has been recorded
- Refresh dashboard
- Try demo app to generate test data

---

## 📈 Next Steps

1. **Read Full Documentation**
   ```
   docs/README.md
   ```

2. **Review Code Examples**
   ```
   docs/EXAMPLES.md
   ```

3. **Try Demo Application**
   ```
   http://localhost:8000/public/demo.html
   ```

4. **Integrate into Your Application**
   - Add trace.js to your frontend
   - Instrument your backend
   - Configure retention policy

---

## 🆘 Need Help?

### Check These Files First
1. `docs/README.md` - Complete API reference
2. `docs/EXAMPLES.md` - Real-world code examples
3. `public/demo.html` - Live demo app
4. `backend/index.php` - Source code with comments

### Common Questions

**Q: Can I run this in production?**
A: Yes! It's designed for production. Just secure the dashboard with authentication.

**Q: How much storage do I need?**
A: 1GB can store ~2-3 million traces. Adjust retention policy as needed.

**Q: Can I use this with multiple servers?**
A: Yes! Use a shared SQLite database or NFS mount.

**Q: How do I filter sensitive data?**
A: Don't log it. Use metadata selectively.

**Q: Can I export to Datadog/ELK?**
A: Data structure is compatible. Use the export API.

---

## 📚 Resources

- **GitHub**: https://github.com/zamu-monitoring/zamu
- **Documentation**: `./docs/README.md`
- **Examples**: `./docs/EXAMPLES.md`
- **Demo App**: http://localhost:8000/public/demo.html

---

## 🎓 Learning Path

1. **Beginner** (15 min)
   - Setup and run server
   - View demo app
   - Check dashboard

2. **Intermediate** (30 min)
   - Integrate trace.js in HTML
   - Instrument PHP backend
   - Record custom events

3. **Advanced** (1 hour)
   - Build custom middleware
   - Create export workflows
   - Integrate with external services

---

Happy monitoring! 🚀
