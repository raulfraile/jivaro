<?php

declare(strict_types=1);

namespace Jivaro\Js;

use Jivaro\Source;

/**
 * @internal
 */
final readonly class Token
{
    /**
     * @param bool $endsStatement Whether it closes a block, or the head of a statement such as "if (x)", so a semicolon
     *                            is never inserted after it
     */
    public function __construct(
        public TokenType $type,
        public string $text,
        public Source $source,
        public int $offset,
        public bool $endsStatement = false,
    ) {}

    public function is(string ...$characters): bool
    {
        return TokenType::Punctuator === $this->type && in_array($this->text, $characters, true);
    }

    public function isName(string ...$names): bool
    {
        return TokenType::Name === $this->type && in_array($this->text, $names, true);
    }

    public function isBlank(): bool
    {
        return in_array($this->type, [TokenType::Whitespace, TokenType::Comment, TokenType::HtmlComment], true);
    }
}
