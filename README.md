# Multipart Response

[![Tests](https://github.com/antoshigas/multipart-response/actions/workflows/tests.yml/badge.svg)](https://github.com/antoshigas/multipart-response/actions/workflows/tests.yml)

Sends one HTTP response in several parts, so that slow data does not hold back fast data.

```php
use MultipartResponse\Emitter;
use MultipartResponse\Part;

(new Emitter())->emit((function () {
    yield Part::json(['product' => loadProduct()]);        // sent at once

    yield Part::json(['reviews' => loadReviewsSlowly()]);  // sent when it is ready
})());
```

The client receives a `multipart/mixed` response and can show the product while the reviews are still loading.

## Why

A page often needs data that is fast to load together with data that is slow.
With one JSON response the client waits for the slowest piece. With several requests it pays for several round trips.

A multipart response is one request with one response, but the response arrives in pieces.
This is the transport that GraphQL uses for incremental delivery (`@defer`), and it works for any other data too.
The package has no GraphQL dependency and no other runtime dependency.

## Installation

The package is not on Packagist yet. Install it from GitHub:

```bash
composer config repositories.multipart-response vcs https://github.com/antoshigas/multipart-response
composer require antoshigas/multipart-response
```

It needs PHP 8.1 or later.

## Usage

### Parts

```php
use MultipartResponse\Part;

Part::json(['hello' => 'world']);
Part::json($data, ['Content-ID' => '<reviews>']);
new Part('<p>Hello</p>', ['Content-Type' => 'text/html; charset=utf-8']);
```

Header names and values are checked. A line break in one of them throws an `InvalidArgumentException`, so data from outside cannot add headers.

### Plain PHP

`Emitter` takes any iterable of parts. With a generator, each part is sent before the next one is computed.

```php
use MultipartResponse\Emitter;
use MultipartResponse\Encoder;

$emitter = new Emitter(new Encoder(), ['incrementalSpec' => 'v0.2']);
$emitter->emit($parts);
```

The emitter

- sends `Content-Type: multipart/mixed; boundary="-"` with the given parameters, `Cache-Control: no-cache` and `X-Accel-Buffering: no`,
- ends all PHP output buffers and discards what they contain,
- flushes after every part,
- stops asking for parts when the client disconnects. `finally` blocks in your generator run, and `emit()` returns.

It throws a `LogicException` if the response has already started.

### Laravel and Symfony

Use the encoder inside a `StreamedResponse`. It yields one string for each part, and each of them has to be flushed.

```php
use MultipartResponse\Encoder;
use Symfony\Component\HttpFoundation\StreamedResponse;

$encoder = new Encoder();

return new StreamedResponse(function () use ($encoder, $parts): void {
    foreach ($encoder->encode($parts) as $chunk) {
        echo $chunk;
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
}, 200, [
    'Content-Type' => $encoder->contentType(),
    'Cache-Control' => 'no-cache',
    'X-Accel-Buffering' => 'no',
]);
```

In Laravel, `response()->stream()` takes the same three arguments.

### GraphQL incremental delivery

The package only transports the payloads. Your GraphQL server creates them.

```php
$emitter = new Emitter(contentTypeParameters: ['incrementalSpec' => 'v0.2']);

$emitter->emit((function () use ($result) {
    yield Part::json(['data' => $result->initialData, 'hasNext' => true]);

    foreach ($result->deferred as $payload) {
        yield Part::json($payload);
    }
})());
```

## The boundary

The default boundary is `-`, as in GraphQL incremental delivery.
It is always safe for JSON parts, because JSON contains no raw line breaks.

Other bodies must not contain a line that starts with `--` followed by the boundary.
The encoder checks this and throws an `InvalidArgumentException` instead of sending a body that the client would split in the wrong place.
For such content use a random boundary:

```php
$encoder = Encoder::withRandomBoundary();
```

## What is sent

A client knows that a part is complete only when it sees the delimiter after it.
Therefore every part is sent together with the delimiter that ends it:

```
first chunk     \r\n---\r\nContent-Type: application/json; charset=utf-8\r\n\r\n{"part":1}\r\n---
second chunk    \r\nContent-Type: application/json; charset=utf-8\r\n\r\n{"part":2}\r\n---
last chunk      --\r\n
```

After a part, the encoder does not yet know if another one follows, because asking the generator would mean waiting for the slow data.
So it sends only the part of the delimiter that is the same in both cases.
The line break before the next part, or the two dashes that close the body, follow later.

## Errors

If your generator throws after the first part was sent, the status code and the earlier parts cannot be taken back.
The package does not hide this: the exception is passed on to your error handler, and the closing delimiter is not sent.

A client must therefore treat a response that ends without `-----` (with the default boundary) as incomplete.
The HTTP layer alone does not show the problem: behind nginx and PHP-FPM such a response ends like a successful one.
Turn `display_errors` off, as usual in production, or PHP writes the error message into the body.

To report an error to the client, catch it in the generator and send it as a part:

```php
$parts = (function () {
    yield Part::json(['product' => loadProduct()]);

    try {
        yield Part::json(['reviews' => loadReviewsSlowly()]);
    } catch (Throwable $exception) {
        yield Part::json(['errors' => [['message' => 'The reviews are not available.']]]);
    }
})();
```

## nginx and PHP-FPM

No change to the nginx configuration is needed. The `X-Accel-Buffering: no` header turns off the buffering of nginx for this response.
Without the header, or without the flush after each part, the whole response arrives at once.

Other proxies, load balancers and CDNs in front of the application may buffer the response as well. This package cannot change that.

## Development

```bash
composer install
composer test
composer analyse
```

The tests start the web server that is built into PHP and measure that the first part arrives while the second one is still being computed.

## License

[MIT](LICENSE)
