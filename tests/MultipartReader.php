<?php

declare(strict_types=1);

namespace MultipartResponse\Tests;

/**
 * Reads a multipart body the way a client does: a part counts only when the delimiter after it has arrived.
 */
final class MultipartReader
{
    /** @var list<array{headers: array<string, string>, body: string}> */
    public readonly array $parts;

    /** Whether the closing delimiter has arrived. */
    public readonly bool $isComplete;

    public function __construct(string $body, string $boundary = '-')
    {
        $segments = explode("\r\n--" . $boundary, $body);
        $end = (string) array_pop($segments);
        array_shift($segments);

        $this->parts = array_map(self::readPart(...), $segments);
        $this->isComplete = $end === "--\r\n";
    }

    /** @return array{headers: array<string, string>, body: string} */
    private static function readPart(string $segment): array
    {
        [$headerBlock, $body] = explode("\r\n\r\n", $segment, 2) + [1 => ''];

        $headers = [];
        foreach (array_filter(explode("\r\n", $headerBlock), static fn (string $line): bool => $line !== '') as $line) {
            [$name, $value] = explode(': ', $line, 2) + [1 => ''];
            $headers[$name] = $value;
        }

        return ['headers' => $headers, 'body' => $body];
    }
}
