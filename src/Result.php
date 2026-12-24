<?php

declare(strict_types=1);

namespace Jivaro;

use Jivaro\Exception\WriteException;

/**
 * Generated code.
 */
final readonly class Result implements \Stringable
{
    public string $code;

    public SourceMap $sourceMap;

    /**
     * @internal
     *
     * @param \Closure(?string): Output $generate Receives the directory of the file, as relative URLs depend on it
     */
    public function __construct(private \Closure $generate, private string $comment)
    {
        $output = $generate(null);
        $this->code = $output->code;
        $this->sourceMap = $output->sourceMap();
    }

    /**
     * Saves the code in a file, adapting relative URLs to its directory.
     *
     * @param bool $sourceMap Whether to save the source map too, in a file with the extension ".map"
     *
     * @throws WriteException
     */
    public function save(string $path, bool $sourceMap = false): void
    {
        $output = ($this->generate)(Path::directory($path));
        $code = $output->code;

        if ($sourceMap) {
            self::write($path.'.map', $output->sourceMap()->toJson($path));
            $code .= "\n".sprintf($this->comment, rawurlencode(basename($path)).'.map');
        }

        self::write($path, $code);
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->code;
    }

    private static function write(string $path, string $contents): void
    {
        if (false === @file_put_contents($path, $contents)) {
            throw new WriteException(sprintf('The file "%s" can\'t be written', $path));
        }
    }
}
