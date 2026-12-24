<?php

declare(strict_types=1);

namespace Jivaro\Js;

use Jivaro\Output;

/**
 * Writes tokens with as few characters as possible, without changing their meaning.
 *
 * @internal
 */
final class Printer
{
    /**
     * Punctuators that can't start a statement nor a member of a class, so a semicolon is never inserted before them.
     */
    private const array CONTINUATIONS = [
        ')', ']', '}', ',', ';', '.', '?.', '?', ':', '=>', '=', '==', '===', '!=', '!==', '<=', '>=', '<', '>', '<<',
        '>>', '>>>', '**', '%', '&', '|', '^', '&&', '||', '??', '+=', '-=', '*=', '/=', '%=', '**=', '<<=', '>>=',
        '>>>=', '&=', '|=', '^=', '&&=', '||=', '??=',
    ];

    /**
     * @param list<Token> $tokens
     */
    public static function minify(array $tokens, Output $output): void
    {
        $previous = null;
        $hasSpace = $hasLineBreak = false;
        $isLineComment = false;

        foreach ($tokens as $token) {
            if (TokenType::Whitespace === $token->type || TokenType::Comment === $token->type && !self::isPreserved($token)) {
                $hasSpace = true;
                $hasLineBreak = $hasLineBreak || self::hasLineBreak($token->text);

                continue;
            }

            if (null !== $previous && $hasLineBreak && !$isLineComment && self::needsLineBreak($previous, $token)) {
                $output->write("\n");
            } elseif ($isLineComment) {
                $output->write("\n");
            } elseif (null !== $previous && $hasSpace && self::needsSpace($previous, $token)) {
                $output->write(' ');
            }

            $output->write($token->text, $token->source, $token->offset);

            $isLineComment = TokenType::Hashbang === $token->type
                || TokenType::HtmlComment === $token->type
                || TokenType::Comment === $token->type && str_starts_with($token->text, '//');

            if (TokenType::Comment === $token->type) {
                // The previous token is the same, and what follows needs the same separation
                $hasSpace = true;
                $hasLineBreak = $hasLineBreak || self::hasLineBreak($token->text);
            } else {
                $previous = $token;
                $hasSpace = $hasLineBreak = false;
            }
        }
    }

    private static function isPreserved(Token $comment): bool
    {
        return str_starts_with($comment->text, '/*!') || 1 === preg_match('/@(?:license|preserve)\b/', $comment->text);
    }

    private static function hasLineBreak(string $text): bool
    {
        return 1 === preg_match('/[\r\n]|\xE2\x80[\xA8\xA9]/', $text);
    }

    /**
     * Whether a line break could be a separation between statements. In doubt, it is.
     */
    private static function needsLineBreak(Token $previous, Token $token): bool
    {
        if (in_array($token->type, [TokenType::Comment, TokenType::HtmlComment], true)) {
            return true;
        }

        if ($previous->endsStatement || $token->is(...self::CONTINUATIONS)) {
            return false;
        }

        return match ($previous->type) {
            TokenType::Punctuator => $previous->is(')', ']', '}', '++', '--'),
            TokenType::Template => str_ends_with($previous->text, '`'),
            default => true,
        };
    }

    private static function needsSpace(Token $previous, Token $token): bool
    {
        $last = substr($previous->text, -1);
        $first = $token->text[0];

        if (self::isWordCharacter($first)) {
            return self::isWordCharacter($last) || in_array($previous->type, [TokenType::Number, TokenType::Regex], true);
        }

        return match ($first) {
            '.' => TokenType::Number === $previous->type || '.' === $last,
            '+', '-' => $first === $last,
            // "<!--" and "-->" are comments, and "</script" ends the code in HTML
            '>' => '-' === $last,
            '!' => '<' === $last,
            '/' => '/' === $last || '<' === $last || TokenType::Regex === $previous->type,
            default => false,
        };
    }

    private static function isWordCharacter(string $character): bool
    {
        return ctype_alnum($character) || in_array($character, ['_', '$', '\\', '#'], true) || $character >= "\x80";
    }
}
