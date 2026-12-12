<?php

/**
 * Records the demo traces shown on the documentation site: a few minutes of
 * a small shop ("duka") and a blog, as the browser SDK and the PHP SDK would
 * record them. Written with Zamu's own classes, into the database given by
 * ZAMU_DATABASE.
 *
 *   ZAMU_DATABASE=/tmp/demo.sqlite php docs/demo/seed.php
 *
 * Prints the trace IDs, one per line, the checkout failure first.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Wepesi\Zamu\Config;
use Wepesi\Zamu\Database;

if (!getenv('ZAMU_DATABASE')) {
    fwrite(STDERR, "Set ZAMU_DATABASE to the database file to create.\n");
    exit(1);
}

$path = Config::databasePath([]);
if (is_file($path)) {
    unlink($path);
}
$db = new Database($path);

const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

/** A trace being written: browser and PHP events at times relative to its start. */
final class DemoTrace
{
    public string $id;
    private float $start;

    public function __construct(private Database $db, private string $app, private string $page, float $start)
    {
        $this->start = $start;
        $this->id = bin2hex(random_bytes(8)) . '-' . (int)round($start * 1000);
        $db->createTraceIfNotExists($this->id, 'frontend', null, $app);
        $db->getConnection()
            ->prepare('UPDATE traces SET timestamp = ?, created_at = ? WHERE trace_id = ?')
            ->execute([gmdate('Y-m-d H:i:s', (int)$start), gmdate('Y-m-d H:i:s', (int)$start), $this->id]);
    }

    private function at(float $ms): string
    {
        $time = $this->start + $ms / 1000;
        return gmdate('Y-m-d\TH:i:s', (int)$time) . sprintf('.%03dZ', (int)(($time - floor($time)) * 1000));
    }

    /** A browser event. */
    public function browser(float $ms, string $type, string $name, array $extra = []): self
    {
        $this->db->recordEvent(
            $this->id,
            $type,
            $name,
            $extra['duration'] ?? null,
            $extra['metadata'] ?? [],
            USER_AGENT,
            $extra['url'] ?? $this->page,
            isset($extra['status']) ? (string)$extra['status'] : null,
            $extra['error'] ?? null,
            $extra['stack'] ?? null,
            $this->at($ms),
            $this->app,
            'frontend'
        );
        return $this;
    }

    /** A PHP event, as Zamu::recordAction(), recordEvent() or recordException() store it. */
    public function php(float $ms, string $component, string $type, string $name, array $extra = []): self
    {
        $duration = $extra['duration'] ?? null;
        $this->db->ensureTrace($this->id, 'backend', $component, $type === 'action' ? $name : null, $type === 'action' ? $duration : null, $this->app);
        $this->db->recordEvent(
            $this->id,
            $type,
            $name,
            $duration,
            $extra['metadata'] ?? [],
            null,
            null,
            null,
            $extra['error'] ?? null,
            $extra['stack'] ?? null,
            $this->at($ms),
            $this->app,
            'backend',
            $component
        );
        if ($type === 'error') {
            $this->db->markTraceError($this->id, $extra['error'] ?? $name, $extra['stack'] ?? null);
        }
        return $this;
    }

    public function query(string $sql, float $ms, ?int $rows, ?string $error = null): self
    {
        $this->db->recordQuery($this->id, $sql, $ms, $rows, $error);
        return $this;
    }

    public function apiCall(string $url, string $method, int $status, float $ms, ?int $size, ?string $error = null): self
    {
        $this->db->recordApiCall($this->id, $url, $method, $status, $ms, $size, $error);
        return $this;
    }

