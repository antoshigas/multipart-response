<?php

declare(strict_types=1);

use MultipartResponse\Emitter;
use MultipartResponse\Part;

require __DIR__ . '/../../vendor/autoload.php';

(new Emitter())->emit((static function (): Generator {
    yield Part::json(['part' => 'fast']);

    throw new RuntimeException('The slow data is not available.');
})());
