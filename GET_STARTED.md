# Getting Started with Zamu - Your First 10 Minutes

Welcome to Zamu! This guide will get you from zero to monitoring in under 10 minutes.

## ⏱️ Timeline

- **Minutes 0-2**: Start the server
- **Minutes 2-4**: Verify installation
- **Minutes 4-7**: Try the demo
- **Minutes 7-10**: View your first traces

---

## 🚀 Step 1: Start the Server (2 minutes)

### On Windows:
Double-click `start.bat`

You should see:
```
  ╔═══════════════════════════════════════════════════════════╗
  ║  Zamu - Lightweight Monitoring & Tracing Solution         ║
  ║  Starting PHP Development Server...                       ║
  ╚═══════════════════════════════════════════════════════════╝

Starting PHP server on http://localhost:8000
```

### On Linux/macOS:
```bash
chmod +x start.sh
./start.sh
```

You should see similar output.

### ✅ Server is running when you see:
```
Press Ctrl+C to stop the server.
```

---

## ✓ Step 2: Verify Installation (2 minutes)

### Open a new terminal/command prompt and run:
```bash
php test.php
```

### You should see:
```
═══════════════════════════════════════════════════════
Zamu Monitoring & Tracing Solution - Test Script
═══════════════════════════════════════════════════════

[1/7] Checking PHP version...
✓ PHP 8.x.x (OK)

[2/7] Checking SQLite extension...
✓ SQLite PDO extension loaded

[3/7] Checking file permissions...
✓ Data directory created
✓ Data directory is writable

[4/7] Loading backend classes...
✓ All classes loaded successfully

[5/7] Initializing database...
✓ Database initialized

[6/7] Testing basic operations...
✓ Trace recording and retrieval working

[7/7] Testing metrics...
✓ Metrics retrieved:
  - Total traces: 1
  - Total events: 1
  - Total queries: 1
  - Total API calls: 1

═══════════════════════════════════════════════════════
✓ All tests passed! System is ready to use.
═══════════════════════════════════════════════════════
```

---

## 🎮 Step 3: Try the Demo App (3 minutes)

### Open your browser to:
```
http://localhost:8000/public/demo.html
```

### You'll see the demo app with several sections:

#### 👆 User Interactions
- Click the colored buttons to test interaction tracking
- Fill out the form and submit it

**What's happening**: The `trace.js` library is automatically recording these interactions and sending them to the backend.

#### 🌐 API Requests
- Click "Check API Health" - Tests the backend
- Click "Get System Metrics" - Fetches statistics
- Click "Get Recent Traces" - Shows recorded data

**What's happening**: The library is intercepting these requests and recording them with timing information.

#### ⚠️ Error Handling
- Click "JavaScript Error" - Records a handled error
- Click "Network Error" - Tests error handling
- Click "Custom Error" - Manual error recording

**What's happening**: Errors are being captured automatically (and manually) with stack traces.

#### ⏱️ Custom Events
- Enter an event name (e.g., "video_played")
- Click "Record Event" to test custom event logging

#### 📡 Trace Management
- Click "Flush All Traces" to immediately send pending data
- Click "Open Dashboard" to view all traces

---

## 📊 Step 4: View Your Traces (1 minute)

### From the demo app, click "Open Dashboard" or open:
```
http://localhost:8000/public/dashboard.html
```

### You should see:

**📈 Overview Tab (Default)**
- Total Traces: Shows the number of traces recorded
- Average Duration: How long operations take
- Errors: Count of errors
- Performance metrics

**Recent Traces Table**
- Trace ID
- Source (frontend/backend)
- Component
- Action
- Duration in milliseconds
- Timestamp

### 🔍 Try These Features:

**1. Search Traces**
- Go to "Search Traces" tab
- Click "Search" to see all recent traces
- Filter by Source (frontend/backend)
- Click "View" to see detailed trace information

**2. Find Errors**
- Go to "Errors" tab
- See all recorded errors
- Click "Details" to view stack trace

**3. Find Slow Requests**
- Go to "Slow Requests" tab
- Set threshold (default 500ms)
- Click "Find Slow Requests"
- See which operations took longest

**4. Export Data**
- Go to "Export" tab
- Choose format (JSON or CSV)
- Choose source filter
- Click "Download Export"

---

## 🎓 What You've Learned

✅ **Frontend Instrumentation** - JavaScript auto-captures interactions  
✅ **Backend Collection** - PHP receives and stores data  
✅ **Distributed Tracing** - Frontend and backend events are linked  
✅ **Dashboard Viewing** - Search and analyze traces  

