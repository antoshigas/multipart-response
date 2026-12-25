<?php

declare(strict_types=1);

use MultipartResponse\Emitter;
use MultipartResponse\Part;

require __DIR__ . '/../../vendor/autoload.php';

// Output that the application has buffered before must not reach the client.
ob_start();
echo 'buffered';

(new Emitter(contentTypeParameters: ['incrementalSpec' => 'v0.2']))->emit((static function (): Generator {
    yield Part::json(['part' => 'fast']);

    usleep(500_000);

    yield Part::json(['part' => 'slow']);
})());
