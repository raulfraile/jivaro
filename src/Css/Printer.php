<?php

declare(strict_types=1);

namespace Jivaro\Css;

use Jivaro\Comment;

/**
 * Writes tokens with as few characters as possible, without changing their meaning.
 *
 * @internal
 */
final class Printer
{
    private string $output = '';

    private int $position = 0;

    /** Whether the last declaration needs a semicolon if something follows it */
    private bool $needsSemicolon = false;

    /**
     * @param list<Token> $tokens
     */
    private function __construct(private readonly array $tokens) {}

    public static function minify(string $css): string
    {
        return self::print($css, true);
    }

    /**
     * Minifies the contents of an attribute "style".
     */
    public static function minifyDeclarations(string $css): string
    {
        return self::print($css, false);
    }

    private static function print(string $css, bool $isTop): string
    {
        $printer = new self(Lexer::tokenize($css));
        $printer->printBlock($isTop);

        return $printer->output;
    }

    private function printBlock(bool $isTop): void
    {
        for (; isset($this->tokens[$this->position]); ++$this->position) {
            $token = $this->tokens[$this->position];

            if (TokenType::Comment === $token->type) {
                $this->printComment($token);
            } elseif ($token->is('}')) {
                return;
            } elseif (
                TokenType::Whitespace !== $token->type
                && !($isTop && TokenType::HtmlComment === $token->type)
                && !(!$isTop && $token->is(';'))
            ) {
                $this->printStatement($isTop);
            }
        }
    }

    /**
     * Prints a declaration or a rule, leaving the position in its last token.
     */
    private function printStatement(bool $isTop): void
    {
        $start = $this->position;
        $isAtRule = TokenType::AtKeyword === $this->tokens[$start]->type;
        $isCustom = !$isTop && $this->isCustomProperty($start);
        $end = $this->findEnd($start, $isTop && !$isAtRule, $isCustom);
        $terminator = $this->tokens[$end] ?? null;

        if (!$isCustom) {
            for ($i = $start; $i < $end; ++$i) {
                if (TokenType::Comment === $this->tokens[$i]->type) {
                    $this->printComment($this->tokens[$i]);
                }
            }
        }

        $this->flushSemicolon();

        if ($isCustom) {
            $this->printCustomProperty($start, $end);
        } else {
            $this->printTokens($start, $end, match (true) {
                $isAtRule => Context::AtRule,
                $isTop || true === $terminator?->is('{') => Context::Selector,
                default => Context::Declaration,
            });
        }

        $this->position = $end;

        if (null === $terminator) {
            return;
        }

        if ($terminator->is('{')) {
            $this->output .= $terminator->text;
            ++$this->position;
            $this->printBlock(false);
            // The last semicolon of a block is not needed
            $this->needsSemicolon = false;
            $this->output .= '}';
        } elseif ($isTop) {
            $this->output .= $terminator->text;
        } else {
            $this->needsSemicolon = true;
            // printBlock() advances one position, and it has to find the end of the block
            $this->position = $terminator->is('}') ? $end - 1 : $end;
        }
    }

    private function isCustomProperty(int $position): bool
    {
        if (TokenType::Ident !== $this->tokens[$position]->type || !str_starts_with($this->tokens[$position]->text, '--')) {
            return false;
        }

        do {
            ++$position;
        } while (isset($this->tokens[$position]) && $this->tokens[$position]->isBlank());

        return isset($this->tokens[$position]) && $this->tokens[$position]->is(':');
    }

    /**
     * Position of the ";", "{" or "}" that ends a statement.
     */
    private function findEnd(int $position, bool $isTopSelector, bool $isCustom): int
    {
        for ($depth = 0; isset($this->tokens[$position]); ++$position) {
            $token = $this->tokens[$position];

            if (0 === $depth && ($token->is('}') || !$isTopSelector && $token->is(';') || !$isCustom && $token->is('{'))) {
                break;
            }

            $depth += $token->depthChange();
        }

        return $position;
    }

