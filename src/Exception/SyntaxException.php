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
    public static function at(string $message, Source $source, int $offset): self
    {
        return new self($message, $source->name, $source->position($offset)[0] + 1);
    }
}
