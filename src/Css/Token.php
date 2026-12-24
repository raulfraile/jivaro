<?php

declare(strict_types=1);

namespace Jivaro\Css;

use Jivaro\Source;

/**
 * @internal
 */
final readonly class Token
{
    public function __construct(
        public TokenType $type,
        public string $text,
        public Source $source,
        public int $offset,
    ) {}

    /**
     * New token with other text, but the same origin.
     */
    public function with(string $text, ?TokenType $type = null): self
    {
        return new self($type ?? $this->type, $text, $this->source, $this->offset);
    }

    /**
     * Whether it is one of these characters.
     */
    public function is(string ...$characters): bool
    {
        return TokenType::Delimiter === $this->type && in_array($this->text, $characters, true);
    }

    public function isBlank(): bool
    {
        return TokenType::Whitespace === $this->type || TokenType::Comment === $this->type;
    }

    /**
     * Change in the number of open parentheses, brackets and braces.
     */
    public function depthChange(): int
    {
        return $this->opens() ? 1 : ($this->closes() ? -1 : 0);
    }

    /**
     * Text of a string without quotes, or address of a url() without them. It can have escape sequences.
     */
    public function contents(): string
    {
        if (TokenType::String === $this->type) {
            return substr($this->text, 1, -1);
        }

        $url = ltrim(substr($this->text, 4, -1), " \t\r\n\f");

        // The space after an escape sequence is part of it
        return (string) preg_replace('/(\\\\[0-9a-f]{1,6}[ \t\r\n\f])?[ \t\r\n\f]*$/iD', '$1', $url);
    }

    public function opens(): bool
    {
        return TokenType::Function === $this->type || $this->is('(', '[', '{');
    }

    public function closes(): bool
    {
        return $this->is(')', ']', '}');
    }

    /**
     * Whether it is an at-keyword or a function with this name, in lowercase and without "@" nor "(".
     */
    public function isNamed(string ...$names): bool
    {
        return match ($this->type) {
            TokenType::AtKeyword => in_array(strtolower(substr($this->text, 1)), $names, true),
            TokenType::Function => in_array(strtolower(substr($this->text, 0, -1)), $names, true),
            default => false,
        };
    }
}
