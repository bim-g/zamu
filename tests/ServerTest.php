<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;
use Wepesi\Zamu\Database;

/**
 * The HTTP API and the dashboard files, served by public/router.php on PHP's
 * built-in web server.
 */
final class ServerTest extends TestCase
{
    use BuiltInServer;

    public static function setUpBeforeClass(): void
    {
        self::startServer(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'router.php');
    }

    public static function tearDownAfterClass(): void
    {
        self::stopServer();
    }

    public function testHealth(): void
    {
        $response = $this->request('GET', '/api/health');

        self::assertSame(200, $response['status']);
        self::assertStringStartsWith('application/json', $response['headers']['content-type']);
        $data = $this->json($response);
        self::assertSame('healthy', $data['status']);
        self::assertIsString($data['project']);
        self::assertNotSame('', $data['project']);
    }

    public function testHealthGivesTheDatabaseFileAndTheRetention(): void
    {
        $data = $this->json($this->request('GET', '/api/health'));

        self::assertIsString($data['database']);
        self::assertStringEndsWith('.sqlite', $data['database']);
        // Relative to the project folder (here the Zamu package), not this machine's full path
        self::assertSame('config/config.json', $data['config']);
        self::assertIsInt($data['retention_days']);
        self::assertGreaterThan(0, $data['retention_days']);
    }

    public function testCollectingAnEventMakesItVisibleInTheTrace(): void
    {
        $response = $this->postJson('/api/trace-collector', [
            'trace_id' => 'aaaa1111-1',
            'type' => 'click',
            'name' => 'buy_button',
        ]);

        self::assertSame(200, $response['status']);
        self::assertSame(['success' => true, 'trace_id' => 'aaaa1111-1'], $this->json($response));

        $trace = $this->json($this->request('GET', '/api/traces/aaaa1111-1'));
        self::assertSame('frontend', $trace['source']);
        self::assertSame('buy_button', $trace['events'][0]['event_name']);
    }

    public function testCollectingABatch(): void
    {
        $response = $this->postJson('/api/trace-collector', [
            ['trace_id' => 'bbbb2222-1', 'type' => 'click'],
            ['trace_id' => 'bbbb2222-1', 'type' => 'scroll'],
        ]);

        $data = $this->json($response);
        self::assertTrue($data['success']);
        self::assertCount(2, $data['results']);

        $events = $this->json($this->request('GET', '/api/events?trace_id=bbbb2222-1'))['events'];
        self::assertCount(2, $events);
    }

    public function testErrorsCanBeFilteredByApp(): void
    {
        $this->postJson('/api/trace-collector', [
            ['trace_id' => 'eeee1111-1', 'app_id' => 'shop', 'type' => 'error', 'error_message' => 'shop broke'],
            ['trace_id' => 'eeee1111-2', 'app_id' => 'blog', 'type' => 'error', 'error_message' => 'blog broke'],
        ]);

        $shop = $this->json($this->request('GET', '/api/events/errors?app_id=shop'))['errors'];
        self::assertSame(['shop broke'], array_column($shop, 'error_message'));

        $all = array_column($this->json($this->request('GET', '/api/events/errors'))['errors'], 'error_message');
        self::assertContains('shop broke', $all);
        self::assertContains('blog broke', $all);
    }

    public function testABeaconSentAsPlainTextIsCollected(): void
    {
        // navigator.sendBeacon() sends the batch as text/plain when the page is left.
        $response = $this->request(
            'POST',
            '/api/trace-collector',
            json_encode([['trace_id' => 'ffff1111-1', 'type' => 'lifecycle', 'name' => 'page_hidden']]),
            ['Content-Type' => 'text/plain;charset=UTF-8']
        );

        self::assertSame(200, $response['status']);
        self::assertSame('page_hidden', $this->json($this->request('GET', '/api/traces/ffff1111-1'))['events'][0]['event_name']);
    }

