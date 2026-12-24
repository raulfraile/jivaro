<?php

declare(strict_types=1);

namespace Jivaro\Css;

use Jivaro\Exception\SyntaxException;

/**
 * Attribute "style" of HTML and SVG.
 *
 * @internal
 */
final class StyleAttribute
{
    /**
     * @param string $value Value with its quotes, if any
     */
    public static function minify(string $value): string
    {
        // Values without quotes are already short. "&" can be an entity, and "{" is used by templates
        if (!in_array($value[0], ['"', "'"], true) || false !== strpbrk($value, '&{')) {
            return $value;
        }

        try {
            return $value[0].Printer::minifyDeclarations(substr($value, 1, -1)).$value[0];
        } catch (SyntaxException) {
            return $value;
        }
    }

    /**
     * Whether a document has selectors or scripts that depend on the exact text of the attribute.
     */
    public static function isRead(string $document): bool
    {
        return 1 === preg_match('/\[\s*style\b|Attribute(?:NS|Node)?\([^)]*["\'`]style\b/i', $document);
    }
}
