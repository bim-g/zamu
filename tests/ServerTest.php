<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;
use Wepesi\Zamu\Database;

/**
 * The HTTP API and the dashboard files, served by PHP's built-in web server
 * the way `vendor/bin/zamu` serves them, so routes, status codes and bodies
 * are real.
 */
final class ServerTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static string $baseUrl = '';
    private static string $workDir = '';
    private static string $database = '';

    public static function setUpBeforeClass(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($probe === false) {
            self::markTestSkipped('Cannot open a local port: ' . $errstr);
        }
        $address = stream_socket_get_name($probe, false);
        fclose($probe);
        $port = (int)substr($address, strrpos($address, ':') + 1);

        // Run the server from an empty working directory (the database must not
        // depend on it) and point it at a temporary database with ZAMU_DATABASE,
        // so the tests never touch a real one.
        self::$workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zamu-server-test-' . bin2hex(random_bytes(4));
        mkdir(self::$workDir);
        self::$database = self::$workDir . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'traces.sqlite';
        $env = getenv();
        $env['ZAMU_DATABASE'] = self::$database;

        $public = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public';
        $command = [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $public, $public . DIRECTORY_SEPARATOR . 'router.php'];
        $null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        self::$server = proc_open($command, [['pipe', 'r'], ['file', $null, 'w'], ['file', $null, 'w']], $pipes, self::$workDir, $env);
        if (!is_resource(self::$server)) {
            self::markTestSkipped('Cannot start the PHP built-in web server.');
        }

        self::$baseUrl = 'http://127.0.0.1:' . $port;

        // Wait until the server accepts connections (max ~5 seconds).
        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(50000);
        }

        self::markTestSkipped('The PHP built-in web server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        self::$server = null;

        if (self::$workDir !== '' && is_dir(self::$workDir)) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::$workDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $file) {
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
            @rmdir(self::$workDir);
        }
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function request(string $method, string $path, ?string $body = null, array $headers = []): array
    {
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'timeout' => 20,
        ]]);

        $responseBody = file_get_contents(self::$baseUrl . $path, false, $context);

        $status = 0;
        $responseHeaders = [];
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $match)) {
                $status = (int)$match[1];
            } elseif (strpos($line, ':') !== false) {
                [$name, $value] = explode(':', $line, 2);
                $responseHeaders[strtolower(trim($name))] = trim($value);
            }
        }

        return ['status' => $status, 'headers' => $responseHeaders, 'body' => (string)$responseBody];
    }

    /** @return array<mixed> */
    private function json(array $response): array
    {
        $data = json_decode($response['body'], true);
        self::assertIsArray($data, 'Not JSON: ' . $response['body']);
        return $data;
    }

    private function postJson(string $path, array $data, array $headers = []): array
    {
        return $this->request('POST', $path, json_encode($data), $headers + ['Content-Type' => 'application/json']);
    }

    public function testHealth(): void
    {
        $response = $this->request('GET', '/api/health');

        self::assertSame(200, $response['status']);
        self::assertStringStartsWith('application/json', $response['headers']['content-type']);
        self::assertSame('healthy', $this->json($response)['status']);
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

    public function testAPhpErrorIsAnsweredWithJson(): void
    {
        // A batch item that is not an object makes the X-App-ID handling fail
        // with a TypeError, not an Exception.
        $response = $this->request('POST', '/api/trace-collector', '["abc"]', [
            'Content-Type' => 'application/json',
            'X-App-ID' => 'shop',
        ]);

        self::assertSame(500, $response['status']);
        self::assertSame('Internal Server Error', $this->json($response)['error']);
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
        self::assertStringContainsString('<html', $this->request('GET', '/')['body']);
        self::assertSame(200, $this->request('GET', '/dashboard.html')['status']);

        $script = $this->request('GET', '/trace.js');
        self::assertSame(200, $script['status']);
        self::assertStringContainsString('X-Trace-ID', $script['body']);
    }
}
