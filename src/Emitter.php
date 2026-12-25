<?php

declare(strict_types=1);

namespace MultipartResponse;

use LogicException;

/**
 * Sends a multipart response with plain PHP, one part at a time.
 */
final class Emitter
{
    /**
     * @param array<string, string> $contentTypeParameters see Encoder::contentType()
     */
    public function __construct(
        private readonly Encoder $encoder = new Encoder(),
        private readonly array $contentTypeParameters = [],
    ) {}

    /**
     * Returns when all parts are sent or the client has disconnected.
     *
     * @param iterable<Part> $parts
     */
    public function emit(iterable $parts): void
    {
        if (headers_sent()) {
            throw new LogicException('The response has already started, so its headers cannot be set anymore.');
        }

        header('Content-Type: ' . $this->encoder->contentType($this->contentTypeParameters));
        header('Cache-Control: no-cache');
        // Tells nginx to pass each part on at once instead of collecting the response.
        header('X-Accel-Buffering: no');

        $this->endOutputBuffers();

        // Without this, PHP ends the script in the middle of a write to a closed connection.
        // The loop below stops in an orderly way instead, so that the source of the parts can clean up.
        $ignoredBefore = ignore_user_abort(true);

        try {
            foreach ($this->encoder->encode($parts) as $chunk) {
                echo $chunk;
                flush();

                if (connection_aborted() !== 0) {
                    return;
                }
            }
        } finally {
            ignore_user_abort($ignoredBefore !== 0);
        }
    }

    /**
     * Output buffers would hold the parts back. What they contain so far does not belong to the response.
     */
    private function endOutputBuffers(): void
    {
        while (ob_get_level() > 0 && ob_end_clean()) {
            continue;
        }
    }
}