    /**
     * JavaScript can read the exact value of custom properties, so only the spaces around it are removed.
     */
    private function printCustomProperty(int $start, int $end): void
    {
        $this->output .= $this->tokens[$start]->text;

        for ($colon = $start + 1; !$this->tokens[$colon]->is(':'); ++$colon);

        $this->output .= $this->tokens[$colon]->text;

        $first = $colon + 1;
        $last = $end - 1;

        for (; $first <= $last && TokenType::Whitespace === $this->tokens[$first]->type; ++$first);
        for (; $last > $first && TokenType::Whitespace === $this->tokens[$last]->type; --$last);

        if ($first > $last && $first > $colon + 1) {
            // "--x: ;" was the only way to write an empty value in the first browsers with custom properties
            $this->output .= ' ';
        }

        for (; $first <= $last; ++$first) {
            $this->output .= $this->tokens[$first]->text;
        }
    }

    private function printTokens(int $start, int $end, Context $context): void
    {
        $previous = null;
        $previousText = '';
        $depth = 0;
        $hasSpace = $hasComment = $inValue = false;

        for ($i = $start; $i < $end; ++$i) {
            $token = $this->tokens[$i];

            if ($token->isBlank()) {
                $hasSpace = $hasSpace || TokenType::Whitespace === $token->type;
                $hasComment = $hasComment || TokenType::Comment === $token->type;

                continue;
            }

            $text = $inValue ? $this->shortenValue($token, $previous) : $token->text;

            if (TokenType::Url === $token->type) {
                $text = 'url('.self::trimUrl($token->text).')';
            }

            if (null !== $previous) {
                if ($hasSpace && $this->needsSpace($previous, $token, $context, $inValue, $depth)) {
                    $this->output .= ' ';
                } elseif (($hasSpace || $hasComment) && Lexer::merges($previousText, $text)) {
                    $this->output .= $hasSpace ? ' ' : '/**/';
                }
            }

            $this->output .= $text;

            $depth += $token->depthChange();
            $inValue = $inValue || Context::Declaration === $context && $token->is(':');
            $previous = $token;
            $previousText = $text;
            $hasSpace = $hasComment = false;
        }
    }

    private function needsSpace(Token $previous, Token $token, Context $context, bool $inValue, int $depth): bool
    {
        if ($previous->is(',') || $token->is(',')) {
            return false;
        }

        if ($token->is(')', ']')) {
            // "(--x: )" is an empty value, and it was not valid without the space
            return $previous->is(':');
        }

        if ($previous->is('(', '[') || TokenType::Function === $previous->type) {
            return false;
        }

        if (Context::Declaration === $context) {
            return $inValue
                ? !($previous->is(':', '!', '/', '*') || $token->is('!', '/', '*'))
                : !$token->is(':');
        }

        if ($previous->is('>', '=') || $token->is('>', '=')) {
            return false;
        }

        if (Context::AtRule === $context) {
            return !($depth > 0 && ($previous->is(':', '<') || $token->is('<')));
        }

        if ($previous->is('~') || $token->is('~')) {
            return false;
        }

        // In parentheses it can be "2n + 1", where not all the spaces are optional. "u+a" was a range of characters
        return !(0 === $depth && ($previous->is('+') || $token->is('+') && 'u' !== strtolower($previous->text)));
    }

    private function shortenValue(Token $token, ?Token $previous): string
    {
        if (TokenType::Number === $token->type) {
            return (string) preg_replace('/^([+\-]?)0+(?=\.[0-9])/', '$1', $token->text);
        }

        // The colors of old filters, such as "startColorstr=#80000000", can't be shortened
        if (TokenType::Hash === $token->type && true !== $previous?->is('=')) {
            return (string) preg_replace(
                '/^#([0-9a-f])\1([0-9a-f])\2([0-9a-f])\3(?:([0-9a-f])\4)?$/iD',
                '#$1$2$3$4',
                $token->text,
            );
        }

        return $token->text;
    }

    private static function trimUrl(string $text): string
    {
        $url = ltrim(substr($text, 4, -1), " \t\r\n\f");

        // The space after an escape sequence is part of it
        return (string) preg_replace('/(\\\\[0-9a-f]{1,6}[ \t\r\n\f])?[ \t\r\n\f]*$/iD', '$1', $url);
    }

    private function printComment(Token $comment): void
    {
        if (Comment::isPreserved($comment->text)) {
            $this->flushSemicolon();
            $this->output .= $comment->text;
        }
    }

    private function flushSemicolon(): void
    {
        if ($this->needsSemicolon) {
            $this->output .= ';';
            $this->needsSemicolon = false;
        }
    }
}
