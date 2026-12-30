<?php

declare(strict_types=1);

namespace Jivaro\Css;

/**
 * Part of the code being printed, as optional spaces depend on it.
 *
 * @internal
 */
enum Context
{
    case AtRule;
    case Selector;
    case Declaration;
}
