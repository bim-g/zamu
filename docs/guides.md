# Zamu in a real app

Setups for real apps. Set Zamu up first: see [Set up](setup.md).

- [Keeping it out of production](#keeping-it-out-of-production)
- [Frameworks](#frameworks)
- [A frontend on another port](#a-frontend-on-another-port)
- [Background jobs and scripts](#background-jobs-and-scripts)
- [Several apps](#several-apps)
- [With Hitilafu](#with-hitilafu)
- [Where traces are stored](#where-traces-are-stored)
  - [Cleaning up old traces](#cleaning-up-old-traces)
  - [Deleting everything](#deleting-everything)

## Keeping it out of production

Zamu is a development dependency, so in production the `Wepesi\Zamu\Zamu` class does not exist, and calling it would stop your app. Two ways to keep your code working in both places:

**Call Zamu only from code that runs locally**: a middleware, a database listener or an error reporter that you register when the app runs in development, as in the [framework examples](#frameworks).

**Or go through a small class of your own**, which does nothing when Zamu is missing or not started:

```php
namespace App\Support;

use Wepesi\Zamu\Zamu;

final class Trace
{
    public static function start(array $options = []): void
    {
        if (class_exists(Zamu::class) && getenv('APP_ENV') === 'local') {
            Zamu::init($options);
        }
    }

    public static function action(string $name, array $metadata = []): void
    {
        if (class_exists(Zamu::class) && Zamu::isInitialized()) {
            Zamu::recordAction($name, $metadata);
        }
    }
}
```

Do the same for the script tag: print it only in development.

```php
<?php if (getenv('APP_ENV') === 'local'): ?>
    <script src="http://localhost:8765/trace.js" data-auto-init data-app-id="shop"></script>
<?php endif; ?>
```

## Frameworks

In a framework, start Zamu in a middleware: it runs for every request, before your controllers, and can be registered in development only. The framework catches exceptions itself, so record them there too: `set_exception_handler()` never sees them.

### Any PSR-15 framework (Slim, Mezzio and others)

```php
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Wepesi\Zamu\Zamu;

final class ZamuMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        Zamu::init([
            'appId' => 'shop',
            'traceId' => $request->getHeaderLine('X-Trace-ID') ?: null,
        ]);

        try {
            $response = $handler->handle($request);
        } catch (\Throwable $e) {
            Zamu::recordException($e); // before the framework's error handler turns it into a response
            throw $e;
        }

        Zamu::recordAction($request->getMethod() . ' ' . $request->getUri()->getPath(), [
            'status' => $response->getStatusCode(),
        ]);

        return $response;
    }
}
```

Add it after your error-handling middleware (so it runs inside it): it then sees the exception before the error handler turns it into a response.

### Laravel

```php
// app/Http/Middleware/TraceWithZamu.php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Wepesi\Zamu\Zamu;

class TraceWithZamu
{
    public function handle(Request $request, Closure $next)
    {
        Zamu::init(['appId' => config('app.name')]);

        $response = $next($request);

        Zamu::recordAction($request->route()?->getName() ?? $request->path(), [
            'status' => $response->getStatusCode(),
        ]);

        return $response;
    }
}
```

Register it, record every exception Laravel reports, and record every query, in development only:

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware) {
    if (env('APP_ENV') === 'local' && class_exists(\Wepesi\Zamu\Zamu::class)) {
        $middleware->append(\App\Http\Middleware\TraceWithZamu::class);
    }
})
->withExceptions(function (Exceptions $exceptions) {
    $exceptions->report(function (\Throwable $e) {
        if (class_exists(\Wepesi\Zamu\Zamu::class) && \Wepesi\Zamu\Zamu::isInitialized()) {
            \Wepesi\Zamu\Zamu::recordException($e);
        }
    });
})

// app/Providers/AppServiceProvider.php, in boot()
if ($this->app->isLocal() && class_exists(\Wepesi\Zamu\Zamu::class)) {
    DB::listen(function ($query) {
        if (\Wepesi\Zamu\Zamu::isInitialized()) {
            \Wepesi\Zamu\Zamu::recordQuery($query->sql, $query->time);
        }
    });
}
```

`$query->time` is already in milliseconds.

## A frontend on another port

When the pages come from one server (a Vite dev server on `localhost:5173`, say) and the PHP API from another (`localhost:8080`), the requests to the API are cross-origin. Adding `X-Trace-ID` to them makes the browser ask the API first, with an `OPTIONS` request, whether that header is allowed. Allow it, in development:

```php
// at the top of the API's front controller
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Headers: Content-Type, X-Trace-ID, X-App-ID');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
```

If your framework has a CORS setting, add `X-Trace-ID` and `X-App-ID` to its allowed headers instead. Zamu's own server already accepts events from any local page.

> [!NOTE]
> The header is added to every request the page makes, including requests to other services. A service that does not allow it rejects the request in the browser, with a CORS error in the console. See [Troubleshooting](troubleshooting.md#requests-fail-with-a-cors-error).

## Background jobs and scripts

A command-line script or a cron job has no browser and no `X-Trace-ID` header: `Zamu::init()` starts a new trace, which shows in the dashboard like any other.

```php
// bin/send-reminders.php
Zamu::init(['appId' => 'shop', 'component' => 'send-reminders']);

foreach ($customers as $customer) {
    Zamu::trace('send_reminder', fn () => $mailer->send($customer), ['customer' => $customer->id]);
}
```

To follow a click into a queued job, pass the trace ID along with the job, and record into it when the job runs:

```php
// when the request queues the job
$queue->push('send_invoice', ['order' => $order->id, 'trace_id' => Zamu::getTraceId()]);

// in the worker, for each job
Zamu::init(['component' => 'InvoiceWorker']); // once, when the worker starts

Zamu::setTraceId($job['trace_id']);
Zamu::trace('send_invoice', fn () => $invoices->send($job['order']));
```

`Zamu::init()` only takes effect once per PHP process, so a long-running worker calls it once and switches traces with `setTraceId()`. Use `trace()`, or give `recordAction()` a duration: without one, an action's duration is the time since `init()`.

## Several apps

One Zamu can record several apps. Each event is stored with its app and the address of the page it happened on, and the dashboard shows both: an "App" column in the trace and error lists, and an "App" filter.

Without a name, an app is its page's host and port, such as `localhost:8000`. In PHP, `Zamu::init()` takes the app the browser sent (the `X-App-ID` header on `fetch()` and `XMLHttpRequest`), else the request's host, so both sides agree. To give an app a name of your own, set it in the browser and in PHP:

```html
<script src="http://localhost:8765/trace.js" data-auto-init data-app-id="shop"></script>
```

```php
Zamu::init(['appId' => 'shop']);
```

The browser console tells you the app a page records as: `Zamu monitoring initialized: recording this page as app "shop"`, with the trace ID, the collector address and the dashboard address.

The apps must use the same database file as `vendor/bin/zamu`: see [Where traces are stored](#where-traces-are-stored).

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

The exception then appears in the trace with the click and the request that caused it, and the error page shows the request's trace ID as a link to it. `setTraceUrl()` needs Hitilafu 0.3 or newer.

## Where traces are stored

In one SQLite file, by default `data/traces.sqlite` inside the Zamu package, both for `vendor/bin/zamu` and for `Zamu::init()`. `vendor/bin/zamu` prints the file it uses.

That file is inside `vendor/`, where a reinstall can remove it. To keep traces elsewhere, set the `ZAMU_DATABASE` environment variable. Your app and `vendor/bin/zamu` must both see the same value:

```bash
export ZAMU_DATABASE="$PWD/var/zamu/traces.sqlite"
vendor/bin/zamu
```

With the PHP built-in server or PHP-FPM, set it where your app's environment is set (a `.env` loader, the FPM pool, or `putenv()` before `Zamu::init()`), or pass the file to `init()`:

```php
Zamu::init(['dataPath' => __DIR__ . '/../var/zamu/traces.sqlite']);
```

### Cleaning up old traces

Zamu never deletes traces by itself. The cleanup button, in the dashboard's Export tab under **Database Maintenance**, deletes the traces older than a number of days, with their events, database queries and API calls. Newer traces stay. The card shows the number of days and the files involved.

The number of days is `database.retention_days` in `config/config.json` inside the Zamu package, 30 when it is not set (or not a positive number):

```json
{
    "database": {
        "retention_days": 7
    }
}
```

The same cleanup is `POST /api/cleanup`.

### Deleting everything

To start from an empty database, delete the database file:

1. Stop `vendor/bin/zamu` (Ctrl+C).
2. Delete the file. `vendor/bin/zamu` prints it when it starts, and the dashboard shows it under **Database Maintenance**. By default it is `vendor/wepesi/zamu/data/traces.sqlite`.
3. Start `vendor/bin/zamu` again. It creates a new, empty database.

```bash
rm vendor/wepesi/zamu/data/traces.sqlite
```

Because the default file is inside `vendor/`, reinstalling the package also deletes it.
