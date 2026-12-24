<?php

declare(strict_types=1);

namespace Jivaro\Exception;

/**
 * The code is not valid.
 */
final class SyntaxException extends \RuntimeException implements JivaroException
{
    public function __construct(string $message, public readonly int $sourceLine)
    {
        parent::__construct(sprintf('%s on line %d', $message, $sourceLine));
    }

    /**
     * @internal
     */
    public static function unexpected(string $code, int $offset): self
    {
        $pattern = '/\G(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3})/';
        $character = 1 === preg_match($pattern, $code, $match, 0, $offset)
            ? $match[0]
            : sprintf('\x%02X', ord($code[$offset]));

        return self::at(sprintf('Unexpected "%s"', $character), $code, $offset);
    }

    /**
     * @internal
     */
    public static function at(string $message, string $code, int $offset): self
    {
        return new self($message, 1 + (int) preg_match_all('/\r\n?|\n/', substr($code, 0, $offset)));
    }
}
