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
