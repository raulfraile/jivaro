<?php

declare(strict_types=1);

namespace Jivaro;

/**
 * A piece of code to process: the contents of a file, or a string.
 *
 * @internal
 */
final class Source
{
    public readonly string $code;

    private int $offset = 0;
    private int $line = 0;
    private int $column = 0;

    /**
     * @param string      $name      Shown in errors and source maps
     * @param string|null $directory Absolute directory to which relative URLs refer
     * @param string|null $path      Absolute path, if it is a file
     */
    public function __construct(
        string $code,
        public readonly string $name = 'string',
        public readonly ?string $directory = null,
        public readonly ?string $path = null,
    ) {
        $this->code = str_starts_with($code, "\u{FEFF}") ? substr($code, 3) : $code;
    }

    /**
     * @param string $name Shown in errors and source maps
     */
    public static function fromFile(string $path, string $name): self
    {
        $code = Path::read($path);
        $real = Path::real($path);

        return new self($code, $name, dirname($real), $real);
    }

    /**
     * Whether a comment of CSS or JavaScript has to be kept, usually because it is a license.
     */
    public static function isPreservedComment(string $comment): bool
    {
        return str_starts_with($comment, '/*!') || 1 === preg_match('/@(?:license|preserve)\b/', $comment);
    }

    /**
     * Line and column of an offset, both starting at 0. Columns are UTF-16 units, as source maps need.
     *
     * It remembers the last position, because most of the times offsets are requested in order.
     *
     * @return array{int, int}
     */
    public function position(int $offset): array
    {
        if ($offset < $this->offset) {
            $this->offset = $this->line = $this->column = 0;
        }

        [$this->line, $this->column] = self::advance(
            substr($this->code, $this->offset, $offset - $this->offset),
            $this->line,
            $this->column,
        );
        $this->offset = $offset;

        return [$this->line, $this->column];
    }

    /**
     * Position after some text.
     *
     * @return array{int, int}
     */
    public static function advance(string $text, int $line, int $column): array
    {
        if (strcspn($text, "\r\n") < strlen($text)) {
            // \r\n is a single line break. A \r at the end is counted when the \n arrives
            $lines = preg_split('/\r\n|\r(?!\z)|\n/', $text) ?: [$text];
            $line += count($lines) - 1;
            $text = $lines[count($lines) - 1];
            $column = count($lines) > 1 ? 0 : $column;
        }

        $length = strlen($text);

        if (preg_match('/[\x80-\xFF]/', $text)) {
            // Continuation bytes do not count, and characters of 4 bytes use two units
            $length += (int) preg_match_all('/[\xF0-\xF7]/', $text) - (int) preg_match_all('/[\x80-\xBF]/', $text);
        }

        return [$line, $column + $length];
    }
}
