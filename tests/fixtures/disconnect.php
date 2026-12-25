<?php

declare(strict_types=1);

use MultipartResponse\Emitter;
use MultipartResponse\Part;

require __DIR__ . '/../../vendor/autoload.php';

$log = (string) getenv('MULTIPART_RESPONSE_LOG');

(new Emitter())->emit((static function () use ($log): Generator {
    $number = 0;

    try {
        while ($number < 50) {
            yield Part::json(['part' => ++$number]);

            usleep(50_000);
        }
    } finally {
        file_put_contents($log, sprintf('stopped after part %d', $number));
    }
})());

file_put_contents($log, ', then returned', FILE_APPEND);
