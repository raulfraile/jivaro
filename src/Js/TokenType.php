<?php

declare(strict_types=1);

namespace Jivaro\Js;

/**
 * @internal
 */
enum TokenType
{
    case Whitespace;
    case Comment;
    /** Comments that start with "<!--" or "-->", only valid in scripts */
    case HtmlComment;
    case Hashbang;
    /** Identifiers, private names and keywords */
    case Name;
    case Number;
    case String;
    /** Whole template, or each one of the parts between substitutions */
    case Template;
    case Regex;
    case Punctuator;
}
