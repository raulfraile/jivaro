<?php

declare(strict_types=1);

namespace Jivaro\Js;

/**
 * Open parenthesis, bracket, brace or template substitution.
 *
 * @internal
 */
final class Scope
{
    /** Number of "?" waiting for its ":" */
    public int $conditionals = 0;

    /** Whether there is a class waiting for its body, and it is an expression. Null if there is not any */
    public ?bool $classIsExpression = null;

    /** Whether "yield" is an operator, because of this scope or the ones that contain it */
    public bool $isInGenerator = false;

    /**
     * @param string $closing         Character that closes it
     * @param bool   $isBlock         Whether it contains statements
     * @param bool   $endsStatement   Whether a statement, or its head, ends when it is closed
     * @param bool   $endsExpression  Whether what follows it can only be an operator, so "/" is a division
     * @param bool   $isExpressionFunction Whether they are the parameters of a function expression
     */
    public function __construct(
        public readonly string $closing,
        public readonly bool $isBlock = false,
        public readonly bool $endsStatement = false,
        public readonly bool $endsExpression = true,
        public readonly bool $isExpressionFunction = false,
        public readonly bool $isGenerator = false,
    ) {}
}
