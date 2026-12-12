<?php

namespace Wepesi\Zamu\Tests;

/**
 * Runs a router script on PHP's built-in web server, the way
 * `vendor/bin/zamu` serves Zamu, so routes, status codes and bodies are real.
 *
 * The server runs from an empty working directory (the database must not
 * depend on it) with ZAMU_DATABASE pointing to a temporary database, so the
 * tests never touch a real one.
 */
trait BuiltInServer
{
    /** @var resource|null */
    private static $server = null;
    private static string $baseUrl = '';
    private static string $workDir = '';
    private static string $database = '';

    /** Start PHP's built-in web server with the given router script. */
    protected static function startServer(string $router): void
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
        $command = [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $public, $router];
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

    protected static function stopServer(): void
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
            'follow_location' => 0,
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
}
