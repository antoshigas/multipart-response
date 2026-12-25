<?php

declare(strict_types=1);

namespace MultipartResponse\Tests;

use RuntimeException;

/**
 * The web server that is built into PHP, serving tests/fixtures.
 */
final class WebServer
{
    /**
     * @param resource $process
     */
    private function __construct(
        private $process,
        private readonly string $address,
    ) {}

    /**
     * @param array<string, string> $environment
     */
    public static function start(array $environment = []): self
    {
        $address = '127.0.0.1:' . self::findFreePort();
        $command = [PHP_BINARY, '-d', 'display_errors=0', '-S', $address, '-t', __DIR__ . '/fixtures'];
        $null = ['file', '/dev/null', 'w'];

        $process = proc_open($command, [1 => $null, 2 => $null], $pipes, null, $environment + getenv());
        if ($process === false) {
            throw new RuntimeException('The web server could not be started.');
        }
        $server = new self($process, $address);

        for ($attempt = 0; $attempt < 100; ++$attempt) {
            $connection = @stream_socket_client('tcp://' . $address);
            if ($connection !== false) {
                fclose($connection);

                return $server;
            }
            usleep(50_000);
        }

        $server->stop();

        throw new RuntimeException('The web server did not start.');
    }

    /**
     * Sends a request and returns the connection, so that the test can watch the response arrive.
     *
     * @return resource
     */
    public function request(string $path)
    {
        $connection = stream_socket_client('tcp://' . $this->address);
        if ($connection === false) {
            throw new RuntimeException('The web server does not accept connections.');
        }

        // HTTP/1.0 keeps the body free of chunk sizes.
        fwrite($connection, sprintf("GET %s HTTP/1.0\r\nHost: %s\r\n\r\n", $path, $this->address));
        stream_set_timeout($connection, 10);

        return $connection;
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }

    private static function findFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('No free port was found.');
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }
}
