<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Wepesi\Zamu\Database;
use Wepesi\Zamu\TraceCollector;
use Wepesi\Zamu\Tracer;

final class TracerTest extends TestCase
{
    use TempDatabase;

    private Database $database;
    private Tracer $tracer;

    protected function setUp(): void
    {
        $this->database = $this->createDatabase();
        $this->tracer = (new Tracer($this->database))
            ->setTraceId('trace-1')
            ->setComponent('Checkout')
            ->setAppId('shop');
    }

    protected function tearDown(): void
    {
        unset($this->tracer, $this->database);
        $this->deleteDatabase();
    }

    public function testGeneratedTraceIdsAreUniqueAndMatchTheApiRoute(): void
    {
        $first = Tracer::generateTraceId();

        self::assertNotSame($first, Tracer::generateTraceId());
        // GET /api/traces/{id} only accepts hexadecimal characters and dashes.
        self::assertMatchesRegularExpression('/^[a-f0-9\-]+$/', $first);
    }

    public function testGetTraceIdGeneratesOneWhenNoneIsSet(): void
    {
        $tracer = new Tracer($this->database);

        self::assertNotEmpty($tracer->getTraceId());
        self::assertSame($tracer->getTraceId(), $tracer->getTraceId());
    }

    public function testRecordAction(): void
    {
        $this->tracer->recordAction('pay', ['order' => 7], 42.0);

        $trace = $this->database->getTrace('trace-1');

        self::assertSame('backend', $trace['source']);
        self::assertSame('Checkout', $trace['component']);
        self::assertSame('pay', $trace['action']);
        self::assertSame('shop', $trace['app_id']);
        self::assertEqualsWithDelta(42.0, (float)$trace['duration_ms'], 0.001);

        $event = $trace['events'][0];
        self::assertSame('action', $event['event_type']);
        self::assertSame('pay', $event['event_name']);
        self::assertSame('backend', $event['source']);
        self::assertSame('Checkout', $event['component']);
        self::assertSame(['order' => 7], $event['metadata']);
        self::assertEqualsWithDelta(42.0, (float)$event['duration_ms'], 0.001);
        // Same format as the browser SDK's timestamps, so they sort together.
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/', $event['timestamp']);
    }

    public function testPhpAndBrowserEventsAreOrderedByTime(): void
    {
        $collector = new TraceCollector($this->database);
        $collector->collect(['trace_id' => 'trace-1', 'type' => 'click', 'timestamp' => '2000-01-01T00:00:00.000Z']);
        $this->tracer->recordAction('pay');
        $collector->collect(['trace_id' => 'trace-1', 'type' => 'fetch', 'timestamp' => '2999-01-01T00:00:00.000Z']);

        self::assertSame(['click', 'action', 'fetch'], array_column($this->database->getTrace('trace-1')['events'], 'event_type'));
    }

    public function testActionsDoNotReplaceEachOther(): void
    {
        $this->tracer->recordAction('load_cart', null, 10.0);
        $this->tracer->recordAction('pay', null, 80.0);
        $this->tracer->recordAction('send_receipt', null, 5.0);

        $trace = $this->database->getTrace('trace-1');

        self::assertSame('load_cart', $trace['action']);
        self::assertSame(['load_cart', 'pay', 'send_receipt'], array_column($trace['events'], 'event_name'));
        // The trace keeps the longest duration, for the slow requests view.
        self::assertEqualsWithDelta(80.0, (float)$trace['duration_ms'], 0.001);
    }

    public function testRecordError(): void
    {
        $this->tracer->recordAction('pay', null, 12.0);
        $this->tracer->recordError('Payment declined', '#0 Checkout.php(12)', ['card' => 'visa']);

        $trace = $this->database->getTrace('trace-1');

        // The action is kept and the trace is marked as failed.
        self::assertSame('pay', $trace['action']);
        self::assertSame('Payment declined', $trace['error_message']);
        self::assertSame('#0 Checkout.php(12)', $trace['error_stack']);

        $error = $trace['events'][1];
        self::assertSame('error', $error['event_type']);
        self::assertSame('Payment declined', $error['error_message']);
        self::assertSame('#0 Checkout.php(12)', $error['error_stack']);
        self::assertSame(['card' => 'visa'], $error['metadata']);
        self::assertSame(['error'], array_column($this->database->getErrorEvents(), 'event_type'));
    }

