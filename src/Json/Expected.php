<?php

declare(strict_types=1);

namespace Jivaro\Json;

/**
 * What can be found next.
 *
 * @internal
 */
enum Expected
{
    case Value;
    case ValueOrEnd;
    case Key;
    case KeyOrEnd;
    case Colon;
    case CommaOrEnd;
}
