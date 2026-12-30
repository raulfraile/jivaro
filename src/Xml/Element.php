<?php

declare(strict_types=1);

namespace Jivaro\Xml;

/**
 * Open element.
 *
 * @internal
 */
final class Element
{
    /** Whether it has text, apart from spaces */
    public bool $hasText = false;

    /** @var list<int> Indexes of the parts of the output that only have spaces */
    public array $spaces = [];

    /**
     * @param int $end Index of the part with the end of the tag
     */
    public function __construct(public readonly bool $preservesSpaces, public readonly int $end) {}
}
