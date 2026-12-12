<?php

namespace Wepesi\Zamu\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The `bin/zamu` launcher: it must refuse a port that is already in use,
 * because on Windows PHP's built-in server would listen on it anyway and
 * another project's traces would reach this Zamu.
 */
class LauncherTest extends TestCase
{
    public function testHelpShowsTheDefaultPort(): void
    {
        $result = $this->runLauncher(['--help']);

        $this->assertSame(0, $result['exit']);
        $this->assertStringContainsString('--port=8765', $result['stdout']);
    }

    public function testStopsWhenThePortIsInUse(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($listener === false) {
            $this->markTestSkipped('Cannot open a local port: ' . $errstr);
        }
        $address = stream_socket_get_name($listener, false);
        $port = (int)substr($address, strrpos($address, ':') + 1);

        try {
            $result = $this->runLauncher(['--port=' . $port]);
        } finally {
            fclose($listener);
        }

        $this->assertSame(1, $result['exit']);
        $this->assertStringContainsString("Port $port is already in use", $result['stderr']);
        $this->assertMatchesRegularExpression('/zamu --port=\d+/', $result['stderr']);
        $this->assertStringNotContainsString('Zamu is running', $result['stdout']);
    }

    /**
     * Run bin/zamu and wait for it to exit (max 15 seconds: if it started a
     * server instead, stop it and fail).
     *
     * @param list<string> $args
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runLauncher(array $args): array
    {
        $command = array_merge([PHP_BINARY, dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'zamu'], $args);
        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        $this->assertIsResource($process, 'Cannot run bin/zamu.');
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + 15;
        do {
            $stdout .= (string)stream_get_contents($pipes[1]);
            $stderr .= (string)stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $stdout .= (string)stream_get_contents($pipes[1]);
        $stderr .= (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        if ($status['running']) {
            proc_terminate($process);
            proc_close($process);
            $this->fail("bin/zamu did not exit.\nstdout: $stdout\nstderr: $stderr");
        }
        proc_close($process);

        return ['exit' => $status['exitcode'], 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
