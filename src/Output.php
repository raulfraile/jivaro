<?php

declare(strict_types=1);

namespace Jivaro;

/**
 * Buffer for the generated code, which optionally records where each part comes from.
 *
 * @internal
 */
final class Output
{
    private const string BASE64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

    public private(set) string $code = '';

    private string $mappings = '';

    /** @var array<int, int> Index of each source, by object id */
    private array $indexes = [];

    /** @var list<Source> */
    private array $sources = [];

    private int $line = 0;
    private int $column = 0;
    private int $mappedLine = 0;

    /** @var array{int, int, int, int} Generated column, source, line and column of the previous mapping */
    private array $previous = [0, 0, 0, 0];

    public function __construct(private readonly bool $withMap = false) {}

    public function write(string $text, ?Source $source = null, int $offset = 0): void
    {
        $this->code .= $text;

        if (!$this->withMap || '' === $text) {
            return;
        }

        if (null !== $source) {
            $this->map($source, $offset);
        }

        [$this->line, $this->column] = Source::advance($text, $this->line, $this->column);
    }

    public function writeToken(Css\Token|Js\Token $token): void
    {
        $this->write($token->text, $token->source, $token->offset);
    }

    /**
     * Writes the tokens as they are.
     *
     * @param list<Css\Token>|list<Js\Token> $tokens
     */
    public function writeTokens(array $tokens): void
    {
        foreach ($tokens as $token) {
            $this->writeToken($token);
        }
    }

    public function sourceMap(): SourceMap
    {
        return new SourceMap($this->sources, $this->mappings);
    }

    private function map(Source $source, int $offset): void
    {
        while ($this->mappedLine < $this->line) {
            $this->mappings .= ';';
            $this->previous[0] = 0;
            ++$this->mappedLine;
        }

        $id = spl_object_id($source);

        if (!isset($this->indexes[$id])) {
            $this->indexes[$id] = count($this->sources);
            $this->sources[] = $source;
        }

        [$line, $column] = $source->position($offset);
        $current = [$this->column, $this->indexes[$id], $line, $column];

        $this->mappings .= '' === $this->mappings || str_ends_with($this->mappings, ';') ? '' : ',';

        foreach ($current as $i => $value) {
            $this->mappings .= self::vlq($value - $this->previous[$i]);
        }

        $this->previous = $current;
    }

    private static function vlq(int $value): string
    {
        $value = $value < 0 ? (-$value << 1) | 1 : $value << 1;
        $encoded = '';

        do {
            $digit = $value & 31;
            $value >>= 5;
            $encoded .= self::BASE64[$value > 0 ? $digit | 32 : $digit];
        } while ($value > 0);

        return $encoded;
    }
}
