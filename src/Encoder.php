<?php

declare(strict_types=1);

namespace MultipartResponse;

use InvalidArgumentException;

/**
 * Turns parts into the chunks of a multipart/mixed body. Each chunk is meant to be sent and flushed at once.
 */
final class Encoder
{
    /** The characters that RFC 2046 allows in a boundary. */
    private const BOUNDARY = '/^[0-9A-Za-z\'()+_,.\/:=? -]{0,69}[0-9A-Za-z\'()+_,.\/:=?-]$/D';
    private const PARAMETER = '/^[0-9A-Za-z._-]+$/D';

    private readonly string $delimiter;

    /**
     * The default boundary is safe for JSON parts, because JSON never contains a raw line break.
     */
    public function __construct(public readonly string $boundary = '-')
    {
        if (preg_match(self::BOUNDARY, $boundary) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid boundary.', addcslashes($boundary, "\0..\37")));
        }

        $this->delimiter = "\r\n--" . $boundary;
    }

    /**
     * For bodies that may contain a line starting with dashes, such as plain text.
     */
    public static function withRandomBoundary(): self
    {
        return new self(bin2hex(random_bytes(16)));
    }

    /**
     * The value of the Content-Type header of the whole response.
     *
     * @param array<string, string> $parameters further parameters, for example ['incrementalSpec' => 'v0.2']
     */
    public function contentType(array $parameters = []): string
    {
        $contentType = sprintf('multipart/mixed; boundary="%s"', $this->boundary);

        foreach ($parameters as $name => $value) {
            if (preg_match(self::PARAMETER, (string) $name) !== 1 || preg_match(self::PARAMETER, $value) !== 1) {
                throw new InvalidArgumentException(sprintf('The parameter "%s" may only consist of letters, digits, ".", "_" and "-".', addcslashes((string) $name, "\0..\37")));
            }
            $contentType .= sprintf('; %s=%s', $name, $value);
        }

        return $contentType;
    }

    /**
     * Yields one chunk for each part and a last one that closes the body.
     *
     * A client can only process a part once it has seen the delimiter after it. Therefore each chunk
     * ends with a delimiter. Whether a line break and another part follow it, or the two dashes that
     * close the body, is decided when the source of the parts has answered.
     *
     * If the source throws, the exception is passed on and the body stays unclosed.
     *
     * @param iterable<Part> $parts
     *
     * @return iterable<int, string>
     */
    public function encode(iterable $parts): iterable
    {
        $opening = $this->delimiter;

        foreach ($parts as $part) {
            yield $opening . "\r\n" . $this->encodePart($part) . $this->delimiter;
            $opening = '';
        }

        yield $opening . "--\r\n";
    }

    private function encodePart(Part $part): string
    {
        // The line break that ends the headers also counts as the start of a delimiter.
        if (str_contains("\r\n" . $part->body, $this->delimiter)) {
            throw new InvalidArgumentException(sprintf('The body of a part contains the boundary "%s". Use another boundary.', $this->boundary));
        }

        $headers = '';
        foreach ($part->headers as $name => $value) {
            $headers .= $name . ': ' . $value . "\r\n";
        }

        return $headers . "\r\n" . $part->body;
    }
}