    public function testTheAppIdHeaderIsUsedWhenThePayloadHasNone(): void
    {
        $this->postJson('/api/trace-collector', ['trace_id' => 'cccc3333-1', 'type' => 'click'], ['X-App-ID' => 'shop']);

        self::assertSame('shop', $this->json($this->request('GET', '/api/traces/cccc3333-1'))['app_id']);
        self::assertContains('shop', $this->json($this->request('GET', '/api/apps'))['apps']);
    }

    public function testInvalidJsonIsRejected(): void
    {
        $response = $this->request('POST', '/api/trace-collector', '{not json', ['Content-Type' => 'application/json']);

        self::assertSame(400, $response['status']);
    }

    public function testABadBatchItemIsReportedOnItsOwn(): void
    {
        $response = $this->request('POST', '/api/trace-collector', '["abc", {"trace_id": "fafa7777-1", "type": "click"}, null]', [
            'Content-Type' => 'application/json',
            'X-App-ID' => 'shop',
        ]);

        self::assertSame(200, $response['status']);
        self::assertSame([false, true, false], array_column($this->json($response)['results'], 'success'));
        self::assertSame('shop', $this->json($this->request('GET', '/api/traces/fafa7777-1'))['app_id']);
    }

    public function testABodyThatIsNotAnObjectOrArrayIsRejected(): void
    {
        $response = $this->request('POST', '/api/trace-collector', '"abc"', ['Content-Type' => 'application/json']);

        self::assertSame(400, $response['status']);
        self::assertArrayHasKey('error', $this->json($response));
    }

    public function testUnknownTraceAndEndpointAre404(): void
    {
        self::assertSame(404, $this->request('GET', '/api/traces/ffff0000-1')['status']);
        self::assertSame(404, $this->request('GET', '/api/nothing-here')['status']);
    }

    public function testTimelineNeedsATraceId(): void
    {
        self::assertSame(400, $this->request('GET', '/api/events/timeline')['status']);
    }

    public function testListingEndpointsAnswerWithJson(): void
    {
        $this->postJson('/api/trace-collector', ['trace_id' => 'dddd4444-1', 'type' => 'fetch_error', 'error_message' => 'HTTP 500']);

        $expectations = [
            '/api/traces' => 'traces',
            '/api/traces/errors' => 'errors',
            '/api/traces/slow?threshold=500ms' => 'slow_traces',
            '/api/queries/slow' => 'slow_queries',
            '/api/events/summary' => 'summary',
            '/api/events/web-vitals' => 'vitals',
            '/api/events/errors' => 'errors',
            '/api/events/timeline?trace_id=dddd4444-1' => 'events',
            '/api/metrics' => 'total_traces',
        ];

        foreach ($expectations as $path => $key) {
            $response = $this->request('GET', $path);
            self::assertSame(200, $response['status'], $path);
            self::assertArrayHasKey($key, $this->json($response), $path);
        }

        $errorTypes = array_column($this->json($this->request('GET', '/api/events/errors'))['errors'], 'event_type');
        self::assertContains('fetch_error', $errorTypes);
    }

    public function testArrayQueryParametersAreIgnoredAndTheAnswerStaysJson(): void
    {
        $this->postJson('/api/trace-collector', ['trace_id' => 'aaaa8888-1', 'type' => 'click']);

        $paths = [
            '/api/traces?source[]=x&component[]=x&app_id[]=x&start_date[]=x&limit[]=5',
            '/api/traces/errors?limit[]=5&offset[]=1',
            '/api/traces/slow?threshold[]=5',
            '/api/queries/slow?threshold[]=5',
            '/api/events?trace_id[]=x&type[]=x',
            '/api/events/summary?trace_id[]=x',
            '/api/events/web-vitals?trace_id[]=x',
            '/api/events/errors?limit[]=x',
            '/api/metrics?app_id[]=x',
            '/api/export?format[]=csv&source[]=x',
        ];

        foreach ($paths as $path) {
            $response = $this->request('GET', $path);
            self::assertSame(200, $response['status'], $path);
            self::assertStringNotContainsString('Warning', $response['body'], $path);
            $this->json($response);
        }

        // An ignored filter means no filter: the trace is listed.
        $traces = $this->json($this->request('GET', '/api/traces?source[]=x'))['traces'];
        self::assertContains('aaaa8888-1', array_column($traces, 'trace_id'));

        // The timeline needs a trace ID, and an array is not one.
        self::assertSame(400, $this->request('GET', '/api/events/timeline?trace_id[]=x')['status']);
    }

