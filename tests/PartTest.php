<?php

declare(strict_types=1);

namespace MultipartResponse\Tests;

use InvalidArgumentException;
use JsonException;
use MultipartResponse\Part;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PartTest extends TestCase
{
    public function testKeepsBodyAndHeaders(): void
    {
        $part = new Part('<p>Hello</p>', ['Content-Type' => 'text/html']);

        self::assertSame('<p>Hello</p>', $part->body);
        self::assertSame(['Content-Type' => 'text/html'], $part->headers);
    }

    public function testEncodesJsonWithoutEscapingSlashesAndUnicode(): void
    {
        $part = Part::json(['url' => 'https://example.com/ä']);

        self::assertSame('{"url":"https://example.com/ä"}', $part->body);
        self::assertSame(['Content-Type' => 'application/json; charset=utf-8'], $part->headers);
    }

    public function testAddsHeadersToAJsonPart(): void
    {
        $part = Part::json([], ['Content-ID' => '<1>']);

        self::assertSame(['Content-Type' => 'application/json; charset=utf-8', 'Content-ID' => '<1>'], $part->headers);
    }

    public function testEscapesLineBreaksInJson(): void
    {
        $part = Part::json(['text' => "first\r\n---\r\nsecond"]);

        self::assertStringNotContainsString("\r\n", $part->body);
    }

    public function testReportsDataThatIsNotValidJson(): void
    {
        $this->expectException(JsonException::class);

        Part::json(['text' => "\xFF"]);
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('injectedHeaders')]
    public function testRejectsHeadersThatWouldAddLines(array $headers): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Part('', $headers);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function injectedHeaders(): iterable
    {
        yield 'line break in value' => [['Content-ID' => "1\r\nSet-Cookie: a=b"]];
        yield 'line feed in value' => [['Content-ID' => "1\nSet-Cookie: a=b"]];
        yield 'null byte in value' => [['Content-ID' => "1\0"]];
        yield 'line break in name' => [["Content-ID: 1\r\nSet-Cookie" => 'a=b']];
        yield 'line feed at end of name' => [["Content-ID\n" => '1']];
        yield 'colon in name' => [['Content-ID: 1' => '2']];
        yield 'space in name' => [['Content ID' => '1']];
        yield 'empty name' => [['' => '1']];
    }
}
