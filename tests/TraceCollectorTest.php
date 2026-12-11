<?php

namespace Wepesi\Zamu\Tests;

use Exception;
use PHPUnit\Framework\TestCase;
use Wepesi\Zamu\Database;
use Wepesi\Zamu\TraceCollector;

final class TraceCollectorTest extends TestCase
{
    use TempDatabase;

    private Database $database;
    private TraceCollector $collector;

    protected function setUp(): void
    {
        $this->database = $this->createDatabase();
        $this->collector = new TraceCollector($this->database);
    }

    protected function tearDown(): void
    {
        unset($this->collector, $this->database);
        $this->deleteDatabase();
    }

    public function testCollectStoresABrowserEvent(): void
    {
        $traceId = $this->collector->collect([
            'trace_id' => 'abc-1',
            'app_id' => 'shop',
            'type' => 'fetch',
            'name' => 'GET /api/cart',
            'duration_ms' => 35.5,
            'url' => '/api/cart',
            'status' => 200,
            'user_agent' => 'TestAgent',
            'metadata' => ['method' => 'GET'],
        ]);

        self::assertSame('abc-1', $traceId);

        $trace = $this->database->getTrace('abc-1');
        self::assertSame('frontend', $trace['source']);
        self::assertSame('shop', $trace['app_id']);

        $event = $trace['events'][0];
        self::assertSame('fetch', $event['event_type']);
        self::assertSame('GET /api/cart', $event['event_name']);
        self::assertSame('200', $event['status']);
        self::assertSame('TestAgent', $event['user_agent']);
        self::assertSame(['method' => 'GET'], $event['metadata']);
    }

    public function testCollectStoresNestedEvents(): void
    {
        $this->collector->collect([
            'trace_id' => 'abc-1',
            'type' => 'page_load',
            'events' => [
                ['type' => 'click', 'name' => 'buy'],
                ['type' => 'error', 'error_message' => 'x is undefined'],
            ],
        ]);

        $types = array_column($this->database->getTrace('abc-1')['events'], 'event_type');
        sort($types);

        self::assertSame(['click', 'error', 'page_load'], $types);
    }

    public function testCollectRejectsDataWithoutATraceId(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Trace ID is required');

        $this->collector->collect(['type' => 'click']);
    }

    public function testCollectBatchReportsEachItem(): void
    {
        $results = $this->collector->collectBatch([
            ['trace_id' => 'abc-1', 'type' => 'click'],
            ['type' => 'click'],
            ['trace_id' => 'abc-1', 'type' => 'scroll'],
        ]);

        self::assertSame([true, false, true], array_column($results, 'success'));
        self::assertCount(2, $this->database->getEvents('abc-1'));
    }
}
