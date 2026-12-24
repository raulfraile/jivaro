<?php

declare(strict_types=1);

namespace Jivaro\Exception;

/**
 * A file does not exist or can't be read.
 */
final class FileNotFoundException extends \RuntimeException implements JivaroException {}
