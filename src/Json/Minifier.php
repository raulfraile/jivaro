<?php

declare(strict_types=1);

namespace Jivaro\Json;

use Jivaro\Exception\SyntaxException;
use Jivaro\Source;

/**
 * Removes the spaces of JSON. It does not decode the values, as that would change large numbers and repeated keys.
 *
 * @internal
 */
final class Minifier
{
    private const string TOKEN = '~\G[ \t\r\n]*+([{}\[\],:]|"(?:[^"\\\\\x00-\x1F]++|\\\\(?:["\\\\/bfnrt]|u[0-9a-fA-F]{4}))*+"|-?(?:0|[1-9][0-9]*+)(?:\.[0-9]++)?(?:[eE][+\-]?[0-9]++)?|true|false|null)?~';

    public static function minify(Source $source): string
    {
        $output = '';
        $offset = 0;
        /** @var list<string> $open "{" and "[" without end */
        $open = [];
        $expected = Expected::Value;

        while (1 === preg_match(self::TOKEN, $source->code, $match, 0, $offset) && isset($match[1])) {
            $token = $match[1];
            $container = $open[count($open) - 1] ?? null;

            $next = match (true) {
                in_array($token, ['{', '['], true) => match ($expected) {
                    Expected::Value, Expected::ValueOrEnd => '{' === $token ? Expected::KeyOrEnd : Expected::ValueOrEnd,
                    default => null,
                },
                '}' === $token => '{' === $container && in_array($expected, [Expected::KeyOrEnd, Expected::CommaOrEnd], true)
                    ? Expected::CommaOrEnd : null,
                ']' === $token => '[' === $container && in_array($expected, [Expected::ValueOrEnd, Expected::CommaOrEnd], true)
                    ? Expected::CommaOrEnd : null,
                ',' === $token => null !== $container && Expected::CommaOrEnd === $expected
                    ? ('{' === $container ? Expected::Key : Expected::Value) : null,
                ':' === $token => Expected::Colon === $expected ? Expected::Value : null,
                in_array($expected, [Expected::Key, Expected::KeyOrEnd], true) => '"' === $token[0] ? Expected::Colon : null,
                default => in_array($expected, [Expected::Value, Expected::ValueOrEnd], true) ? Expected::CommaOrEnd : null,
            };

            if (null === $next) {
                break;
            }

            if (in_array($token, ['{', '['], true)) {
                $open[] = $token;
            } elseif (in_array($token, ['}', ']'], true)) {
                array_pop($open);
            }

            $expected = $next;
            $output .= $token;
            $offset += strlen($match[0]);
        }

        $offset += strspn($source->code, " \t\r\n", $offset);

        if ($offset < strlen($source->code)) {
            throw SyntaxException::unexpected($source, $offset);
        }

        if ([] !== $open || Expected::CommaOrEnd !== $expected) {
            throw SyntaxException::at('Unexpected end', $source, $offset);
        }

        return $output;
    }
}
