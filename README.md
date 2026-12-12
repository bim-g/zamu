# Zamu

Zamu shows you what happened when someone used your PHP app: the click in the browser, the request it sent, what PHP did with it, and what went wrong, on one timeline, on your machine.

**[Live demo](https://bim-g.github.io/zamu/demo/dashboard.html)** | **[Documentation](https://bim-g.github.io/zamu/documentation.html)**

![The timeline of a failed checkout: the click, the PHP action, the payment exception and the failed request, in order](docs/images/trace.png)

*A shopper clicks "Place order"; PHP runs `place_order`, the payment gateway times out, PHP records the exception, and the page gets an HTTP 500. Browser events and PHP events (marked "PHP") share one trace.*

## How it works

1. A small script, `trace.js`, gives each page view a trace ID and records what happens in the browser.
2. Every `fetch()` and `XMLHttpRequest` the page makes carries that ID in an `X-Trace-ID` header.
3. In PHP, `Zamu::init()` reads the header, so what you record in PHP joins the same trace.
4. Both sides write to one SQLite file, and Zamu's dashboard shows it.

There is no service to sign up for, and nothing leaves your machine.

## For local development only

**Zamu has no authentication.** Anyone who can reach its server can read every trace and delete traces, and traces contain URLs, request details, error messages, stack traces and SQL queries. So:

- Install it as a development dependency (`--dev`). It is not there in production.
- Keep `vendor/bin/zamu` on `localhost`, as it is by default, and never deploy Zamu's `public/` folder.
- Do not call Zamu from production code: see [Before you use it in a real app](#before-you-use-it-in-a-real-app).

## Requirements

- PHP 8.0 or newer, with the `pdo_sqlite` extension (check with `php -m`)
- Composer

## Quick start

**1. Install Zamu and start it.** Leave the command running: it serves the dashboard, the browser script, and the collector the script sends its events to.

```bash
composer require --dev wepesi/zamu
vendor/bin/zamu
```

```
Zamu is running on http://localhost:8765
  Dashboard:   http://localhost:8765/dashboard.html
  Database:    /path/to/your-app/vendor/wepesi/zamu/data/traces.sqlite
  Browser SDK: <script src="http://localhost:8765/trace.js" data-auto-init></script>
```

Port 8765 taken? Zamu stops and names a free port. Run `vendor/bin/zamu --port=8766`, say, and use that port in the script address below. Each project that runs Zamu at the same time needs its own port.

**2. Add the script to your pages**, in the `<head>`, before your own scripts:

```html
<script src="http://localhost:8765/trace.js" data-auto-init></script>
```

Reload a page: the browser console says `Zamu monitoring initialized: recording this page as app "localhost:8000"`, with the address of the dashboard. Clicks, form submissions, JavaScript errors, requests and Web Vitals are now recorded, each with the page's address.

The app is named after the page's host and port unless you name it. With several apps, name each one, and pick it in the dashboard's "App" filter:

```html
<script src="http://localhost:8765/trace.js" data-auto-init data-app-id="shop"></script>
```

**3. Record what PHP does.** Start Zamu once per request, where every request begins (your `public/index.php`, for example), then record what you want to see:

```php
require __DIR__ . '/../vendor/autoload.php';

use Wepesi\Zamu\Zamu;

Zamu::init(['component' => 'CheckoutController']); // joins the trace and the app of the page that sent the request

Zamu::recordAction('place_order', ['order_id' => $orderId]);

try {
    $gateway->charge($order);
} catch (\Throwable $e) {
    Zamu::recordException($e); // the message, class, file, line and stack trace
    throw $e;
}
```

**4. Open the dashboard** at <http://localhost:8765/dashboard.html>, use your app, and pick a trace. The browser sends its events in batches, so they can take up to five seconds to appear; errors are sent at once. An error you type in the browser's DevTools console is not recorded: browsers do not report it to the page. Make the page itself throw to test (see [troubleshooting](https://bim-g.github.io/zamu/documentation.html#troubleshooting)).

That is all you need to start. The PHP SDK can also record queries (`Zamu::traceQuery()`), calls to other APIs (`Zamu::recordApiCall()`) and timed blocks of code (`Zamu::trace()`): see the [PHP SDK reference](https://bim-g.github.io/zamu/documentation.html#php-sdk).

## Before you use it in a real app

- **Production.** Zamu is a development dependency, so the `Zamu` class does not exist in production, and an unguarded `Zamu::init()` would stop your app there. Call Zamu only from code that runs in development (a middleware or listener registered locally), or check `class_exists(\Wepesi\Zamu\Zamu::class)` first. Print the script tag in development only. [Examples](https://bim-g.github.io/zamu/documentation.html#production).
- **Links and classic forms start a new trace.** Only `fetch()` and `XMLHttpRequest` carry the trace ID. A link or a form submitted without JavaScript loads a new page: PHP then records into a new trace.
- **An API on another port must allow the header.** If your pages and your PHP API are on different origins (a Vite server on `localhost:5173` and PHP on `localhost:8080`, say), the API must allow the header with `Access-Control-Allow-Headers: Content-Type, X-Trace-ID, X-App-ID`. [Example](https://bim-g.github.io/zamu/documentation.html#other-origin).
- **One database for both sides.** Your app and `vendor/bin/zamu` must use the same SQLite file: see [Where traces are stored](#where-traces-are-stored).

The documentation has setups for [frameworks](https://bim-g.github.io/zamu/documentation.html#frameworks) (PSR-15 and Laravel middleware), [background jobs](https://bim-g.github.io/zamu/documentation.html#jobs) and [several apps](https://bim-g.github.io/zamu/documentation.html#apps), and a [troubleshooting](https://bim-g.github.io/zamu/documentation.html#troubleshooting) guide.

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

Old traces are deleted by the cleanup button in the dashboard's Export tab, after 30 days by default ([configuration](https://bim-g.github.io/zamu/documentation.html#configuration)).

## Try it without an app

With `vendor/bin/zamu` running:

- <http://localhost:8765/demo.html>: a page to click around in, with a button that makes PHP record into the same trace
- <http://localhost:8765/example-js.html>: the browser SDK, call by call
- <http://localhost:8765/example-php.php>: the PHP SDK, call by call

## Documentation

The [documentation site](https://bim-g.github.io/zamu/) has the live demo, setups for real apps, troubleshooting, and the full reference: the command, the configuration, the browser SDK, the PHP SDK, the HTTP API and the stored data.

## Development

```bash
git clone https://github.com/bim-g/zamu.git
cd zamu
composer install
composer test        # PHPUnit, PHP 8.1 or newer
composer test-js     # the browser SDK, Node.js 22 or newer
bash docs/build.sh   # the documentation site, into _site/
```

The site's source is in [docs/](docs/). Report problems and ideas in the [issue tracker](https://github.com/bim-g/zamu/issues).

## License

Apache License 2.0, see [LICENSE](LICENSE).
