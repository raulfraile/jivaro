<?php

declare(strict_types=1);

namespace Jivaro\Css;

use Jivaro\Exception\SyntaxException;

/**
 * Splits CSS into tokens, based on CSS Syntax Level 3. Joining the text of the tokens gives the original code.
 *
 * @internal
 */
final class Lexer
{
    private const string ESCAPE = '\\\\(?:[0-9a-f]{1,6}(?:\r\n|[ \t\r\n\f])?|[^\r\n\f0-9a-f])';
    private const string START = '(?:[a-z_\x80-\xFF]|'.self::ESCAPE.')';
    private const string NAME = '(?:[a-z0-9_\-\x80-\xFF]|'.self::ESCAPE.')';
    private const string IDENT = '(?:--|-?'.self::START.')'.self::NAME.'*+';

    private const string PATTERN = '~\G(?:'
        .'[ \t\r\n\f]++(*MARK:Whitespace)'
        .'|/\*(?:[^*]++|\*(?!/))*+\*/(*MARK:Comment)'
        .'|(?:"(?:[^"\\\\\r\n\f]++|\\\\(?:\r\n|.))*+"|\'(?:[^\'\\\\\r\n\f]++|\\\\(?:\r\n|.))*+\')(*MARK:String)'
        .'|(?:<!--|-->)(*MARK:HtmlComment)'
        .'|[+\-]?(?:[0-9]*\.[0-9]++|[0-9]++)(?:e[+\-]?[0-9]++)?(?:%|'.self::IDENT.')?(*MARK:Number)'
        .'|url\([ \t\r\n\f]*+(?!["\'])(?:[^"\'()\\\\ \t\r\n\f\x00-\x08\x0B\x0E-\x1F\x7F]|'.self::ESCAPE.')*+[ \t\r\n\f]*+\)(*MARK:Url)'
        .'|'.self::IDENT.'(?:\((*MARK:Function)|(*MARK:Ident))'
        .'|@'.self::IDENT.'(*MARK:AtKeyword)'
        .'|\#'.self::NAME.'++(*MARK:Hash)'
        .'|.(*MARK:Delimiter)'
        .')~is';

    private const array PAIRS = ['(' => ')', '[' => ']', '{' => '}'];

    /**
     * Blocks without end are closed, as browsers do.
     *
     * @return list<Token>
     */
    public static function tokenize(string $code): array
    {
        /** @var array<string, TokenType>|null $types */
        static $types = null;
        $types ??= array_column(TokenType::cases(), null, 'name');

        $tokens = [];
        $expected = [];
        $offset = 0;
        $length = strlen($code);

        while ($offset < $length) {
            if (1 !== preg_match(self::PATTERN, $code, $match, 0, $offset) || !isset($match['MARK'])) {
                throw SyntaxException::at('The code can\'t be processed: '.preg_last_error_msg(), $code, $offset);
            }

            $token = new Token($types[$match['MARK']], $match[0]);

            if ($token->opens()) {
                $expected[] = self::PAIRS[substr($token->text, -1)];
            } elseif ($token->closes()) {
                if (array_pop($expected) !== $token->text) {
                    throw SyntaxException::at(sprintf('Unexpected "%s"', $token->text), $code, $offset);
                }
            } elseif ($token->is('"', "'")) {
                throw SyntaxException::at('Unclosed string', $code, $offset);
            } elseif ($token->is('/') && '*' === ($code[$offset + 1] ?? '')) {
                throw SyntaxException::at('Unclosed comment', $code, $offset);
            }

            $tokens[] = $token;
            $offset += strlen($token->text);
        }

        foreach (array_reverse($expected) as $character) {
            $tokens[] = new Token(TokenType::Delimiter, $character);
        }

        return $tokens;
    }

    /**
     * Whether two consecutive texts would be read as something else without a separation.
     */
    public static function merges(string $first, string $second): bool
    {
        return 1 !== preg_match(self::PATTERN, $first.$second, $match) || $match[0] !== $first;
    }
}
