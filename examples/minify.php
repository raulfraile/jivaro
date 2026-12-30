<?php

declare(strict_types=1);

use Jivaro\Minifier;

require_once __DIR__.'/../vendor/autoload.php';

echo Minifier::css((string) file_get_contents(__DIR__.'/files/test1.css')).PHP_EOL.PHP_EOL;

echo Minifier::js(<<<'JS'
    // Semicolons are optional
    const add = (a, b) => a + b
    const half = (a) => a / 2

    console.log(`Result: ${ half( add(1, 2) ) }`)
    JS).PHP_EOL.PHP_EOL;

echo Minifier::html(<<<'HTML'
    <!DOCTYPE html>
    <html>
        <head>
            <title>Example</title>
            <style>
                body { margin: 0; }
            </style>
        </head>
        <body>
            <!-- Not needed -->
            <p>Hello,   <b>world</b></p>
        </body>
    </html>
    HTML).PHP_EOL;
