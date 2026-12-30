<?php

declare(strict_types=1);

namespace Jivaro\Exception;

/**
 * The code is valid, but Jivaro can't process it without changing its behaviour.
 */
final class UnsupportedException extends \RuntimeException implements JivaroException {}
