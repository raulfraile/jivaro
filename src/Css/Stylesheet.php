<?php

declare(strict_types=1);

namespace Jivaro\Css;

/**
 * Tokens separated in two parts, because all the imports must be at the beginning.
 *
 * @internal
 */
final readonly class Stylesheet
{
    /**
     * @param list<Token> $head         Imports, and the statements that must be before them
     * @param list<Token> $body
     * @param bool        $hasNamespace Whether it has @namespace, which affects everything after it
     */
    public function __construct(
        public array $head,
        public array $body,
        public ?Token $charset = null,
        public bool $hasNamespace = false,
    ) {}
}
