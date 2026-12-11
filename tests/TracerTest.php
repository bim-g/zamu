<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Wepesi\Zamu\Database;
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
        self::assertSame(['order' => 7], $trace['metadata']);
    }

    public function testRecordError(): void
    {
        $this->tracer->recordError('Payment declined', '#0 Checkout.php(12)');

        $trace = $this->database->getTrace('trace-1');

        self::assertSame('Payment declined', $trace['error_message']);
        self::assertSame('#0 Checkout.php(12)', $trace['error_stack']);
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