    public function testTheFirstErrorMarksTheTraceAndLaterOnesAreKeptAsEvents(): void
    {
        $this->tracer->recordError('First');
        $this->tracer->recordError('Second');

        $trace = $this->database->getTrace('trace-1');

        self::assertSame('First', $trace['error_message']);
        self::assertSame(['First', 'Second'], array_column($trace['events'], 'error_message'));
    }

    public function testPhpAddsToTheBrowserTraceInsteadOfReplacingIt(): void
    {
        (new TraceCollector($this->database))->collect([
            'trace_id' => 'trace-1',
            'type' => 'click',
            'name' => 'pay_button',
            'user_agent' => 'TestAgent',
        ]);

        // PHP received the same trace ID through X-Trace-ID.
        $this->tracer->recordAction('pay', null, 30.0);
        $this->tracer->recordQuery('UPDATE orders SET paid = 1', 2.0, 1);

        $trace = $this->database->getTrace('trace-1');

        self::assertSame('frontend', $trace['source']);
        self::assertSame(['click', 'action'], array_column($trace['events'], 'event_type'));
        self::assertSame(['frontend', 'backend'], array_column($trace['events'], 'source'));
        self::assertSame('pay', $trace['action']);
        self::assertCount(1, $trace['queries']);
    }

    public function testRecordEventQueryAndApiCall(): void
    {
        $this->tracer->recordEvent('order', 'order_created', ['total' => 10]);
        $this->tracer->recordQuery('SELECT * FROM orders', 3.2, 4);
        $this->tracer->recordApiCall('https://api.example.test/pay', 'POST', 502, 80.0, 0, 'Bad gateway');

        $events = $this->database->getEvents('trace-1');
        self::assertSame('order_created', $events[0]['event_name']);
        self::assertSame('shop', $events[0]['app_id']);

        $queries = $this->database->getSlowQueries(0);
        self::assertSame('SELECT * FROM orders', $queries[0]['query']);
        self::assertSame(4, (int)$queries[0]['rows_affected']);

        $apiCalls = $this->database->getConnection()->query('SELECT * FROM api_calls')->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame('502', (string)$apiCalls[0]['status_code']);
        self::assertSame('Bad gateway', $apiCalls[0]['error_message']);
    }

    public function testRecordExceptionKeepsTheWholeException(): void
    {
        $root = new \InvalidArgumentException('SKU-789 is unknown', 4);
        $exception = new RuntimeException('Out of stock', 409, $root);

        $this->tracer->recordException($exception, ['sku' => 'SKU-789']);

        $trace = $this->database->getTrace('trace-1');
        self::assertSame('Out of stock', $trace['error_message']);

        $event = $trace['events'][0];
        self::assertSame('error', $event['event_type']);
        self::assertSame('Out of stock', $event['error_message']);
        self::assertSame(RuntimeException::class, $event['metadata']['exception']);
        self::assertSame(__FILE__, $event['metadata']['file']);
        self::assertSame($exception->getLine(), $event['metadata']['line']);
        self::assertSame(409, $event['metadata']['code']);
        self::assertSame('SKU-789', $event['metadata']['sku']);
        self::assertSame([[
            'exception' => \InvalidArgumentException::class,
            'message' => 'SKU-789 is unknown',
            'file' => __FILE__,
            'line' => $root->getLine(),
        ]], $event['metadata']['previous']);

        self::assertStringStartsWith('RuntimeException: Out of stock in ' . __FILE__ . ':' . $exception->getLine() . "\n#0 ", $event['error_stack']);
        self::assertStringContainsString("\n\nCaused by InvalidArgumentException: SKU-789 is unknown in ", $event['error_stack']);
    }

