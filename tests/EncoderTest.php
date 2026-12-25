<?php

declare(strict_types=1);

namespace MultipartResponse\Tests;

use Generator;
use InvalidArgumentException;
use MultipartResponse\Encoder;
use MultipartResponse\Part;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EncoderTest extends TestCase
{
    public function testYieldsOneChunkForEachPartAndOneThatClosesTheBody(): void
    {
        $chunks = $this->encode(new Encoder(), [Part::json(['a' => 1]), Part::json(['b' => 2])]);

        self::assertSame([
            "\r\n---\r\nContent-Type: application/json; charset=utf-8\r\n\r\n{\"a\":1}\r\n---",
            "\r\nContent-Type: application/json; charset=utf-8\r\n\r\n{\"b\":2}\r\n---",
            "--\r\n",
        ], $chunks);
    }

    public function testEveryChunkLetsTheClientReadAllPartsSentSoFar(): void
    {
        $sent = '';
        $visibleParts = [];

        foreach ((new Encoder())->encode([Part::json(1), Part::json(2), Part::json(3)]) as $chunk) {
            $sent .= $chunk;
            $visibleParts[] = count((new MultipartReader($sent))->parts);
        }

        self::assertSame([1, 2, 3, 3], $visibleParts);
        self::assertTrue((new MultipartReader($sent))->isComplete);
    }

    public function testDoesNotAskForTheNextPartBeforeTheCurrentOneIsHandedOver(): void
    {
        $asked = 0;
        $parts = (static function () use (&$asked): Generator {
            ++$asked;
            yield Part::json(1);
            ++$asked;
            yield Part::json(2);
        })();

        foreach ((new Encoder())->encode($parts) as $chunk) {
            self::assertSame(1, $asked);
            break;
        }
    }

    public function testClosesABodyWithoutParts(): void
    {
        self::assertSame(["\r\n-----\r\n"], $this->encode(new Encoder(), []));
    }

    public function testWritesCustomHeadersAndBodies(): void
    {
        $part = new Part('<p>Hello</p>', ['Content-Type' => 'text/html', 'Content-ID' => '<greeting>']);

        $body = implode('', $this->encode(new Encoder('frontier'), [$part]));

        self::assertSame(
            "\r\n--frontier\r\nContent-Type: text/html\r\nContent-ID: <greeting>\r\n\r\n<p>Hello</p>\r\n--frontier--\r\n",
            $body,
        );
    }

    public function testWritesAPartWithoutHeaders(): void
    {
        $body = implode('', $this->encode(new Encoder('frontier'), [new Part('plain')]));

        self::assertSame("\r\n--frontier\r\n\r\nplain\r\n--frontier--\r\n", $body);
        self::assertSame([['headers' => [], 'body' => 'plain']], (new MultipartReader($body, 'frontier'))->parts);
    }

    public function testPassesOnAnExceptionOfTheSourceAndLeavesTheBodyUnclosed(): void
    {
        $parts = (static function (): Generator {
            yield Part::json(['fast' => true]);

            throw new RuntimeException('The slow data is not available.');
        })();

        $sent = '';
        try {
            foreach ((new Encoder())->encode($parts) as $chunk) {
                $sent .= $chunk;
            }
            self::fail('The exception was swallowed.');
        } catch (RuntimeException $exception) {
            self::assertSame('The slow data is not available.', $exception->getMessage());
        }

        $received = new MultipartReader($sent);
        self::assertSame('{"fast":true}', $received->parts[0]['body']);
        self::assertFalse($received->isComplete);
    }

    #[DataProvider('bodiesWithTheBoundary')]
    public function testRejectsABodyThatContainsTheBoundary(string $body): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('contains the boundary');

        $this->encode(new Encoder(), [new Part($body)]);
    }

    /** @return iterable<string, array{string}> */
    public static function bodiesWithTheBoundary(): iterable
    {
        yield 'inside the body' => ["title\r\n---\r\ntext"];
        yield 'at the start of the body' => ['--- title'];
    }

    public function testAcceptsDashesThatDoNotStartALine(): void
    {
        $body = implode('', $this->encode(new Encoder(), [new Part("a --- b\n--- c")]));

        self::assertSame("a --- b\n--- c", (new MultipartReader($body))->parts[0]['body']);
    }

    public function testARandomBoundaryIsDifferentEachTime(): void
    {
        $first = Encoder::withRandomBoundary();
        $second = Encoder::withRandomBoundary();

        self::assertNotSame($first->boundary, $second->boundary);
        self::assertSame(sprintf('multipart/mixed; boundary="%s"', $first->boundary), $first->contentType());
    }

    #[DataProvider('invalidBoundaries')]
    public function testRejectsInvalidBoundaries(string $boundary): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Encoder($boundary);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidBoundaries(): iterable
    {
        yield 'empty' => [''];
        yield 'quote' => ['a"b'];
        yield 'line break' => ["a\r\nb"];
        yield 'line feed at the end' => ["a\n"];
        yield 'space at the end' => ['a '];
        yield 'longer than 70 characters' => [str_repeat('a', 71)];
    }

    public function testDescribesTheResponseInTheContentType(): void
    {
        $encoder = new Encoder();

        self::assertSame('multipart/mixed; boundary="-"', $encoder->contentType());
        self::assertSame(
            'multipart/mixed; boundary="-"; incrementalSpec=v0.2',
            $encoder->contentType(['incrementalSpec' => 'v0.2']),
        );
    }

    /**
     * @param array<string, string> $parameters
     */
    #[DataProvider('injectedParameters')]
    public function testRejectsParametersThatWouldChangeTheHeader(array $parameters): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Encoder())->contentType($parameters);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function injectedParameters(): iterable
    {
        yield 'line break in value' => [['a' => "b\r\nSet-Cookie: c=d"]];
        yield 'semicolon in value' => [['a' => 'b; boundary=x']];
        yield 'space in name' => [['a b' => 'c']];
        yield 'empty value' => [['a' => '']];
    }

    /**
     * @param iterable<Part> $parts
     *
     * @return list<string>
     */
    private function encode(Encoder $encoder, iterable $parts): array
    {
        $chunks = [];
        foreach ($encoder->encode($parts) as $chunk) {
            $chunks[] = $chunk;
        }

        return $chunks;
    }
}
