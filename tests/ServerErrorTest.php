<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The API when the code behind it fails with a PHP Error, served by
 * tests/fixtures/failing-router.php on PHP's built-in web server.
 */
final class ServerErrorTest extends TestCase
{
    use BuiltInServer;

    public static function setUpBeforeClass(): void
    {
        self::startServer(__DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'failing-router.php');
    }

    public static function tearDownAfterClass(): void
    {
        self::stopServer();
    }

    public function testAPhpErrorIsAnsweredWithJson(): void
    {
        $response = $this->request('GET', '/api/traces');

        self::assertSame(500, $response['status'], $response['body']);
        self::assertSame(['error' => 'Internal Server Error', 'message' => 'Storage failed'], $this->json($response));
    }
}
