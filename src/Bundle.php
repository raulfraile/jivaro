<?php

declare(strict_types=1);

namespace Jivaro;

/**
 * Creates bundles, which combine several files or strings.
 */
final class Bundle
{
    /**
     * @param string|null $root Directory that contains all the files the stylesheets refer to. Addresses that start
     *                          with "/" are relative to it. By default, the current directory
     *
     * @throws Exception\FileNotFoundException
     */
    public static function css(?string $root = null): CssBundle
    {
        return new CssBundle(new Files($root));
    }

    public static function js(): JsBundle
    {
        return new JsBundle();
    }
}
