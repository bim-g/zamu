# Zamu reference

Zamu is a local development tool with no authentication: see [Local development only](../README.md#local-development-only) before using it.

- [Command line](#command-line)
- [Configuration](#configuration)
- [How a trace is built](#how-a-trace-is-built)
- [Browser SDK (trace.js)](#browser-sdk-tracejs)
- [PHP SDK](#php-sdk)
- [HTTP API](#http-api)
- [Stored data](#stored-data)

## Command line

```bash
vendor/bin/zamu [--port=8000]
```

Starts PHP's built-in web server on `http://localhost:<port>` with the dashboard, the example pages, `trace.js` and the HTTP API under `/api`. It prints the URLs and the database file in use. Stop it with Ctrl+C.

| Option | Meaning |
|---|---|
| `--port=<n>` | Port to listen on. Default `8000`. |
| `--help` | Show the usage. |

## Configuration

### Database location

The API, `vendor/bin/zamu` and `Zamu::init()` resolve the database path the same way. The first one set wins:

1. `dataPath` passed to `Zamu::init()` (PHP SDK only)
2. the `ZAMU_DATABASE` environment variable
3. `database.path` in `config/config.json`
4. `data/traces.sqlite`

A relative path is relative to the Zamu package root (`vendor/wepesi/zamu` once installed), never to the current directory. The directory is created when it does not exist.

When Zamu is installed with Composer, the default file is inside `vendor/`, where a reinstall can remove it. Set `ZAMU_DATABASE` to keep traces elsewhere. Your app and `vendor/bin/zamu` must both see the same value, for example:

```bash
export ZAMU_DATABASE="$PWD/var/zamu/traces.sqlite"
vendor/bin/zamu
```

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
| `database.retention_days` | `30` | `POST /api/cleanup` (the dashboard's cleanup button) deletes traces older than this. |

A missing or invalid file means the defaults are used.

## How a trace is built

1. `trace.js` creates a trace ID when the page loads: 16 hexadecimal characters, a dash and a timestamp, for example `3f9a1c0b7e2d4a56-1765497600000`. Every event of that page view belongs to it.
2. Every `fetch()` and `XMLHttpRequest` from the page sends the ID in an `X-Trace-ID` header, and the app ID, if set, in `X-App-ID`.
3. `Zamu::init()` in PHP reads `X-Trace-ID`, so what PHP records lands in the same trace. A request without the header gets a new trace ID.
4. The browser sends its events to the collector (`POST /api/trace-collector`) in batches. PHP writes directly to the same SQLite file.

The trace record (source, component, first action, app ID) is created by whichever side records first and is never replaced. The other side only fills fields that are still empty. Everything else is stored as events under the trace, plus the PHP side's queries and API calls.

Adding `X-Trace-ID` to a request to another origin makes it a CORS request with a custom header: the browser first sends a preflight `OPTIONS` request, and that server must allow the header (`Access-Control-Allow-Headers: X-Trace-ID, X-App-ID`), or the request fails.

## Browser SDK (trace.js)

### Loading

```html
<script src="http://localhost:8000/trace.js" data-auto-init></script>
```

`data-auto-init` starts Zamu when the page is loaded, with options from `data-*` attributes. Without it, call `Zamu.init()` yourself:

```html
<script src="http://localhost:8000/trace.js"></script>
<script>
  Zamu.init({ appId: 'shop', batchSize: 20 });
</script>
```

Load it before your own scripts, so that their requests and errors are captured.

### Options

| Option | `data-` attribute | Default | Meaning |
|---|---|---|---|
| `collectUrl` | `data-collect-url` | `/api/trace-collector` on the server that served `trace.js` | Where events are sent. |
| `appId` | `data-app-id` | `null` | Application name stored with each event, to tell apps apart in the dashboard. |
| `environment` | `data-environment` | `'development'` | Label printed in the console when Zamu starts. Not stored. |
| `sampleRate` | `data-sample-rate` | `1.0` | Share of batches sent, from 0 to 1. |
| `batchSize` | `data-batch-size` | `10` | Send when this many events are waiting. |
| `batchTimeout` | `data-batch-timeout` | `5000` | Send at the latest this many milliseconds after the first waiting event. |
| `enableAutoCapture` | `data-enable-auto-capture` | `true` | Clicks and form submissions. |
| `enableErrors` | `data-enable-errors` | `true` | JavaScript errors and unhandled promise rejections. |
| `enableConsoleCapture` | `data-enable-console-capture` | `true` | `console.error` and `console.warn` (only with `enableErrors`). |
| `enablePerformance` | `data-enable-performance` | `true` | Long tasks and loaded resources. |
| `enableWebVitals` | `data-enable-web-vitals` | `true` | FCP, LCP, CLS, INP and TTFB (only with `enablePerformance`). |
| `enableLifecycleTracking` | `data-enable-lifecycle-tracking` | `true` | Page load and visibility changes. |
| `enableSourceCapture` | `data-enable-source-capture` | `true` | File and line of the caller, for events recorded by hand and console messages. |

Boolean attributes are off when set to `false` or `0`. Requests to the network (`fetch()` and XHR) and the session context are always captured.

Waiting events are also sent when the page is closed.

### What is captured

| Event type | When |
|---|---|
| `session_context` | Once, at start: screen and viewport size, language, platform, connection. |
| `click` | A click on a button, an element with `role="button"`, or a link. |
| `form_submit` | A form is submitted. |
| `fetch` | A `fetch()` response with status below 400. |
| `fetch_error` | A `fetch()` response with status 400 or higher (`HTTP <status>`), or a network error. |
| `xhr` | An `XMLHttpRequest` that ends with status below 400. |
| `xhr_error` | An `XMLHttpRequest` with status 400 or higher (`HTTP <status>`), a network error, a timeout or an abort. |
| `error` | An uncaught JavaScript error, or `Zamu.recordError()`. |
| `unhandled_rejection` | A promise rejected with no handler. |
| `console_error`, `console_warn` | `console.error()` or `console.warn()` is called. |
| `performance_long_task` | The main thread is blocked for more than 50 ms. |
| `resource` | A script, stylesheet, image or other resource is loaded. |
| `web_vital` | FCP, LCP, CLS, INP or TTFB is measured, with a rating (`good`, `needs-improvement`, `poor`). |
| `lifecycle` | The page finishes loading (`page_load`), or is hidden or shown again. |
| `timing` | `Zamu.recordTiming()`. |

Zamu's own requests to the collector are not recorded.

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

```js
Zamu.recordEvent('cart', 'item_added', { sku: 'SKU-789', quantity: 2 });

const start = performance.now();
renderProducts();
Zamu.recordTiming('render_products', performance.now() - start);

try {
  JSON.parse(text);
} catch (e) {
  Zamu.recordError(e.message, e.stack, { text });
}
```

## PHP SDK

All methods are static on `Wepesi\Zamu\Zamu`.

### Zamu::init(array $options = [])

Call once per request, before any other method. A second call is ignored, and calling another method first throws a `RuntimeException`.

| Option | Default | Meaning |
|---|---|---|
| `component` | none | Name of the part of the app, shown with each PHP event (for example `OrderController`). |
| `appId` | none | Application name, as in the browser SDK. |
| `traceId` | the `X-Trace-ID` header, or a new ID | Trace to record into. Use lowercase hexadecimal characters and dashes, as `GET /api/traces/{id}` only accepts those. |
| `dataPath` | see [Database location](#database-location) | Database file. |
| `configPath` | Zamu's `config/config.json` | Config file to read. |

### Recording

| Method | Stored as |
|---|---|
| `recordAction(string $action, ?array $metadata = null, ?float $durationMs = null)` | An `action` event. Without a duration, the time since `init()`. The first action also names the trace. |
| `recordEvent(string $type, ?string $name = null, ?array $metadata = null)` | An event of your own type. |
| `recordError(string $message, ?string $stack = null, ?array $metadata = null)` | An `error` event. The first error also marks the trace as failed. |
| `recordException(\Throwable $e, ?array $metadata = null)` | An `error` event for the whole exception: its message; in the metadata its class (`exception`), `file`, `line`, `code` and `previous` exceptions; as the stack, the stack traces of the exception and of each previous one. Works as a Hitilafu reporter: `->onError(fn (\Throwable $e) => Zamu::recordException($e))`. |
| `recordQuery(string $query, float $durationMs, ?int $rowsAffected = null, ?string $error = null)` | A database query. |
| `recordApiCall(string $endpoint, string $method, int $statusCode, float $durationMs, ?int $responseSize = null, ?string $error = null)` | A call to an external API. |

PHP events carry `source: backend` and the component, and are shown with a "PHP" label on the trace detail page.

Recording never throws: if the database cannot be written, the failure goes to PHP's `error_log` and your code carries on.

### Wrappers

Each wrapper runs the callback, records it, and returns its result. If the callback throws (any `Throwable`), the failure is recorded and the exception is thrown again.

| Method | Records |
|---|---|
| `trace(string $name, callable $callback, ?array $metadata = null)` | An action with the callback's duration, or the exception, as `recordException()` does. |
| `traceQuery(string $query, callable $callback)` | A query with its duration, the row count when the callback returns a `PDOStatement` (or anything with `rowCount()`), or the error. |
| `traceHttpRequest(string $url, callable $callback)` | An API call with its duration. The callback returns `['http_code' => int, 'content' => string]`; the size is the length of `content`. The method is recorded as `GET`; use `recordApiCall()` for other methods. |

```php
$total = Zamu::trace('compute_total', fn () => $cart->total());

$statement = Zamu::traceQuery('UPDATE orders SET paid = 1 WHERE id = ?', function () use ($pdo, $id) {
    $statement = $pdo->prepare('UPDATE orders SET paid = 1 WHERE id = ?');
    $statement->execute([$id]);
    return $statement;
});
```

### Other methods

| Method | Description |
|---|---|
| `getTraceId()`, `setTraceId(string $id)` | Read or change the current trace ID. |
| `setComponent(string $component)` | Change the component for the next records. |
| `getAppId()`, `setAppId(string $appId)` | Read or change the app ID. |
| `generateTraceId()` | A new trace ID, without using it. |
| `isInitialized()` | Whether `init()` was called. |
| `getConfig()` | The loaded configuration. |

## HTTP API

All routes are under `/api` and answer JSON. There is no authentication, and CORS allows any origin, so that pages on other local ports can send their events.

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

Answer for one event: `{"success": true, "trace_id": "..."}`. For an array: `{"success": true, "results": [...]}` with one `{"success": true, "trace_id": ...}` or `{"success": false, "error": ...}` per item, so one bad item does not reject the others. Invalid JSON, or JSON that is neither an object nor an array, gives 400.

### Reading

| Route | Parameters | Answer |
|---|---|---|
| `GET /api/traces` | `source`, `component`, `app_id`, `start_date`, `end_date`, `limit` (100), `offset` | `{"traces": [...]}`, newest first |
| `GET /api/traces/{id}` | | The trace with its `events`, `queries` and `api_calls`, or 404 |
| `GET /api/traces/errors` | `limit` (50), `offset` | `{"errors": [...]}`: traces marked as failed |
| `GET /api/traces/slow` | `threshold` in ms (500, `500ms` also accepted), `limit` (50), `offset` | `{"slow_traces": [...], "threshold": ...}` |
| `GET /api/queries/slow` | `threshold` (100), `limit` (50) | `{"slow_queries": [...], "threshold": ...}` |
| `GET /api/events` | `trace_id`, `type`, `limit` (100), `offset` | `{"events": [...]}`, newest first |
| `GET /api/events/timeline` | `trace_id` (required), `limit` (1000), `offset` | `{"events": [...], "summary": {...}, "trace_id": ...}`, oldest first |
| `GET /api/events/summary` | `trace_id` | `{"summary": {"<type>": <count>, ...}}` |
| `GET /api/events/errors` | `limit` (50), `offset` | `{"errors": [...]}`: events of type `error`, `fetch_error`, `xhr_error`, `unhandled_rejection`, `console_error`, `console_warn` |
| `GET /api/events/web-vitals` | `trace_id` | `{"vitals": {"lcp": {"value": ..., "rating": ...}, ...}}`, the latest of each (`fcp`, `lcp`, `cls`, `inp`, `ttfb`) |
| `GET /api/metrics` | `app_id` | Trace, error, query and event counts and durations |
| `GET /api/apps` | | `{"apps": [...]}`: the app IDs seen |
| `GET /api/export` | `format` (`json` or `csv`), `source`, `component`, `start_date`, `end_date` | All matching traces as a download |
| `GET /api/health` | | `{"status": "healthy", ...}` |

Numbers are capped at 10000. A parameter given in another form than expected (for example `?source[]=x`) is ignored.

### Changing

| Route | Effect |
|---|---|
| `POST /api/cleanup` | Deletes traces older than `database.retention_days`, with their events, queries and API calls. |
| `POST /api/demo-trace` | Records a sample PHP action, queries, API calls, an event and an error into the trace of the request's `X-Trace-ID`. Used by the demo page. |

### Errors

An unknown route gives 404. A failure inside the API gives 500 with `{"error": "Internal Server Error", "message": "..."}`. PHP warnings are not printed into the answer.

The API can also be mounted in your own router: `Wepesi\Zamu\Server::handle()` answers the current request, and takes an optional `Database` to use instead of the configured one.

## Stored data

SQLite tables, created on first use:

| Table | One row per | Main columns |
|---|---|---|
| `traces` | trace | `trace_id`, `source`, `component`, `action`, `app_id`, `duration_ms`, `error_message`, `error_stack`, `timestamp` |
| `events` | browser or PHP event | `trace_id`, `event_type`, `event_name`, `source`, `component`, `timestamp`, `duration_ms`, `url`, `status`, `error_message`, `error_stack`, `metadata` (JSON), `user_agent`, `app_id` |
| `db_queries` | query recorded by PHP | `trace_id`, `query`, `duration_ms`, `rows_affected`, `error_message`, `timestamp` |
| `api_calls` | API call recorded by PHP | `trace_id`, `endpoint`, `method`, `status_code`, `duration_ms`, `response_size`, `error_message`, `timestamp` |

A trace's `duration_ms` is the longest duration recorded for it by PHP, which is what the slow requests view sorts by.
