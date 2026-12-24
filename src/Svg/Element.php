<?php

declare(strict_types=1);

namespace Jivaro\Svg;

/**
 * Open element.
 *
 * @internal
 */
final readonly class Element
{
    /**
     * @param array<string, string> $namespaces Address of each prefix. The default one is ""
     * @param bool                  $keepsText  Whether its spaces can be shown
     * @param int                   $end        Index of the part with the end of the tag
     */
    public function __construct(
        public string $name,
        public array $namespaces,
        public bool $isSvg,
        public bool $keepsText,
        public int $end,
    ) {}
}
