<?php

declare(strict_types=1);

namespace Jivaro;

use Jivaro\Exception\UnsupportedException;

/**
 * Finds the files that a stylesheet refers to, which must be inside the root directory.
 *
 * @internal
 */
final readonly class Files
{
    public string $root;

    public function __construct(?string $root = null)
    {
        $this->root = Path::real($root ?? (string) getcwd());
    }

    /**
     * @param string $path Path of a URL, so it can have characters encoded with "%"
     */
    public function locate(string $path, Source $from): string
    {
        $path = rawurldecode($path);
        $file = Path::real(str_starts_with($path, '/') ? $this->root.$path : ($from->directory ?? $this->root).'/'.$path);

        if (!str_starts_with($file, rtrim($this->root, '/').'/')) {
            throw new UnsupportedException(sprintf(
                '"%s", used in %s, is outside the root directory "%s"',
                $path,
                $from->name,
                $this->root,
            ));
        }

        return $file;
    }
}