---

## 🔧 Next Steps (Beyond 10 Minutes)

### Want to instrument your own app?

**1. Add to your HTML:**
```html
<script src="http://localhost:8000/frontend/trace.js"></script>
<script>
  Zamu.init({
    collectUrl: 'http://localhost:8000/backend/index.php/trace-collector'
  });
</script>
```

**2. Add to your PHP:**

```php
<?php
use backend\Database;use backend\Tracer;require_once 'backend/Database.php';
require_once 'backend/Tracer.php';

$database = new Database('./data/traces.sqlite');
$tracer = new Tracer($database);
$tracer->setTraceId($_SERVER['HTTP_X_TRACE_ID'] ?? Tracer::generateTraceId());
$tracer->setComponent('MyController');

$tracer->recordAction('some_action', ['data' => 'value']);
?>
```

---

## 📚 Documentation

- **Complete API**: Read `docs/README.md`
- **Code Examples**: See `docs/EXAMPLES.md`
- **Quick Reference**: Check `PROJECT_REFERENCE.md`
- **Full Setup Guide**: Review `QUICKSTART.md`

---

## ❓ Troubleshooting

### Server won't start
```
✗ Error: PHP is not installed
```
- Install PHP from https://www.php.net/downloads
- Make sure it's in your system PATH

### Test script fails
```
✗ Database connection failed
```
- Check `data/` directory exists
- Ensure `data/` is writable
- Try deleting `data/traces.sqlite` and run again

### No traces showing in dashboard
1. Make sure the server is running
2. Click "Flush All Traces" in the demo
3. Refresh the dashboard
4. Check browser console for errors (F12)

### Can't access http://localhost:8000
- Verify server is running (should show "Press Ctrl+C to stop")
- Try opening http://127.0.0.1:8000 instead
- Check if port 8000 is available

---

## 🎯 You're Done!

You now have a fully functional monitoring and tracing system running locally.

### What You Have:

✅ **Working Backend** - Collecting and storing traces  
✅ **Working Frontend** - Recording user interactions  
✅ **Working Database** - SQLite with proper schema  
✅ **Working Dashboard** - Visualizing all data  
✅ **Demo App** - Testing all features  

### What's Next:

1. **Explore** - Try all the demo features
2. **Learn** - Read the documentation
3. **Integrate** - Add to your own application
4. **Customize** - Edit `config/config.json`
5. **Monitor** - Keep the dashboard open while developing

---

## 💡 Pro Tips

### Trace IDs
Every interaction gets a unique trace ID that links frontend and backend:
- Frontend: `abc123def456-1234567890`
- Backend receives same ID via `X-Trace-ID` header
- Look for the same ID in the dashboard to see full timeline

### Batch Processing
Events are batched to reduce requests:
- Up to 10 events or 5 seconds (configurable)
- Click "Flush All Traces" to send immediately

### Sampling
For high-traffic apps, use sampling:
```javascript
Zamu.init({
  sampleRate: 0.1  // Record 10% of traces
});
```

### Custom Events
Track specific business logic:
```javascript
Zamu.recordEvent('purchase', 'completed', {
  orderId: 123,
  amount: 99.99
});
```

### Backend Tracing
Wrap expensive operations:
```php
$tracer->trace('expensive_operation', function() {
  // Your code here
  return result;
});
```

---

## 📞 Need Help?

### Quick Reference
- **API Endpoints**: `/backend/index.php/health` (or see docs/README.md)
- **Database**: SQLite file at `data/traces.sqlite`
- **Configuration**: `config/config.json`
- **Source Code**: Comments in every file

### Getting More Help
1. Check `docs/README.md` for API reference
2. Review `docs/EXAMPLES.md` for code patterns
3. Read `PROJECT_REFERENCE.md` for architecture
4. Check browser console (F12) for errors
5. Run `php test.php` to verify setup

---

**🎉 You're all set! Happy monitoring!**

---

## Quick Command Reference

```bash
# Start server
start.bat            # Windows
./start.sh           # Linux/macOS

# Run tests
php test.php

# Open in browser
http://localhost:8000              # Welcome page
http://localhost:8000/public/demo.html       # Demo app
http://localhost:8000/public/dashboard.html  # Dashboard

# Check API
http://localhost:8000/backend/index.php/health  # API status
http://localhost:8000/backend/index.php/metrics # Statistics
```

---

**Time elapsed**: ~10 minutes  
**Status**: ✅ Fully operational  
**Next**: Customize for your needs!