    public function pageLoad(float $fcp, float $lcp, float $cls, float $ttfb): self
    {
        $rate = static fn (float $value, float $good, float $poor): string
            => $value <= $good ? 'good' : ($value <= $poor ? 'needs-improvement' : 'poor');

        return $this
            ->browser(0, 'session_context', 'session_start', ['duration' => 0, 'metadata' => [
                'screenWidth' => 1920, 'screenHeight' => 1080, 'viewportWidth' => 1440, 'viewportHeight' => 860,
                'language' => 'en-US', 'platform' => 'Win32', 'connectionType' => '4g',
            ]])
            ->browser($ttfb, 'web_vital', 'TTFB', ['duration' => $ttfb, 'metadata' => ['metric' => 'ttfb', 'value' => $ttfb, 'rating' => $rate($ttfb, 800, 1800)]])
            ->browser($fcp, 'web_vital', 'FCP', ['duration' => $fcp, 'metadata' => ['metric' => 'fcp', 'value' => $fcp, 'rating' => $rate($fcp, 1800, 3000)]])
            ->browser($fcp + 40, 'resource', 'app.css', ['duration' => 38, 'metadata' => ['type' => 'link', 'duration' => 38, 'size' => 18420]])
            ->browser($fcp + 90, 'resource', 'trace.js', ['duration' => 21, 'metadata' => ['type' => 'script', 'duration' => 21, 'size' => 9811]])
            ->browser($lcp, 'web_vital', 'LCP', ['duration' => $lcp, 'metadata' => ['metric' => 'lcp', 'value' => $lcp, 'rating' => $rate($lcp, 2500, 4000)]])
            ->browser($lcp + 60, 'lifecycle', 'page_load', ['duration' => $lcp + 60, 'metadata' => ['navigationType' => 'navigate', 'domContentLoaded' => $fcp + 20, 'domComplete' => $lcp + 50, 'loadEvent' => $lcp + 60, 'redirectCount' => 0]])
            ->browser($lcp + 400, 'web_vital', 'CLS', ['metadata' => ['metric' => 'cls', 'value' => $cls, 'rating' => $rate($cls, 0.1, 0.25)]]);
    }
}

$now = time();
$traces = [];

// 1. Checkout: the payment gateway times out, PHP throws, the page shows an error.
$checkout = (new DemoTrace($db, 'duka', 'http://duka.test/checkout', $now - 95))
    ->pageLoad(620, 1180, 0.02, 210)
    ->browser(6400, 'click', 'Place order', ['metadata' => ['element' => 'BUTTON', 'id' => 'place-order', 'text' => 'Place order']])
    ->php(6460, 'CheckoutController', 'action', 'place_order', ['duration' => 3120.4, 'metadata' => ['order' => 'A-1042', 'items' => 3, 'total' => 149.99]])
    ->query('SELECT id, sku, quantity, price FROM cart_items WHERE cart_id = ?', 1.8, 3)
    ->query('UPDATE stock SET reserved = reserved + ? WHERE sku = ?', 2.6, 3)
    ->apiCall('https://pay.example.test/v1/charges', 'POST', 504, 3004.1, 0, 'Gateway Timeout')
    ->php(9530, 'CheckoutController', 'error', 'Payment gateway timeout', [
        'error' => 'Payment gateway timeout',
        'stack' => "RuntimeException: Payment gateway timeout in /var/www/duka/src/Payment/Gateway.php:88\n"
            . "#0 /var/www/duka/src/Checkout/CheckoutController.php(57): Duka\\Payment\\Gateway->charge(Object(Duka\\Order))\n"
            . "#1 /var/www/duka/public/index.php(24): Duka\\Checkout\\CheckoutController->placeOrder()\n#2 {main}",
        'metadata' => ['exception' => 'RuntimeException', 'file' => '/var/www/duka/src/Payment/Gateway.php', 'line' => 88, 'code' => 504, 'order' => 'A-1042'],
    ])
    ->query('UPDATE stock SET reserved = reserved - ? WHERE sku = ?', 1.9, 3)
    ->browser(9560, 'fetch_error', 'POST http://duka.test/api/checkout', ['duration' => 3158.7, 'url' => 'http://duka.test/api/checkout', 'status' => 500, 'error' => 'HTTP 500', 'metadata' => ['method' => 'POST', 'url' => 'http://duka.test/api/checkout', 'status' => 500]])
    ->browser(9575, 'console_error', 'console.error', ['metadata' => ['message' => 'Checkout failed: 500 Payment gateway timeout']]);
$traces[] = $checkout->id;

