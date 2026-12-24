<?php

declare(strict_types=1);

namespace Jivaro\Js;

/**
 * @internal
 */
final readonly class Script
{
    /**
     * @param list<Token> $tokens
     */
    public function __construct(public array $tokens, public bool $isModule) {}

    /**
     * Whether something added after the code would be part of its last statement.
     */
    public function needsSemicolon(): bool
    {
        $last = array_find(array_reverse($this->tokens), static fn(Token $token): bool => !$token->isBlank());

        return null !== $last && TokenType::Hashbang !== $last->type && !$last->is(';');
    }
}
