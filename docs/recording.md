# Recording

What to record beyond what Zamu sees by itself. Set Zamu up first: see [Set up](setup.md).

- [In the browser](#in-the-browser)
- [In PHP](#in-php)

## In the browser

The browser records clicks, requests, errors and Web Vitals by itself ([the list](setup.md#what-it-records-by-itself)). Record what it cannot see, into the page's trace:

```js
// something that happened
Zamu.recordEvent('cart', 'item_added', { sku: 'SKU-789', quantity: 2 });

// how long something took
const start = performance.now();
renderProducts(products);
Zamu.recordTiming('render_products', performance.now() - start, { count: products.length });

// an error you caught and handled
try {
    settings = JSON.parse(localStorage.getItem('settings'));
} catch (e) {
    Zamu.recordError(e.message, e.stack, { key: 'settings' });
}
```

All methods are in the [Browser SDK reference](reference.md#methods).

## In PHP

PHP records nothing by itself. Everything PHP adds to a trace comes from these calls, made after `Zamu::init()`. Each one is stored in the current trace, marked "PHP" with the component.

### Actions and the request

Name the steps you want to see. `trace()` runs a callback and records it as an action with its duration; if the callback throws, it records the exception and throws it again, so your error handling is unchanged:

```php
Zamu::recordAction('place_order', ['order_id' => $orderId]);

// the whole request, in a front controller
$route = $router->match($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
Zamu::setComponent($route->controller);
$response = Zamu::trace($route->name, fn () => $route->dispatch());
```

Without a duration, an action's duration is the time since `init()`. The first action also names the trace in the dashboard.

### Exceptions you catch

```php
try {
    $gateway->charge($order);
} catch (\Throwable $e) {
    Zamu::recordException($e); // message, class, file, line, previous exceptions, stack traces
    throw $e;
}
```

The first error recorded marks the trace as failed. For the ones nobody catches, see [Record uncaught errors](setup.md#record-uncaught-errors).

### Queries

Wrap the queries you want to see with `traceQuery()`. It records the SQL, the duration, the row count when the callback returns a `PDOStatement`, and the error if it fails:

```php
$orders = Zamu::traceQuery('SELECT * FROM orders WHERE customer_id = ?', function () use ($pdo, $customerId) {
    $statement = $pdo->prepare('SELECT * FROM orders WHERE customer_id = ?');
    $statement->execute([$customerId]);
    return $statement;
})->fetchAll();
```

To record every query without wrapping each one, hook into your database layer where all queries pass, and call `Zamu::recordQuery($sql, $durationMs, $rows)` there. The [Laravel example](guides.md#laravel) does this.

### Calls to other APIs

```php
$start = microtime(true);
$response = $http->post('https://pay.example.com/v1/charges', $payload);

Zamu::recordApiCall(
    'https://pay.example.com/v1/charges',
    'POST',
    $response->getStatusCode(),
    (microtime(true) - $start) * 1000,
    strlen((string) $response->getBody())
);
```

Recording never throws: if the database cannot be written, the failure goes to PHP's error log and your code carries on. All methods are in the [PHP SDK reference](reference.md#php-sdk).
