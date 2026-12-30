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
     * @param bool                       $keepsText          Whether its spaces can be shown
     * @param bool                       $hasHtml            Whether browsers read its contents as HTML, if the image is
     *                                                       inside a page
     * @param bool                       $isRaw              Whether its contents would be only text in HTML
     * @param bool                       $canBeEmpty         Whether it can be written as "<a/>"
     * @param array<string, string|null> $replacedNamespaces Addresses that its prefixes had before it
     * @param int                        $end                Index of the part with the end of the tag
     */
    public function __construct(
        public bool $isSvg,
        public bool $keepsText,
        public bool $hasHtml,
        public bool $isRaw,
        public bool $canBeEmpty,
        public bool $isInMetadata,
        public array $replacedNamespaces,
        public int $end,
    ) {}
}
