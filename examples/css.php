<?php

declare(strict_types=1);

use Jivaro\Bundle;

require_once __DIR__.'/../vendor/autoload.php';

echo Bundle::css(root: __DIR__)
    ->withFile(__DIR__.'/files/test1.css')
    ->withFile(__DIR__.'/files/test2.css')
    ->withString('a { background: #cccccc url("files/dot.gif") }')
    ->withEmbeddedFiles()
    ->minify().PHP_EOL;
