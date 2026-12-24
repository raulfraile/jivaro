<?php

declare(strict_types=1);

namespace Jivaro\Exception;

use Jivaro\Source;

/**
 * The code is not valid.
 */
final class SyntaxException extends \RuntimeException implements JivaroException
{
    public function __construct(string $message, public readonly string $sourceName, public readonly int $sourceLine)
    {
        parent::__construct(sprintf('%s in %s, line %d', $message, $sourceName, $sourceLine));
    }

    /**
     * @internal
     */
    public static function unexpected(Source $source, int $offset): self
    {
        $pattern = '/\G(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF4][\x80-\xBF]{3})/';
        $character = 1 === preg_match($pattern, $source->code, $match, 0, $offset)
            ? $match[0]
            : sprintf('\x%02X', ord($source->code[$offset]));

        return self::at(sprintf('Unexpected "%s"', $character), $source, $offset);
    }

    /**
     * @internal
     */
    public static function at(string $message, Source $source, int $offset): self
    {
        return new self($message, $source->name, $source->position($offset)[0] + 1);
    }
}