    public function testRecordExceptionWithoutAMessageUsesTheClass(): void
    {
        $this->tracer->recordException(new \LogicException());

        self::assertSame('LogicException', $this->database->getTrace('trace-1')['error_message']);
    }

    public function testTraceReturnsTheCallbackResultAndRecordsTheAction(): void
    {
        $result = $this->tracer->trace('compute', fn () => 42);

        self::assertSame(42, $result);
        self::assertSame('compute', $this->database->getTrace('trace-1')['action']);
    }

    public function testTraceRecordsTheErrorAndRethrows(): void
    {
        try {
            $this->tracer->trace('compute', function () {
                throw new RuntimeException('Out of stock');
            });
            self::fail('The exception was not rethrown.');
        } catch (RuntimeException $e) {
            self::assertSame('Out of stock', $e->getMessage());
        }

        self::assertSame('Out of stock', $this->database->getTrace('trace-1')['error_message']);
    }

    public function testTraceRecordsAPhpErrorAndRethrowsIt(): void
    {
        try {
            $this->tracer->trace('divide', fn () => intdiv(1, 0));
            self::fail('The error was not rethrown.');
        } catch (\DivisionByZeroError $e) {
            self::assertSame('Division by zero', $e->getMessage());
        }

        $trace = $this->database->getTrace('trace-1');
        self::assertSame('Division by zero', $trace['error_message']);
        self::assertSame(\DivisionByZeroError::class, $trace['events'][0]['metadata']['exception']);
        self::assertSame(['error'], array_column($trace['events'], 'event_type'));
    }

    public function testTraceQueryRecordsAPhpErrorAndRethrowsIt(): void
    {
        try {
            $this->tracer->traceQuery('SELECT 1', function () {
                throw new \TypeError('Bad argument');
            });
            self::fail('The error was not rethrown.');
        } catch (\TypeError $e) {
        }

        self::assertSame('Bad argument', $this->database->getSlowQueries(-1)[0]['error_message']);
    }

    public function testTraceHttpRequestRecordsAPhpErrorAndRethrowsIt(): void
    {
        try {
            $this->tracer->traceHttpRequest('https://api.example.test/stock', function () {
                throw new \Error('Call to undefined function curl_init()');
            });
            self::fail('The error was not rethrown.');
        } catch (\Error $e) {
        }

        $call = $this->database->getConnection()->query('SELECT * FROM api_calls')->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('Call to undefined function curl_init()', $call['error_message']);
    }

    public function testAPhpErrorWhileRecordingDoesNotBreakTheApplication(): void
    {
        $failing = new class ($this->dbPath) extends Database {
            public function recordEvent(...$arguments)
            {
                throw new \TypeError('Storage failed');
            }
        };
        $tracer = (new Tracer($failing))->setTraceId('trace-2');

        $previous = ini_set('error_log', \PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        try {
            $tracer->recordAction('pay');
            $tracer->recordError('Boom');
            $tracer->recordEvent('order');
        } finally {
            ini_set('error_log', (string)$previous);
        }

        self::assertNotNull($failing->getTrace('trace-2'));
    }

    public function testTraceQueryRecordsTheRowCount(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE items (id INTEGER)');
        $pdo->exec('INSERT INTO items VALUES (1), (2), (3)');

        $this->tracer->traceQuery('DELETE FROM items', fn () => $pdo->query('DELETE FROM items'));

        $query = $this->database->getSlowQueries(-1)[0];
        self::assertSame('DELETE FROM items', $query['query']);
        self::assertSame(3, (int)$query['rows_affected']);
    }

    public function testTraceHttpRequestRecordsStatusAndSize(): void
    {
        $this->tracer->traceHttpRequest('https://api.example.test/stock', fn () => ['http_code' => 404, 'content' => 'missing']);

        $call = $this->database->getConnection()->query('SELECT * FROM api_calls')->fetch(\PDO::FETCH_ASSOC);

        self::assertSame('https://api.example.test/stock', $call['endpoint']);
        self::assertSame(404, (int)$call['status_code']);
        self::assertSame(7, (int)$call['response_size']);
    }
}
