<?php

declare(strict_types=1);

namespace MultipartResponse;

use InvalidArgumentException;
use JsonException;

/**
 * One part of a multipart response: its own headers and a body.
 */
final class Part
{
    private const HEADER_NAME = '/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/D';
    private const CONTROL_CHARACTER = '/[\x00-\x08\x0A-\x1F\x7F]/';

    /** @var array<string, string> */
    public readonly array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $body,
        array $headers = [],
    ) {
        foreach ($headers as $name => $value) {
            self::assertValidHeader((string) $name, $value);
        }

        $this->headers = $headers;
    }

    /**
     * @param array<string, string> $headers additional headers, for example Content-ID
     *
     * @throws JsonException if the data cannot be encoded
     */
    public static function json(mixed $data, array $headers = []): self
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return new self($json, ['Content-Type' => 'application/json; charset=utf-8'] + $headers);
    }

    /**
     * A line break in a name or value would let the caller's data add headers or end the header block.
     */
    private static function assertValidHeader(string $name, string $value): void
    {
        if (preg_match(self::HEADER_NAME, $name) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid header name.', addcslashes($name, "\0..\37")));
        }

        if (preg_match(self::CONTROL_CHARACTER, $value) === 1) {
            throw new InvalidArgumentException(sprintf('The value of the header "%s" contains a control character.', $name));
        }
    }
}
