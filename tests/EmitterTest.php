<?php

declare(strict_types=1);

namespace MultipartResponse\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Runs against the web server that is built into PHP.
 */
final class EmitterTest extends TestCase
{
    private const FIRST_PART = "{\"part\":\"fast\"}\r\n---";

    private WebServer $server;
    private string $log;

    protected function setUp(): void
    {
        $this->log = sys_get_temp_dir() . '/multipart-response-test-' . bin2hex(random_bytes(6));
        $this->server = WebServer::start(['MULTIPART_RESPONSE_LOG' => $this->log]);
    }

    protected function tearDown(): void
    {
        $this->server->stop();
        if (is_file($this->log)) {
            unlink($this->log);
        }
    }

    public function testDeliversTheFirstPartWhileTheSecondOneIsStillInTheMaking(): void
    {
        $connection = $this->server->request('/slow.php');

        $beginning = $this->readUntil($connection, self::FIRST_PART);
        $firstPartArrived = microtime(true);
        $rest = (string) stream_get_contents($connection);
        $secondPartArrived = microtime(true);
        fclose($connection);

        self::assertStringEndsWith(self::FIRST_PART, $beginning);
        self::assertStringContainsString('{"part":"slow"}', $rest);
        // The second part takes 0.5 seconds to make.
        self::assertGreaterThan(0.4, $secondPartArrived - $firstPartArrived);
    }

    public function testSendsACompleteResponseWithStreamingHeaders(): void
    {
        [$headers, $body] = $this->fetch('/slow.php');

        self::assertStringContainsStringIgnoringCase("\r\nContent-Type: multipart/mixed; boundary=\"-\"; incrementalSpec=v0.2\r\n", $headers);
        self::assertStringContainsStringIgnoringCase("\r\nCache-Control: no-cache\r\n", $headers);
        self::assertStringContainsStringIgnoringCase("\r\nX-Accel-Buffering: no\r\n", $headers);

        $received = new MultipartReader($body);
        self::assertTrue($received->isComplete);
        self::assertSame(['{"part":"fast"}', '{"part":"slow"}'], array_column($received->parts, 'body'));
        self::assertStringStartsWith("\r\n---", $body, 'Buffered output was sent.');
    }

    public function testLeavesTheResponseUnclosedWhenTheSourceFails(): void
    {
        [, $body] = $this->fetch('/failure.php');

        $received = new MultipartReader($body);
        self::assertSame(['{"part":"fast"}'], array_column($received->parts, 'body'));
        self::assertFalse($received->isComplete);
    }

    public function testStopsAskingForPartsWhenTheClientDisconnects(): void
    {
        $connection = $this->server->request('/disconnect.php');
        $this->readUntil($connection, "{\"part\":1}\r\n---");
        fclose($connection);

        $log = $this->waitForLog('then returned');

        self::assertMatchesRegularExpression('/^stopped after part (\d+), then returned$/', $log);
        self::assertLessThan(50, (int) filter_var($log, FILTER_SANITIZE_NUMBER_INT));
    }

    public function testRefusesToStartInTheMiddleOfAResponse(): void
    {
        [, $body] = $this->fetch('/started.php');

        self::assertSame('The response has started. The response has already started, so its headers cannot be set anymore.', $body);
    }

    /**
     * @return array{string, string} headers and body
     */
    private function fetch(string $path): array
    {
        $connection = $this->server->request($path);
        $response = (string) stream_get_contents($connection);
        fclose($connection);

        [$headers, $body] = explode("\r\n\r\n", $response, 2) + [1 => ''];

        return [$headers . "\r\n", $body];
    }

    /**
     * @param resource $connection
     */
    private function readUntil($connection, string $end): string
    {
        $received = '';
        while (! str_contains($received, $end) && ! feof($connection)) {
            $received .= fread($connection, 1);
        }

        return $received;
    }

    private function waitForLog(string $end): string
    {
        for ($attempt = 0; $attempt < 100; ++$attempt) {
            $log = is_file($this->log) ? (string) file_get_contents($this->log) : '';
            if (str_ends_with($log, $end)) {
                return $log;
            }
            usleep(50_000);
        }

        self::fail('The script did not notice that the client disconnected.');
    }
}
