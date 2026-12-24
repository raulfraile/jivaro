<?php

declare(strict_types=1);

namespace Jivaro;

use Jivaro\Exception\FileNotFoundException;
use Jivaro\Exception\WriteException;

/**
 * Operations with paths. All of them return "/" as separator.
 *
 * @internal
 */
final class Path
{
    /**
     * Absolute path without "." nor "..". The file may not exist.
     */
    public static function absolute(string $path, ?string $directory = null): string
    {
        $path = str_replace('\\', '/', $path);

        if (!preg_match('~^(?:/|[a-z]:/)~i', $path)) {
            $path = str_replace('\\', '/', $directory ?? (string) getcwd()).'/'.$path;
        }

        return self::normalize($path);
    }

    /**
     * Absolute directory of a file, with symbolic links resolved if it exists.
     */
    public static function directory(string $path): string
    {
        $directory = dirname(self::absolute($path));

        return str_replace('\\', '/', realpath($directory) ?: $directory);
    }

    /**
     * Absolute path of an existing file, with symbolic links resolved.
     */
    public static function real(string $path): string
    {
        $real = realpath($path);

        if (false === $real) {
            throw new FileNotFoundException(sprintf('"%s" does not exist', $path));
        }

        return str_replace('\\', '/', $real);
    }

    public static function read(string $path): string
    {
        $contents = is_file($path) ? @file_get_contents($path) : false;

        if (false === $contents) {
            throw new FileNotFoundException(sprintf('The file "%s" does not exist or can\'t be read', $path));
        }

        return $contents;
    }

    public static function write(string $path, string $contents): void
    {
        if (false === @file_put_contents($path, $contents)) {
            throw new WriteException(sprintf('The file "%s" can\'t be written', $path));
        }
    }

    /**
     * Removes "." and "..".
     */
    public static function normalize(string $path): string
    {
        $isAbsolute = str_starts_with($path, '/');
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ('..' === $segment && [] !== $segments && '..' !== end($segments)) {
                array_pop($segments);
            } elseif ('..' === $segment ? !$isAbsolute : !in_array($segment, ['', '.'], true)) {
                $segments[] = $segment;
            }
        }

        return ($isAbsolute ? '/' : '').implode('/', $segments);
    }

    /**
     * Path of a file relative to a directory, both absolute.
     */
    public static function relative(string $directory, string $path): string
    {
        $from = array_values(array_filter(explode('/', $directory), static fn(string $segment): bool => '' !== $segment));
        $to = array_values(array_filter(explode('/', $path), static fn(string $segment): bool => '' !== $segment));

        for ($common = 0; isset($from[$common], $to[$common]) && $from[$common] === $to[$common]; ++$common);

        return implode('/', [...array_fill(0, count($from) - $common, '..'), ...array_slice($to, $common)]);
    }

    public static function toUrl(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
