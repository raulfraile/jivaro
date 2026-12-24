<?php

declare(strict_types=1);

namespace Jivaro;

/**
 * Comments of CSS and JavaScript.
 *
 * @internal
 */
final class Comment
{
    /**
     * Whether a comment has to be kept, usually because it is a license.
     */
    public static function isPreserved(string $comment): bool
    {
        return str_starts_with($comment, '/*!') || 1 === preg_match('/@(?:license|preserve)\b/', $comment);
    }
}
