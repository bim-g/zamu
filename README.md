# Zamu

Zamu shows you what happened when someone used your PHP app: the click in the browser, the request it sent, what PHP did with it, and what went wrong, on one timeline, on your machine.

**[Live demo](https://bim-g.github.io/zamu/demo/dashboard.html)** | **[Documentation](https://bim-g.github.io/zamu/setup.html)**

![The timeline of a failed checkout: the click, the PHP action, the payment exception and the failed request, in order](docs/images/trace.png)

*A shopper clicks "Place order"; PHP runs `place_order`, the payment gateway times out, PHP records the exception, and the page gets an HTTP 500. Browser events and PHP events (marked "PHP") share one trace.*

## How it works

Zamu has three parts:

| Part | What it does | Records by itself |
|---|---|---|
| `vendor/bin/zamu` | A small server on your machine: the dashboard, the browser script, and the collector the script sends its events to | Nothing: it stores what the browser sends |
| `trace.js` in your pages | Gives each page view a trace ID, records what happens in the page, and adds the ID to the page's `fetch()` and `XMLHttpRequest` calls (`X-Trace-ID` header) | **Most things**: clicks, forms, requests, JavaScript errors, Web Vitals |
| `Zamu::init()` in PHP | Reads that header, so what PHP records joins the trace of the page that sent the request | **Nothing**: PHP records only what you ask it to |

Both sides write to one SQLite file, and the dashboard shows it. There is no service to sign up for, and nothing leaves your machine.

## For local development only

**Zamu has no authentication.** Anyone who can reach its server can read every trace and delete traces, and traces contain URLs, request details, error messages, stack traces and SQL queries. So:

- Install it as a development dependency (`--dev`). It is not there in production.
- Keep `vendor/bin/zamu` on `localhost`, as it is by default, and never deploy Zamu's `public/` folder.
- Do not call Zamu from production code: see [Before you use it in a real app](#before-you-use-it-in-a-real-app).

## Requirements

- PHP 8.0 or newer, with the `pdo_sqlite` extension (check with `php -m`)
- Composer

## Set up

### 1. Install and start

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

Leave it running while you work. Port 8765 taken? Zamu stops and names a free port: run `vendor/bin/zamu --port=8766`, say, and use that port in the script address below. Each project that runs Zamu at the same time needs its own port.

### 2. Set up the browser

Add the script to your pages, in the `<head>`, before your own scripts:

```html
<script src="http://localhost:8765/trace.js" data-auto-init></script>
```

That is the whole browser setup. `data-auto-init` starts recording as soon as the script runs. From then on, clicks, form submissions, `fetch()` and `XMLHttpRequest` calls, JavaScript errors, console errors and Web Vitals are recorded by themselves, each with the app and the page address.

The app is named after the page's host and port (`localhost:8000`) unless you name it. With several apps, name each one:

```html
<script src="http://localhost:8765/trace.js" data-auto-init data-app-id="shop"></script>
```

Every option (what to capture, batching, sampling) is a `data-` attribute: see [Set up the browser](docs/setup.md#2-set-up-the-browser). Without `data-auto-init`, start it yourself with `Zamu.init({ appId: 'shop' })`.

### 3. Set up PHP

Call `Zamu::init()` once per request, where every request starts (your `public/index.php`, or a middleware in a framework):

```php
require __DIR__ . '/../vendor/autoload.php';

use Wepesi\Zamu\Zamu;

Zamu::init();
```

It opens the trace database, joins the trace of the page that sent the request (its `X-Trace-ID` header), and takes the app the page sent (its `X-App-ID` header, else the request's host). Every other `Zamu::` method needs it first. Its options:

| Option | Default | Meaning |
|---|---|---|
| `appId` | the `X-App-ID` header, else the request's host | App name; use the same as `data-app-id` |
| `component` | none | Part of the app shown with each PHP event, such as `OrderController` |
| `traceId` | the `X-Trace-ID` header, else a new ID | Trace to record into |
| `dataPath` | `data/traces.sqlite` in the Zamu package | Database file (see [Where traces are stored](#where-traces-are-stored)) |
| `configPath` | Zamu's `config/config.json` | Configuration file |

**PHP records nothing by itself.** `Zamu::init()` installs no handler: until you call a `Zamu::record...()` method, PHP adds nothing to the trace, not even an uncaught exception. To record uncaught exceptions and fatal errors in a plain PHP app, add this after `Zamu::init()`:

```php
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

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        Zamu::recordError($error['message'], $error['file'] . ':' . $error['line']);
    }
});
```

A framework catches exceptions itself, so report them from the framework instead: see [Frameworks](docs/guides.md#frameworks), or use [Hitilafu](#with-hitilafu).

### 4. Check that it works

1. Reload a page. The browser console says `Zamu monitoring initialized: recording this page as app "localhost:8000"`, with the dashboard address.
2. Open <http://localhost:8765/dashboard.html>: the page view is in Recent Traces within a few seconds.
3. Make the page throw (a button with `onclick="notAFunction()"`): the error is in the Errors tab. An error typed in the DevTools console is not: browsers do not report those to the page.
4. Add `Zamu::recordAction('checkout');` where PHP handles a request, and call it from the page with `fetch()`: the action is in the same trace, marked "PHP".

Something missing? See [troubleshooting](docs/troubleshooting.md).

## Record more

In the browser, record what Zamu cannot see by itself:

```js
Zamu.recordEvent('cart', 'item_added', { sku: 'SKU-789' });
Zamu.recordTiming('render_products', durationMs);
Zamu.recordError(e.message, e.stack);
```

In PHP, after `Zamu::init()`, each of these adds to the current trace:

```php
Zamu::recordAction('place_order', ['order_id' => $orderId]);     // a step

$response = Zamu::trace('checkout', fn () => $controller->checkout()); // a step with its duration; records and rethrows exceptions

try {
    $gateway->charge($order);
} catch (\Throwable $e) {
    Zamu::recordException($e);   // an exception you caught: message, class, file, line, stack trace
    throw $e;
}

$statement = Zamu::traceQuery($sql, fn () => $pdo->query($sql));     // a query with its duration and row count
Zamu::recordApiCall($url, 'POST', $status, $durationMs);              // a call to another API
```

Recording never throws: if the database cannot be written, the failure goes to PHP's error log and your code carries on. Every method is in the [PHP SDK reference](docs/reference.md#php-sdk).

## Before you use it in a real app

- **Production.** Zamu is a development dependency, so the `Zamu` class does not exist in production, and an unguarded `Zamu::init()` would stop your app there. Call Zamu only from code that runs in development (a middleware or listener registered locally), or check `class_exists(\Wepesi\Zamu\Zamu::class)` first. Print the script tag in development only. [Examples](docs/guides.md#keeping-it-out-of-production).
- **Links and classic forms start a new trace.** Only `fetch()` and `XMLHttpRequest` carry the trace ID. A link or a form submitted without JavaScript loads a new page: PHP then records into a new trace.
- **An API on another port must allow the header.** If your pages and your PHP API are on different origins (a Vite server on `localhost:5173` and PHP on `localhost:8080`, say), the API must allow the header with `Access-Control-Allow-Headers: Content-Type, X-Trace-ID, X-App-ID`. [Example](docs/guides.md#a-frontend-on-another-port).
- **One database for both sides.** Your app and `vendor/bin/zamu` must use the same SQLite file: see [Where traces are stored](#where-traces-are-stored).

The documentation has setups for [frameworks](docs/guides.md#frameworks) (PSR-15 and Laravel middleware), [background jobs](docs/guides.md#background-jobs-and-scripts) and [several apps](docs/guides.md#several-apps), and a [troubleshooting](docs/troubleshooting.md) guide.

## With Hitilafu

[Hitilafu](https://github.com/bim-g/hitilafu) shows PHP errors as a detailed page. Report every error it handles to Zamu, and link its error page to the trace:

```php
use Wepesi\Hitilafu\Hitilafu;
use Wepesi\Zamu\Zamu;

Zamu::init();

Hitilafu::register()
    ->onError(fn (\Throwable $e) => Zamu::recordException($e))
    ->setTraceUrl('http://localhost:8765/trace-detail.html?id=%id');
```

The exception then appears in the trace with the click and the request that caused it, and the error page shows the trace ID as a link to it. `setTraceUrl()` needs Hitilafu 0.3 or newer.

## Where traces are stored

In one SQLite file: by default `data/traces.sqlite` inside the Zamu package, for both `vendor/bin/zamu` and `Zamu::init()`. `vendor/bin/zamu` prints the file it uses.

That file is inside `vendor/`, where a reinstall can remove it. To keep traces elsewhere, set the `ZAMU_DATABASE` environment variable to a file path, in the terminal that runs `vendor/bin/zamu` and in your app's environment:

```bash
export ZAMU_DATABASE="$PWD/var/zamu/traces.sqlite"
vendor/bin/zamu
```

Old traces are deleted by the cleanup button in the dashboard's Export tab, after 30 days by default ([configuration](docs/reference.md#configuration)).

## Try it without an app

With `vendor/bin/zamu` running:

- <http://localhost:8765/demo.html>: a page to click around in, with a button that makes PHP record into the same trace
- <http://localhost:8765/example-js.html>: the browser SDK, call by call
- <http://localhost:8765/example-php.php>: the PHP SDK, call by call

## Documentation

The documentation is on the [website](https://bim-g.github.io/zamu/setup.html), built from the Markdown in [docs/](docs/README.md), which you can read and edit on GitHub:

- [Set up](docs/setup.md): install, the browser script and its options, `Zamu::init()` and its options, what each side records by itself, checking that it works
- [Recording](docs/recording.md): what to record beyond that, in the browser and in PHP
- [In a real app](docs/guides.md): production, frameworks, other ports, jobs, several apps, Hitilafu, storage
- [Troubleshooting](docs/troubleshooting.md)
- [Reference](docs/reference.md): the command, the configuration, the browser SDK, the PHP SDK, the HTTP API and the stored data

The [website](https://bim-g.github.io/zamu/) also has the live demo.

## Development

```bash
git clone https://github.com/bim-g/zamu.git
cd zamu
composer install
composer test        # PHPUnit, PHP 8.1 or newer
composer test-js     # the browser SDK, Node.js 22 or newer
npm install && bash docs/build.sh   # the website (documentation, landing page, live demo), into _site/
```

To fix the documentation, edit the Markdown file in [docs/](docs/) on GitHub (pencil button). Report problems and ideas in the [issue tracker](https://github.com/bim-g/zamu/issues).

## License

Apache License 2.0, see [LICENSE](LICENSE).
