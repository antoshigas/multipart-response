<?php

declare(strict_types=1);

use MultipartResponse\Emitter;
use MultipartResponse\Part;

require __DIR__ . '/../../vendor/autoload.php';

echo 'The response has started. ';
flush();

try {
    (new Emitter())->emit([Part::json(['part' => 'fast'])]);
} catch (LogicException $exception) {
    echo $exception->getMessage();
}
