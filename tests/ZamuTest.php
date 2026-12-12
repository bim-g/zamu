<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Wepesi\Zamu\Database;
use Wepesi\Zamu\Zamu;

final class ZamuTest extends TestCase
{
    use TempDatabase;

    protected function setUp(): void
    {
        self::resetZamu();
        $this->createDatabase();
    }

    protected function tearDown(): void
    {
        self::resetZamu();
        unset($_SERVER['HTTP_X_TRACE_ID'], $_SERVER['HTTP_X_APP_ID'], $_SERVER['HTTP_HOST']);
        $this->deleteDatabase();
    }

    /** Zamu keeps its state in static properties: clear them between tests. */
    private static function resetZamu(): void
    {
        $class = new ReflectionClass(Zamu::class);
        foreach (['tracer' => null, 'database' => null, 'initialized' => false, 'config' => []] as $name => $value) {
            $property = $class->getProperty($name);
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, $value);
        }
    }

    public function testTheAppIsTheOneTheBrowserSent(): void
    {
        $_SERVER['HTTP_X_APP_ID'] = 'shop';
        $_SERVER['HTTP_HOST'] = 'localhost:8000';

        Zamu::init(['dataPath' => $this->dbPath]);

        self::assertSame('shop', Zamu::getAppId());
    }

    public function testWithoutAppTheRequestHostNamesIt(): void
    {
        // Same default as trace.js: the page's host and port.
        $_SERVER['HTTP_HOST'] = 'localhost:8000';

        Zamu::init(['dataPath' => $this->dbPath]);

        self::assertSame('localhost:8000', Zamu::getAppId());
    }

    public function testAnExplicitAppWins(): void
    {
        $_SERVER['HTTP_X_APP_ID'] = 'shop';

        Zamu::init(['dataPath' => $this->dbPath, 'appId' => 'shop-api']);

        self::assertSame('shop-api', Zamu::getAppId());
    }

    public function testOnTheCommandLineThereIsNoAppByDefault(): void
    {
        unset($_SERVER['HTTP_HOST'], $_SERVER['HTTP_X_APP_ID']);

        Zamu::init(['dataPath' => $this->dbPath]);

        self::assertNull(Zamu::getAppId());
    }

    public function testRecordingBeforeInitThrows(): void
    {
        $this->expectException(RuntimeException::class);

        Zamu::recordAction('pay');
    }

    public function testInitUsesTheTraceIdFromTheBrowserHeader(): void
    {
        $_SERVER['HTTP_X_TRACE_ID'] = 'from-browser-1';

        Zamu::init(['dataPath' => $this->dbPath]);

        self::assertTrue(Zamu::isInitialized());
        self::assertSame('from-browser-1', Zamu::getTraceId());
    }

    public function testAnExplicitTraceIdWinsOverTheHeader(): void
    {
        $_SERVER['HTTP_X_TRACE_ID'] = 'from-browser-1';

        Zamu::init(['dataPath' => $this->dbPath, 'traceId' => 'manual-1']);

        self::assertSame('manual-1', Zamu::getTraceId());
    }

    public function testInitGeneratesATraceIdWithoutAHeader(): void
    {
        Zamu::init(['dataPath' => $this->dbPath]);

        self::assertNotEmpty(Zamu::getTraceId());
    }

    public function testRecordsGoToTheConfiguredDatabase(): void
    {
        Zamu::init(['dataPath' => $this->dbPath, 'traceId' => 'abc-1', 'component' => 'Checkout', 'appId' => 'shop']);

        Zamu::recordAction('pay', ['order' => 7], 12.0);
        Zamu::recordEvent('order', 'order_created');
        Zamu::recordQuery('SELECT 1', 1.5, 1);
        Zamu::recordApiCall('https://api.example.test/pay', 'POST', 200, 20.0);

        $trace = (new Database($this->dbPath))->getTrace('abc-1');

        self::assertSame('pay', $trace['action']);
        self::assertSame('Checkout', $trace['component']);
        self::assertSame('shop', $trace['app_id']);
        self::assertSame(['action', 'order'], array_column($trace['events'], 'event_type'));
        self::assertCount(1, $trace['queries']);
        self::assertCount(1, $trace['api_calls']);
    }

    public function testRecordException(): void
    {
        Zamu::init(['dataPath' => $this->dbPath, 'traceId' => 'abc-1']);

        Zamu::recordException(new \DomainException('Card declined'));

        $trace = (new Database($this->dbPath))->getTrace('abc-1');
        self::assertSame('Card declined', $trace['error_message']);
        self::assertSame(\DomainException::class, $trace['events'][0]['metadata']['exception']);
    }

    public function testASecondInitIsIgnored(): void
    {
        Zamu::init(['dataPath' => $this->dbPath, 'traceId' => 'first-1']);
        Zamu::init(['dataPath' => $this->dbPath, 'traceId' => 'second-1']);

        self::assertSame('first-1', Zamu::getTraceId());
    }

    public function testInitReadsTheConfigFile(): void
    {
        $config = tempnam(sys_get_temp_dir(), 'zamu-config-');
        file_put_contents($config, json_encode(['app_name' => 'Test app']));

        try {
            Zamu::init(['configPath' => $config, 'dataPath' => $this->dbPath]);
            self::assertSame('Test app', Zamu::getConfig()['app_name']);
        } finally {
            unlink($config);
        }
    }
}