// 2. Product list: fast page, slow search query.
$products = (new DemoTrace($db, 'duka', 'http://duka.test/products?category=shoes', $now - 260))
    ->pageLoad(540, 980, 0.01, 180)
    ->browser(1100, 'fetch', 'GET http://duka.test/api/products?category=shoes', ['duration' => 1712.3, 'url' => 'http://duka.test/api/products?category=shoes', 'status' => 200, 'metadata' => ['method' => 'GET', 'status' => 200]])
    ->php(1150, 'ProductController', 'action', 'list_products', ['duration' => 1664.0, 'metadata' => ['category' => 'shoes', 'results' => 48]])
    ->query('SELECT p.*, AVG(r.rating) AS rating FROM products p LEFT JOIN reviews r ON r.product_id = p.id WHERE p.category = ? GROUP BY p.id ORDER BY rating DESC', 1621.7, 48)
    ->browser(4300, 'click', 'Running shoe', ['metadata' => ['element' => 'A', 'href' => '/products/rs-200']]);
$traces[] = $products->id;

// 3. Coupon: a JavaScript error in the page, no request reaches PHP.
$coupon = (new DemoTrace($db, 'duka', 'http://duka.test/cart', $now - 420))
    ->pageLoad(710, 1420, 0.08, 260)
    ->browser(5200, 'click', 'Apply coupon', ['metadata' => ['element' => 'BUTTON', 'id' => 'apply-coupon']])
    ->browser(5204, 'error', 'JavaScript Error', [
        'error' => "Uncaught TypeError: Cannot read properties of undefined (reading 'code')",
        'stack' => "TypeError: Cannot read properties of undefined (reading 'code')\n    at applyCoupon (http://duka.test/js/cart.js:42:31)\n    at HTMLButtonElement.onclick (http://duka.test/cart:1:1)",
        'metadata' => ['filename' => 'http://duka.test/js/cart.js', 'lineno' => 42, 'colno' => 31],
    ]);
$traces[] = $coupon->id;

// 4. Search with XHR: one request not found.
$search = (new DemoTrace($db, 'duka', 'http://duka.test/search', $now - 610))
    ->pageLoad(580, 1050, 0.0, 190)
    ->browser(3100, 'xhr', 'GET /api/search?q=sandals', ['duration' => 84.2, 'url' => '/api/search?q=sandals', 'status' => 200, 'metadata' => ['method' => 'GET', 'url' => '/api/search?q=sandals', 'status' => 200]])
    ->php(3120, 'SearchController', 'action', 'search', ['duration' => 61.5, 'metadata' => ['q' => 'sandals', 'results' => 12]])
    ->query('SELECT id, name, price FROM products WHERE name LIKE ? LIMIT 20', 12.4, 12)
    ->browser(5400, 'xhr_error', 'GET /api/products/sd-404', ['duration' => 23.9, 'url' => '/api/products/sd-404', 'status' => 404, 'error' => 'HTTP 404', 'metadata' => ['method' => 'GET', 'url' => '/api/products/sd-404', 'status' => 404]])
    ->php(5410, 'ProductController', 'action', 'show_product', ['duration' => 9.1, 'metadata' => ['sku' => 'sd-404', 'found' => false]])
    ->query('SELECT * FROM products WHERE sku = ?', 0.9, 0);
$traces[] = $search->id;

// 5. A second app: the blog, quick and healthy.
$blog = (new DemoTrace($db, 'blog', 'http://blog.test/posts/tracing-php', $now - 800))
    ->pageLoad(410, 760, 0.0, 120)
    ->browser(900, 'fetch', 'GET http://blog.test/api/comments?post=12', ['duration' => 45.6, 'url' => 'http://blog.test/api/comments?post=12', 'status' => 200, 'metadata' => ['method' => 'GET', 'status' => 200]])
    ->php(910, 'CommentController', 'action', 'list_comments', ['duration' => 31.2, 'metadata' => ['post' => 12]])
    ->query('SELECT * FROM comments WHERE post_id = ? ORDER BY created_at', 3.1, 7);
$traces[] = $blog->id;

echo implode("\n", $traces), "\n";
