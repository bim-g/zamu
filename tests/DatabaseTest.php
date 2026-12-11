<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;
use Wepesi\Zamu\Database;

final class DatabaseTest extends TestCase
{
    use TempDatabase;

    private Database $database;

    protected function setUp(): void
    {
        $this->database = $this->createDatabase();
    }

    protected function tearDown(): void
    {
        unset($this->database);
        $this->deleteDatabase();
    }

    public function testCreatesTheSchema(): void
    {
        $tables = $this->database->getConnection()
            ->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")
            ->fetchAll(\PDO::FETCH_COLUMN);

        foreach (['api_calls', 'db_queries', 'events', 'traces'] as $table) {
            self::assertContains($table, $tables);
        }
    }

    public function testOpeningAnExistingDatabaseKeepsItsData(): void
    {
        $this->database->createTrace('abc-1', 'backend', 'Checkout', 'pay');

        $reopened = new Database($this->dbPath);

        self::assertSame('pay', $reopened->getTrace('abc-1')['action']);
    }

    public function testGetTraceReturnsTheTraceWithItsEventsQueriesAndApiCalls(): void
    {
        $this->database->createTrace('abc-1', 'backend', 'Checkout', 'pay', 12.5, null, null, ['order' => 7], 'shop');
        $this->database->recordEvent('abc-1', 'click', 'pay_button', 1.0, ['x' => 1]);
        $this->database->recordQuery('abc-1', 'SELECT 1', 2.0, 1);
        $this->database->recordApiCall('abc-1', 'https://api.example.test/pay', 'POST', 201, 30.0, 512);

        $trace = $this->database->getTrace('abc-1');

        self::assertSame('Checkout', $trace['component']);
        self::assertSame('shop', $trace['app_id']);
        self::assertSame(['order' => 7], $trace['metadata']);
        self::assertCount(1, $trace['events']);
        self::assertSame(['x' => 1], $trace['events'][0]['metadata']);
        self::assertSame('SELECT 1', $trace['queries'][0]['query']);
        self::assertSame('POST', $trace['api_calls'][0]['method']);
    }

    public function testGetTraceReturnsNullForAnUnknownId(): void
    {
        self::assertNull($this->database->getTrace('missing'));
    }

    public function testCreateTraceIfNotExistsKeepsTheExistingTrace(): void
    {
        $this->database->createTrace('abc-1', 'backend', 'Checkout', 'pay');
        $this->database->createTraceIfNotExists('abc-1', 'frontend');

        $trace = $this->database->getTrace('abc-1');

        self::assertSame('backend', $trace['source']);
        self::assertSame('pay', $trace['action']);
    }

    public function testGetTracesFiltersBySourceAndApp(): void
    {
        $this->database->createTrace('t-1', 'backend', null, null, null, null, null, null, 'shop');
        $this->database->createTrace('t-2', 'frontend', null, null, null, null, null, null, 'shop');
        $this->database->createTrace('t-3', 'backend', null, null, null, null, null, null, 'blog');

        $ids = array_column($this->database->getTraces(10, 0, ['source' => 'backend', 'app_id' => 'shop']), 'trace_id');

        self::assertSame(['t-1'], $ids);
        self::assertSame(['blog', 'shop'], $this->database->getAppIds());
    }

    public function testErrorsAndSlowTraces(): void
    {
        $this->database->createTrace('fast', 'backend', null, 'ok', 10);
        $this->database->createTrace('slow', 'backend', null, 'ok', 900);
        $this->database->createTrace('failed', 'backend', null, 'error', 20, 'Boom', '#0 stack');

        self::assertSame(['failed'], array_column($this->database->getErrors(), 'trace_id'));
        self::assertSame(['slow'], array_column($this->database->getSlowTraces(500), 'trace_id'));
    }

    public function testSlowQueries(): void
    {
        $this->database->recordQuery('t-1', 'SELECT fast', 5);
        $this->database->recordQuery('t-1', 'SELECT slow', 250);

        self::assertSame(['SELECT slow'], array_column($this->database->getSlowQueries(100), 'query'));
    }

