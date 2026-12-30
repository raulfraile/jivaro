<?php

declare(strict_types=1);

namespace Jivaro\Css;

/**
 * @internal
 */
enum TokenType
{
    case Whitespace;
    case Comment;
    case String;
    /** url() without quotes */
    case Url;
    /** Name and opening parenthesis */
    case Function;
    case AtKeyword;
    case Hash;
    case Ident;
    /** With its unit, if any */
    case Number;
    /** "<!--" or "-->" */
    case HtmlComment;
    /** Any other character */
    case Delimiter;
}