    public function testNumericParameters(): void
    {
        self::assertSame(500, $this->json($this->request('GET', '/api/traces/slow?threshold=500ms'))['threshold']);
        self::assertSame(500, $this->json($this->request('GET', '/api/traces/slow?threshold=abc'))['threshold']);
        self::assertSame(10000, $this->json($this->request('GET', '/api/queries/slow?threshold=99999999999999999999'))['threshold']);
    }

    public function testCsvExport(): void
    {
        $response = $this->request('GET', '/api/export?format=csv');

        self::assertSame(200, $response['status']);
        self::assertStringStartsWith('text/csv', $response['headers']['content-type']);
        self::assertStringStartsWith('Trace ID,Timestamp,Source', $response['body']);
    }

    public function testPreflightIsAnswered(): void
    {
        $response = $this->request('OPTIONS', '/api/trace-collector');

        self::assertSame(200, $response['status']);
        self::assertStringContainsString('X-Trace-ID', $response['headers']['access-control-allow-headers']);
    }

    public function testTracesAreStoredInTheConfiguredDatabaseNotTheWorkingDirectory(): void
    {
        $this->postJson('/api/trace-collector', ['trace_id' => 'eeee5555-1', 'type' => 'click']);

        self::assertFileExists(self::$database);
        self::assertNotNull((new Database(self::$database))->getTrace('eeee5555-1'));
        self::assertDirectoryDoesNotExist(self::$workDir . DIRECTORY_SEPARATOR . 'data');
    }

    public function testTheDemoTraceWrittenByTheSdkIsReadByTheApi(): void
    {
        $data = $this->json($this->request('POST', '/api/demo-trace'));

        self::assertTrue($data['success']);
        $response = $this->request('GET', '/api/traces/' . $data['trace_id']);
        self::assertSame(200, $response['status']);
        $trace = $this->json($response);
        self::assertCount(2, $trace['queries']);
        self::assertCount(2, $trace['api_calls']);
    }

    public function testTheDemoTraceJoinsTheBrowserTrace(): void
    {
        $this->postJson('/api/trace-collector', ['trace_id' => 'abcd6666-1', 'type' => 'click', 'name' => 'run_demo']);

        $data = $this->json($this->request('POST', '/api/demo-trace', null, ['X-Trace-ID' => 'abcd6666-1']));

        self::assertSame('abcd6666-1', $data['trace_id']);
        $trace = $this->json($this->request('GET', '/api/traces/abcd6666-1'));
        self::assertSame('frontend', $trace['source']);
        self::assertSame('process_order', $trace['action']);
        self::assertSame('Inventory check failed for SKU-789', $trace['error_message']);
        self::assertSame(['click', 'action', 'order', 'error'], array_column($trace['events'], 'event_type'));
        self::assertCount(2, $trace['queries']);
        self::assertCount(2, $trace['api_calls']);
    }

    public function testTheDashboardFilesAreServed(): void
    {
        $home = $this->request('GET', '/');
        self::assertSame(302, $home['status']);
        self::assertSame('/dashboard.html', $home['headers']['location'] ?? null);
        self::assertSame(200, $this->request('GET', '/examples.html')['status']);
        self::assertSame(200, $this->request('GET', '/dashboard.html')['status']);

        $script = $this->request('GET', '/trace.js');
        self::assertSame(200, $script['status']);
        self::assertStringContainsString('X-Trace-ID', $script['body']);
    }
}
