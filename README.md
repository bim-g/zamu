# Zamu

Zamu follows what happens when someone uses your PHP app, from the browser to the server, and shows it in a dashboard on your machine.

A page that loads Zamu's script gets a trace ID. Every `fetch()` and `XMLHttpRequest` the page makes carries it in an `X-Trace-ID` header, and the PHP side records its actions, errors, database queries and API calls under the same ID. One trace then shows the click, the request, what PHP did and what went wrong, in order.

Everything is stored in a SQLite file. There is no service to sign up for and nothing leaves your machine.

## Local development only

Zamu is a debugging tool for your own machine. **It has no authentication**: anyone who can reach its server can read every trace, and delete traces with `POST /api/cleanup`. The traces contain URLs, request details, error messages, stack traces and SQL queries.

- `vendor/bin/zamu` listens on `localhost` only. Keep it that way.
- Install Zamu as a development dependency (`--dev`) and never deploy its `public/` folder to a server others can reach.

## Requirements

- PHP 8.0 or newer, with the `pdo_sqlite` extension
- Composer

## Install

```bash
composer require --dev wepesi/zamu
```

## Use it in two minutes

**1. Start Zamu** (dashboard and collector) in a terminal and leave it running:

```bash
vendor/bin/zamu
```

```
Zamu is running on http://localhost:8000
  Dashboard:   http://localhost:8000/dashboard.html
  Database:    /path/to/your-app/vendor/wepesi/zamu/data/traces.sqlite
  Browser SDK: <script src="http://localhost:8000/trace.js" data-auto-init></script>
```

Use `--port=9000` if port 8000 is taken.

**2. Add the script to your pages**, in the `<head>`, before your own scripts:

```html
<script src="http://localhost:8000/trace.js" data-auto-init></script>
```

From now on clicks, form submissions, JavaScript errors, `fetch()` and XHR requests and Web Vitals are recorded, and each request carries the page's trace ID.

**3. Record what PHP does**, at the start of each request:

```php
use Wepesi\Zamu\Zamu;

require 'vendor/autoload.php';

Zamu::init(['component' => 'OrderController']); // picks up the browser's X-Trace-ID

Zamu::recordAction('place_order', ['order_id' => $orderId]);

$rows = Zamu::traceQuery('SELECT * FROM stock WHERE sku = ?', function () use ($pdo, $sku) {
    $statement = $pdo->prepare('SELECT * FROM stock WHERE sku = ?');
    $statement->execute([$sku]);
    return $statement;
});

try {
    $gateway->charge($amount);
} catch (\Throwable $e) {
    Zamu::recordException($e);
    throw $e;
}
```

**4. Open the dashboard** at <http://localhost:8000/dashboard.html>, pick a trace, and read the browser's and PHP's events on one timeline.

## With Hitilafu

[Hitilafu](https://github.com/bim-g/hitilafu) shows PHP errors as a detailed page. Report each error it handles to Zamu with one line, after `Zamu::init()`:

```php
use Wepesi\Hitilafu\Hitilafu;
use Wepesi\Zamu\Zamu;

Zamu::init();

Hitilafu::register()
    ->onError(fn (\Throwable $e) => Zamu::recordException($e))
    ->setTraceUrl('http://localhost:8000/trace-detail.html?id=%id');
```

The exception then appears in the trace with the click and the request that caused it. With `setTraceUrl()` (Hitilafu 0.3 or newer), the error page shows the request's trace ID as a link to that trace in Zamu.

## Where traces are stored

By default in `data/traces.sqlite` inside the Zamu package, both for `vendor/bin/zamu` and for `Zamu::init()`, so the two always use the same file. To keep traces somewhere else, for example outside `vendor/`, set the `ZAMU_DATABASE` environment variable to a file path. Your app and `vendor/bin/zamu` must both see the same value.

Old traces are deleted with the dashboard's cleanup button, after `database.retention_days` (30 by default, in `config/config.json`).

## Examples

With `vendor/bin/zamu` running:

- <http://localhost:8000/demo.html>: a page to click around in, with a button that makes PHP record into the same trace
- <http://localhost:8000/example-js.html>: the browser SDK, call by call
- <http://localhost:8000/example-php.php>: the PHP SDK, call by call

## Documentation

The [documentation site](https://bim-g.github.io/zamu/) has a live demo, setups for real apps (frameworks, a frontend on another port, background jobs), troubleshooting, and the full reference: the command, the configuration, the browser SDK, the PHP SDK, the HTTP API and the stored data. Its source is in [docs/](docs/); `bash docs/build.sh` builds it into `_site/`.

## Development

```bash
composer install
composer test      # PHPUnit, PHP 8.1+
composer test-js   # trace.js, Node.js 22+
```

## License

Apache License 2.0, see [LICENSE](LICENSE).
