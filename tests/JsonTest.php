<?php

declare(strict_types=1);

namespace Jivaro\Tests;

use Jivaro\Exception\SyntaxException;
use Jivaro\Minifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsonTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function minifyProvider(): iterable
    {
        yield 'object' => ["{\n  \"a\" : [ 1, true , null ],\r\n\t\"b\" : { }\n}\n", '{"a":[1,true,null],"b":{}}'];
        yield 'scalar' => [' "a" ', '"a"'];
        yield 'strings' => ['[ " { a : 1 } ", "\\" , \\\\", "\\u00F1 ñ" ]', '[" { a : 1 } ","\\" , \\\\","\\u00F1 ñ"]'];
        yield 'numbers' => ['[ 12345678901234567890, 1.0, -0, 1E+2 ]', '[12345678901234567890,1.0,-0,1E+2]'];
        yield 'repeated keys' => ['{ "a": 1, "a": 2 }', '{"a":1,"a":2}'];
        yield 'BOM' => ["\u{FEFF}[ ]", '[]'];
    }

    #[DataProvider('minifyProvider')]
    public function testMinify(string $json, string $expected): void
    {
        self::assertSame($expected, Minifier::json($json));
        self::assertSame($expected, Minifier::json($expected));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errorProvider(): iterable
    {
        yield 'empty' => ['', 'Unexpected end in string, line 1'];
        yield 'not closed' => ["{\n\"a\": [1", 'Unexpected end in string, line 2'];
        yield 'comma at the end' => ["[\n1,\n]", 'Unexpected "]" in string, line 3'];
        yield 'comma at the end of an object' => ['{"a": 1,}', 'Unexpected "}"'];
        yield 'missing colon' => ['{"a" 1}', 'Unexpected "1"'];
        yield 'missing comma' => ['[1 2]', 'Unexpected "2"'];
        yield 'wrong end' => ['[1}', 'Unexpected "}"'];
        yield 'key that is not a string' => ['{a: 1}', 'Unexpected "a"'];
        yield 'comment' => ['[1] // a', 'Unexpected "/"'];
        yield 'two values' => ['{} {}', 'Unexpected "{"'];
        yield 'number with zeros' => ['01', 'Unexpected "1"'];
        yield 'line break in a string' => ["\"a\nb\"", 'Unexpected """'];
        yield 'Unicode' => ['[ñ]', 'Unexpected "ñ"'];
        yield 'invalid UTF-8' => ["[\xE9]", 'Unexpected "\\xE9"'];
    }

    #[DataProvider('errorProvider')]
    public function testErrors(string $json, string $message): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage($message);

        Minifier::json($json);
    }
}
