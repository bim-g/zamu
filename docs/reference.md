# Reference

- [Command line](#command-line)
- [Configuration](#configuration)
- [Browser SDK](#browser-sdk)
- [PHP SDK](#php-sdk)
- [HTTP API](#http-api)
- [Stored data](#stored-data)

## Command line

```bash
vendor/bin/zamu [--port=8765]
```

Starts PHP's built-in web server on `http://localhost:<port>` with the dashboard, the example pages, `trace.js` and the HTTP API under `/api`. It prints the project, the addresses and the database file in use. Stop it with Ctrl+C.

If something already answers on the port (your app, or Zamu for another project), it stops with exit code 1 and names a free port. Without this check, PHP's built-in server on Windows would share the port, and another project's events could reach this Zamu.

| Option | Meaning |
|---|---|
| `--port=<n>` | Port to listen on. Default `8765`. |
| `--help` | Show the usage. |

With it running, `/` opens the dashboard, and `/examples.html` links to example pages (`/demo.html`, `/example-js.html`, `/example-php.php`) to try Zamu without an app of your own.

## Configuration

### Database file

The API, `vendor/bin/zamu` and `Zamu::init()` find the database the same way. The first one set wins:

1. `dataPath` given to `Zamu::init()` (PHP only)
2. the `ZAMU_DATABASE` environment variable
3. `database.path` in `config/config.json`
4. `data/traces.sqlite`

A relative path is relative to the Zamu package (`vendor/wepesi/zamu` once installed), never to the current folder. The folder is created when missing.

### Project name

The dashboard, the trace page's tab and the start message show the name of the project this Zamu belongs to, so two projects' Zamu can be told apart. The first one set wins:

1. the `ZAMU_PROJECT` environment variable
2. `project` in `config/config.json`
3. the folder that holds `vendor/`: `shop` for `shop/vendor/wepesi/zamu`

### config/config.json

```json
{
  "database": {
    "path": "data/traces.sqlite",
    "retention_days": 30
  }
}
```

| Key | Default | Meaning |
|---|---|---|
| `database.path` | `data/traces.sqlite` | Database file, see above. |
| `database.retention_days` | `30` | The cleanup (`POST /api/cleanup`, the dashboard's cleanup button) deletes traces older than this many days. 30 when missing or not a positive number. Nothing is deleted without a cleanup: see [Cleaning up old traces](guides.md#cleaning-up-old-traces). |
| `project` | the folder that holds `vendor/` | Project name, see above. |

A missing or invalid file means the defaults are used. To use a file of your own, give its path to `Zamu::init(['configPath' => ...])`.

## Browser SDK

Loading, options and `Zamu.init()`: see [Set up the browser](setup.md#2-set-up-the-browser).

### What is captured

| Event type | When |
|---|---|
| `session_context` | Once, at start: screen and viewport size, language, platform, connection. |
| `click` | A click on a button, an element with `role="button"`, or a link. |
| `form_submit` | A form is submitted. |
| `fetch` | A `fetch()` response with status below 400. |
| `fetch_error` | A `fetch()` response with status 400 or higher (`HTTP <status>`), or a network error. |
| `xhr` | An `XMLHttpRequest` that ends with status below 400. |
| `xhr_error` | An `XMLHttpRequest` with status 400 or higher, a network error, a timeout or an abort. |
| `error` | An uncaught JavaScript error, or `Zamu.recordError()`. It marks the trace as failed. |
| `unhandled_rejection` | A promise rejected with no handler. It marks the trace as failed. |
| `console_error`, `console_warn` | `console.error()` or `console.warn()` is called. |
| `performance_long_task` | The main thread is blocked for more than 50 ms. |
| `resource` | A script, stylesheet, image or other resource is loaded. |
| `web_vital` | FCP, LCP, CLS, INP or TTFB is measured, with a rating (`good`, `needs-improvement`, `poor`). |
| `lifecycle` | The page finishes loading (`page_load`), or is hidden or shown again. |
| `timing` | `Zamu.recordTiming()`. |

Every event carries the app and the page address. Zamu's own requests to the collector are not recorded.

### Methods

| Method | Description |
|---|---|
| `Zamu.init(options)` | Start Zamu. Call it once. |
| `Zamu.recordEvent(type, name, metadata)` | Record an event of your own type. |
| `Zamu.recordTiming(name, durationMs, metadata)` | Record a duration you measured. |
| `Zamu.recordError(message, stack, metadata)` | Record an error you caught. |
| `Zamu.getTraceId()` | The page's trace ID. |
| `Zamu.setTraceId(id)` | Use another trace ID from now on, for example one received from the server. |
| `Zamu.getAppId()`, `Zamu.setAppId(id)` | Read or change the app ID. |
| `Zamu.flush()` | Send the waiting events now. Returns a promise. |
| `Zamu.on(name, callback)`, `Zamu.off(name, callback)` | Listen to `'event'` (each recorded event) or `'flush'` (each batch sent). |
| `Zamu.getEventLog(limit)` | The last recorded events (up to 500 are kept). |
| `Zamu.getBatchContents()`, `Zamu.getBatchSize()` | The events waiting to be sent. |
| `Zamu.getTotalEventsSent()`, `Zamu.getLastFlushTime()` | Sending statistics. |
| `Zamu.getWebVitals()`, `Zamu.getSessionContext()` | The measured Web Vitals and the session context. |

## PHP SDK

All methods are static on `Wepesi\Zamu\Zamu`.

### Zamu::init(array $options = [])

Call it once, before any other method. A second call is ignored, and any other method called first throws a `RuntimeException`. It records nothing by itself. What it does and its options: see [Set up PHP](setup.md#3-set-up-php).

### Recording

| Method | Stored as |
|---|---|
| `recordAction($action, $metadata = null, $durationMs = null)` | An `action` event. Without a duration, the time since `init()`. The first action also names the trace. |
| `recordEvent($type, $name = null, $metadata = null)` | An event of your own type. |
| `recordError($message, $stack = null, $metadata = null)` | An `error` event. The first error also marks the trace as failed. |
| `recordException(\Throwable $e, $metadata = null)` | An `error` event for the whole exception: its message; its class, file, line, code and previous exceptions in the metadata; the stack traces of the exception and of each previous one. |
| `recordQuery($query, $durationMs, $rowsAffected = null, $error = null)` | A database query. |
| `recordApiCall($endpoint, $method, $statusCode, $durationMs, $responseSize = null, $error = null)` | A call to another API. |

PHP events are marked "PHP" with their component on the trace page. Recording never throws: if the database cannot be written, the failure goes to PHP's error log and your code carries on.

### Wrappers

Each wrapper runs the callback, records it, and returns its result. If the callback throws, the failure is recorded and the exception is thrown again.

| Method | Records |
|---|---|
| `trace($name, callable $callback, $metadata = null)` | An action with the callback's duration, or the exception, as `recordException()` does. |
| `traceQuery($query, callable $callback)` | A query with its duration, the row count when the callback returns a `PDOStatement` (or anything with `rowCount()`), or the error. |
| `traceHttpRequest($url, callable $callback)` | An API call with its duration. The callback returns `['http_code' => int, 'content' => string]`. Recorded as `GET`; use `recordApiCall()` for other methods. |

### Other methods

| Method | Description |
|---|---|
| `getTraceId()`, `setTraceId($id)` | Read or change the current trace ID. |
| `setComponent($component)` | Change the component for the next records. |
| `getAppId()`, `setAppId($appId)` | Read or change the app ID. |
| `generateTraceId()` | A new trace ID, without using it. |
| `isInitialized()` | Whether `init()` was called. |
| `getConfig()` | The loaded configuration. |

## HTTP API

All routes are under `/api` and answer JSON. There is no authentication, and any origin is allowed, so that pages on other local ports can send their events.

### Collecting

`POST /api/trace-collector` with one event or an array of events:

```json
{
  "trace_id": "3f9a1c0b7e2d4a56-1765497600000",
  "type": "click",
  "name": "Place order",
  "timestamp": "2026-12-12T10:15:30.123Z",
  "duration_ms": 1520.4,
  "url": "http://localhost:8080/checkout",
  "metadata": { "id": "place-order" }
}
```

| Field | Meaning |
|---|---|
| `trace_id` | Required. |
| `type`, `name` | Event type and name. |
| `source` | `frontend` (default) or `backend`. |
| `app_id` | App ID. Taken from the `X-App-ID` header when missing. |
| `timestamp` | ISO 8601. Default: when it is received. |
| `duration_ms`, `url`, `status`, `user_agent`, `error_message`, `error_stack`, `metadata` | Stored as given. |

The answer for one event is `{"success": true, "trace_id": "..."}`. For an array it is `{"success": true, "results": [...]}`, with a result per item, so one bad item does not reject the others. Invalid JSON, or JSON that is neither an object nor an array, gives 400. The body is read as JSON whatever its `Content-Type`, so `navigator.sendBeacon()` can send it as `text/plain`.

### Reading

| Route | Parameters | Answer |
|---|---|---|
| `GET /api/traces` | `source`, `component`, `app_id`, `start_date`, `end_date`, `limit` (100), `offset` | `{"traces": [...]}`, newest first |
| `GET /api/traces/{id}` | | The trace with its `events`, `queries` and `api_calls`, or 404 |
| `GET /api/traces/errors` | `limit` (50), `offset` | `{"errors": [...]}`: traces marked as failed |
| `GET /api/traces/slow` | `threshold` in ms (500), `limit` (50), `offset` | `{"slow_traces": [...], "threshold": ...}` |
| `GET /api/queries/slow` | `threshold` (100), `limit` (50) | `{"slow_queries": [...], "threshold": ...}` |
| `GET /api/events` | `trace_id`, `type`, `limit` (100), `offset` | `{"events": [...]}`, newest first |
| `GET /api/events/timeline` | `trace_id` (required), `limit` (1000), `offset` | `{"events": [...], "summary": {...}, "trace_id": ...}`, oldest first |
| `GET /api/events/summary` | `trace_id` | `{"summary": {"<type>": <count>, ...}}` |
| `GET /api/events/errors` | `app_id`, `limit` (50), `offset` | `{"errors": [...]}`: error, request error and console events |
| `GET /api/events/web-vitals` | `trace_id` | `{"vitals": {"lcp": {"value": ..., "rating": ...}, ...}}`, the latest of each |
| `GET /api/metrics` | `app_id` | Trace, error, query and event counts and durations |
| `GET /api/apps` | | `{"apps": [...]}`: the app IDs seen |
| `GET /api/export` | `format` (`json` or `csv`), `source`, `component`, `start_date`, `end_date` | All matching traces as a download |
| `GET /api/health` | | `{"status": "healthy", "version": ..., "project": ..., "database": ..., "config": ..., "retention_days": ...}`: `database` is the trace database file and `config` the configuration file, both relative to your project folder (the full path when the file is outside it), and `retention_days` is the days the cleanup keeps. |

Numbers are capped at 10000. A parameter in another form than expected (for example `?source[]=x`) is ignored.

### Changing

| Route | Effect |
|---|---|
| `POST /api/cleanup` | Deletes traces older than `database.retention_days`, with their events, queries and API calls. |
| `POST /api/demo-trace` | Records a sample PHP action, queries, API calls, an event and an error into the trace of the request's `X-Trace-ID`. Used by the demo page. |

### Errors

An unknown route gives 404. A failure inside the API gives 500 with `{"error": "Internal Server Error", "message": "..."}`. PHP warnings are never printed into an answer.

To serve the API from your own router, call `Wepesi\Zamu\Server::handle()`: it answers the current request, and takes an optional `Database` to use instead of the configured one.

## Stored data

SQLite tables, created on first use. Open the file with any SQLite tool to query your traces.

| Table | One row per | Main columns |
|---|---|---|
| `traces` | trace | `trace_id`, `source`, `component`, `action`, `app_id`, `duration_ms`, `error_message`, `error_stack`, `timestamp` |
| `events` | browser or PHP event | `trace_id`, `event_type`, `event_name`, `source`, `component`, `timestamp`, `duration_ms`, `url`, `status`, `error_message`, `error_stack`, `metadata` (JSON), `user_agent`, `app_id` |
| `db_queries` | query recorded by PHP | `trace_id`, `query`, `duration_ms`, `rows_affected`, `error_message`, `timestamp` |
| `api_calls` | API call recorded by PHP | `trace_id`, `endpoint`, `method`, `status_code`, `duration_ms`, `response_size`, `error_message`, `timestamp` |

A trace's `duration_ms` is the longest duration PHP recorded for it, which is what the slow requests view sorts by.