    public function testMetrics(): void
    {
        $this->database->createTrace('t-1', 'backend', null, 'ok', 100);
        $this->database->createTrace('t-2', 'backend', null, 'error', 300, 'Boom');
        $this->database->recordQuery('t-1', 'SELECT 1', 4);

        $metrics = $this->database->getMetrics();

        self::assertSame(2, $metrics['total_traces']);
        self::assertSame(1, $metrics['error_count']);
        self::assertEqualsWithDelta(200.0, $metrics['avg_duration_ms'], 0.001);
        self::assertEqualsWithDelta(300.0, $metrics['max_duration_ms'], 0.001);
        self::assertSame(1, $metrics['total_queries']);
    }

    public function testEventQueriesAndSummaries(): void
    {
        $this->database->recordEvent('t-1', 'click', 'buy', 1, null, null, null, null, null, null, '2026-01-01 10:00:00');
        $this->database->recordEvent('t-1', 'fetch', '/api/cart', 40, null, null, '/api/cart', '200', null, null, '2026-01-01 10:00:01');
        $this->database->recordEvent('t-1', 'fetch_error', '/api/pay', 15, null, null, '/api/pay', '500', 'HTTP 500', null, '2026-01-01 10:00:02');
        $this->database->recordEvent('t-2', 'web_vital', 'LCP', 1200, ['metric' => 'LCP', 'value' => 1200, 'rating' => 'good']);

        self::assertSame(['click', 'fetch', 'fetch_error'], array_column($this->database->getEventTimeline('t-1'), 'event_type'));
        $summary = $this->database->getEventsSummary('t-1');
        ksort($summary);
        self::assertSame(['click' => 1, 'fetch' => 1, 'fetch_error' => 1], $summary);
        self::assertSame(['fetch_error'], array_column($this->database->getErrorEvents(), 'event_type'));
        self::assertCount(2, $this->database->getNetworkEvents('t-1'));
        self::assertSame(['web_vital'], array_column($this->database->getEvents(null, 'web_vital'), 'event_type'));
        self::assertSame(['value' => 1200, 'rating' => 'good'], array_intersect_key($this->database->getWebVitals()['LCP'], ['value' => 0, 'rating' => 0]));

        $metrics = $this->database->getEventMetrics();
        self::assertSame(4, $metrics['total_events']);
        self::assertSame(1, $metrics['total_errors']);
        self::assertSame(2, $metrics['total_network']);
        self::assertSame(1, $metrics['total_vitals']);
    }

    public function testCleanupRemovesOldTracesWithTheirRows(): void
    {
        $this->database->createTrace('old', 'backend');
        $this->database->recordEvent('old', 'click');
        $this->database->recordQuery('old', 'SELECT 1', 1);
        $this->database->createTrace('new', 'backend');
        $this->database->getConnection()->exec("UPDATE traces SET timestamp = '2000-01-01 00:00:00' WHERE trace_id = 'old'");

        $this->database->cleanup(30);

        self::assertNull($this->database->getTrace('old'));
        self::assertNotNull($this->database->getTrace('new'));
        self::assertSame([], $this->database->getEvents('old'));
    }

    public function testCsvExportEscapesQuotes(): void
    {
        $this->database->createTrace('t-1', 'backend', 'Checkout', 'pay', 5, 'He said "no"');

        $lines = explode("\n", trim($this->database->exportAsCsv()));

        self::assertSame('Trace ID,Timestamp,Source,Component,Action,Duration (ms),Error', $lines[0]);
        self::assertStringEndsWith('"He said ""no"""', $lines[1]);
    }

    public function testJsonExportIncludesTheFullTrace(): void
    {
        $this->database->createTrace('t-1', 'backend');
        $this->database->recordQuery('t-1', 'SELECT 1', 1);

        $export = $this->database->exportAsJson();

        self::assertSame('SELECT 1', $export[0]['full_data']['queries'][0]['query']);
    }
}
