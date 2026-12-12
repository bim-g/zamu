# Set up Zamu

Set Zamu up in four steps: start it, add one script tag to your pages, start it in PHP, and check that it works. Then decide what else PHP should record: see [Recording](recording.md).

- [Local development only](#local-development-only)
- [Requirements](#requirements)
- [How it works](#how-it-works)
- [1. Install and start](#1-install-and-start)
- [2. Set up the browser](#2-set-up-the-browser)
- [3. Set up PHP](#3-set-up-php)
- [4. Check that it works](#4-check-that-it-works)

## Local development only

> [!CAUTION]
> **Zamu has no authentication.** Anyone who can reach its server can read every trace and delete traces. Traces contain URLs, request details, error messages, stack traces and SQL queries.

- `vendor/bin/zamu` listens on `localhost` only. Keep it that way.
- Install Zamu as a development dependency (`--dev`), and never deploy its `public/` folder to a server others can reach.
- Make sure your app does not call Zamu in production: see [Keeping it out of production](guides.md#keeping-it-out-of-production).

## Requirements

- PHP 8.0 or newer, with the `pdo_sqlite` extension (bundled with PHP on most systems; check with `php -m`)
- Composer
- Any recent browser

## How it works

Zamu has three parts. Each setup step below deals with one of them.

| Part | What it does | What it records by itself |
|---|---|---|
| `vendor/bin/zamu` | A small server on your machine: the dashboard, the browser script, and the collector the script sends its events to. | Nothing: it stores what the browser sends. |
| `trace.js` in your pages | Gives each page view a trace ID, records what happens in the page, and adds the trace ID to the page's requests. | **Most things**: clicks, forms, requests, JavaScript errors, Web Vitals. |
| `Zamu::init()` in PHP | Joins the request to the trace of the page that sent it, and opens the trace database. | **Nothing**: PHP records only what you ask it to. |

A trace is built like this:

1. `trace.js` creates a trace ID when the page loads, for example `3f9a1c0b7e2d4a56-1765497600000`. Every event of that page view belongs to it.
2. Every `fetch()` and `XMLHttpRequest` the page makes carries the ID in an `X-Trace-ID` header.
3. `Zamu::init()` reads that header, so what PHP records lands in the same trace.
4. The browser sends its events to Zamu's collector; PHP writes straight to the same SQLite file. The dashboard reads that file.

> [!NOTE]
> Only `fetch()` and `XMLHttpRequest` carry the trace ID. A link or a classic form submission loads a new page: PHP then records into a new trace, and the new page starts another one. To follow a form from the click to PHP, submit it with `fetch()`.

The trace itself (its source, component, first action and app) is created by whichever side records first and never replaced: the other side only fills what is still empty.

## 1. Install and start

```bash
composer require --dev wepesi/zamu
vendor/bin/zamu
```

```
Zamu is running on http://localhost:8765
  Project:     your-app
  Dashboard:   http://localhost:8765/dashboard.html
  Database:    /path/to/your-app/vendor/wepesi/zamu/data/traces.sqlite
  Browser SDK: <script src="http://localhost:8765/trace.js" data-auto-init></script>
```

Leave it running while you work. It prints the dashboard address, the database file, and the script tag for the next step.

Port 8765 taken? Zamu stops and names a free port. Use `vendor/bin/zamu --port=8766`, say, and the same port in the script address. Each project that runs Zamu at the same time needs its own port. The [command line reference](reference.md#command-line) has the details.

## 2. Set up the browser

Add the script to every page you want to follow, in the `<head>`, before your own scripts:

```html
<script src="http://localhost:8765/trace.js" data-auto-init></script>
```

That is the whole setup. `data-auto-init` starts Zamu as soon as the script runs, which is why it goes before your scripts: their requests and errors are then seen from the start.

### What it records by itself

- clicks on buttons and links, and form submissions
- every `fetch()` and `XMLHttpRequest`, with its status and duration; status 400 or higher, network errors and timeouts as errors
- uncaught JavaScript errors and unhandled promise rejections, and `console.error()` / `console.warn()`
- Web Vitals (FCP, LCP, CLS, INP, TTFB), long tasks and loaded resources
- the page load, the page being hidden or shown, and the browser context (screen, language, connection)

Each event is stored with its app and the page address. Events are sent in batches (up to five seconds); errors are sent at once, and what is waiting is sent when the page is hidden or left. The full list is in [What is captured](reference.md#what-is-captured).

### Options

Set options as `data-` attributes on the script tag. The one you will most often want is the app's name, when several apps send to one Zamu:

```html
<script src="http://localhost:8765/trace.js" data-auto-init data-app-id="shop"></script>
```

| Option | `data-` attribute | Default | Meaning |
|---|---|---|---|
| `appId` | `data-app-id` | the page's host and port | App name stored with each event and sent to PHP in the `X-App-ID` header. See [Several apps](guides.md#several-apps). |
| `collectUrl` | `data-collect-url` | the collector of the server that served `trace.js` | Where events are sent. |
| `environment` | `data-environment` | `'development'` | Label printed in the console at start. Not stored. |
| `enableAutoCapture` | `data-enable-auto-capture` | `true` | Clicks and form submissions. |
| `enableErrors` | `data-enable-errors` | `true` | JavaScript errors and unhandled promise rejections. |
| `enableConsoleCapture` | `data-enable-console-capture` | `true` | `console.error` and `console.warn` (with `enableErrors`). |
| `enablePerformance` | `data-enable-performance` | `true` | Long tasks and loaded resources. |
| `enableWebVitals` | `data-enable-web-vitals` | `true` | FCP, LCP, CLS, INP and TTFB (with `enablePerformance`). |
| `enableLifecycleTracking` | `data-enable-lifecycle-tracking` | `true` | Page load and visibility changes. |
| `enableSourceCapture` | `data-enable-source-capture` | `true` | File and line of the caller, for events recorded by hand and console messages. |
| `batchSize` | `data-batch-size` | `10` | Send when this many events are waiting. |
| `batchTimeout` | `data-batch-timeout` | `5000` | Send at the latest this many milliseconds after the first waiting event. Errors do not wait, and what is waiting is sent (with `navigator.sendBeacon()`) when the page is hidden or left. |
| `sampleRate` | `data-sample-rate` | `1.0` | Share of batches sent, from 0 to 1. |

A boolean attribute is off when set to `false` or `0`. Requests and the browser context are always recorded.

### Starting it yourself

Without `data-auto-init`, nothing happens until you call `Zamu.init()` with the same options, written in JavaScript. Do this to choose options in code, or to record only some pages:

```html
<script src="http://localhost:8765/trace.js"></script>
<script>
    Zamu.init({ appId: 'shop', enablePerformance: false });
</script>
```

Call it once per page, before your own scripts run.

## 3. Set up PHP

Call `Zamu::init()` once per request, before anything you want to record. The best place is where every request starts: your front controller (`public/index.php`), or a middleware in a framework (see [Frameworks](guides.md#frameworks)).

```php
// public/index.php
require __DIR__ . '/../vendor/autoload.php';

use Wepesi\Zamu\Zamu;

Zamu::init();

// ... your app handles the request
```

Without a front controller, call it at the top of each script, or in a file every script already includes.

### What Zamu::init() does

1. Opens the trace database, the same file `vendor/bin/zamu` reads (see [Where traces are stored](guides.md#where-traces-are-stored)).
2. Picks the trace to record into: the `traceId` option, else the `X-Trace-ID` header the page sent, else a new trace. This is what joins PHP to the click that sent the request.
3. Picks the app: the `appId` option, else the `X-App-ID` header the page sent, else the request's host and port, which is also the browser's default.
4. Sets the component, the part of your app shown next to each PHP event, if you give one.

Every other `Zamu::` method needs it first, and throws "Zamu SDK not initialized" otherwise. Only the first call in a PHP process counts; later calls are ignored.

### Options

```php
Zamu::init([
    'appId'     => 'shop',
    'component' => 'OrderController',
]);
```

| Option | Default | Meaning |
|---|---|---|
| `appId` | the `X-App-ID` header, else the request's host (none on the command line) | App name, as in the browser. Set it to the same name as `data-app-id`. |
| `component` | none | Part of the app, shown with each PHP event, for example `OrderController`. Change it later with `Zamu::setComponent()`. |
| `traceId` | the `X-Trace-ID` header, or a new ID | Trace to record into. Use lowercase hexadecimal characters and dashes: the dashboard only opens those. |
| `dataPath` | see [Database file](reference.md#database-file) | Database file. |
| `configPath` | Zamu's `config/config.json` | Configuration file. |

### What PHP records by itself: nothing

> [!IMPORTANT]
> `Zamu::init()` does not record anything, and it does not install any handler. Until you call a `Zamu::record...()` method, PHP adds nothing to the trace: not the request, not a query, not even an uncaught exception.

| In PHP | Recorded? | How to record it |
|---|---|---|
| An uncaught exception or a fatal error | No | The handlers below, or your framework's error reporter ([Frameworks](guides.md#frameworks)), or [Hitilafu](guides.md#with-hitilafu) |
| An exception you catch | No | `Zamu::recordException($e)` in the `catch` |
| The request (route, status, duration) | No | `Zamu::trace()` around your dispatcher, or `recordAction()` in a middleware |
| A database query | No | `Zamu::traceQuery()`, or `recordQuery()` where all queries pass |
| A call to another API | No | `Zamu::recordApiCall()` or `traceHttpRequest()` |
| A step of your own | No | `Zamu::recordAction()`, `recordEvent()`, `trace()` |

How to record each of them: [Recording in PHP](recording.md#in-php).

### Record uncaught errors

In a plain PHP app, add these two handlers right after `Zamu::init()`. Errors then reach the trace even where you did not catch them:

```php
Zamu::init();

// Uncaught exceptions: record them, then let the previous handler (or PHP) deal with them.
$previous = set_exception_handler(function (\Throwable $e) use (&$previous) {
    Zamu::recordException($e);
    if ($previous) {
        $previous($e);
        return;
    }
    http_response_code(500);
    error_log((string) $e);
    echo 'Server error';
});

// Fatal errors (out of memory, time limit...), which no handler can catch.
register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        Zamu::recordError($error['message'], $error['file'] . ':' . $error['line']);
    }
});
```

A framework catches exceptions itself, so `set_exception_handler()` never sees them: report them from the framework instead, as in [Frameworks](guides.md#frameworks).

## 4. Check that it works

1. **The browser.** Reload a page and open the browser console. It says `Zamu monitoring initialized: recording this page as app "localhost:8000"`, with the trace ID, where events go and the dashboard address. No message means the script did not load: check its address in the Network tab.
2. **The dashboard.** Open `http://localhost:8765/dashboard.html`. The page view is in Recent Traces within a few seconds, with its app.
3. **A JavaScript error.** Make the page throw, for example with `<button onclick="notAFunction()">Break</button>`. It shows in the Errors tab. An error typed in the DevTools console does not: browsers do not report those to the page.
4. **PHP.** Record one action where your app handles a request, and trigger that request from the page with `fetch()`:

   ```php
   Zamu::recordAction('checkout');
   ```

   Open the trace: the action is on the timeline, marked "PHP", after the click and the request. If it is in a trace of its own, see [Troubleshooting](troubleshooting.md#phps-events-are-in-a-separate-trace).

Next: [record more](recording.md), or set Zamu up for [a real app](guides.md).
