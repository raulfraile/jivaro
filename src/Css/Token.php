<?php

declare(strict_types=1);

namespace Jivaro\Css;

/**
 * @internal
 */
final readonly class Token
{
    public function __construct(public TokenType $type, public string $text) {}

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

    public function opens(): bool
    {
        return TokenType::Function === $this->type || $this->is('(', '[', '{');
    }

    public function closes(): bool
    {
        return $this->is(')', ']', '}');
    }
}
