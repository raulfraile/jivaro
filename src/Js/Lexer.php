<?php

declare(strict_types=1);

namespace Jivaro\Js;

use Jivaro\Exception\SyntaxException;
use Jivaro\Source;

/**
 * Splits JavaScript into tokens. Joining the text of the tokens gives the original code.
 *
 * It is not a parser, but it follows the structure of the code to know if "/" starts a regular expression, and if "}"
 * ends a statement or an expression.
 *
 * @internal
 */
final class Lexer
{
    private const string SPACE = '(?:[ \t\x0B\f]|\xC2\xA0|\xEF\xBB\xBF|\xE1\x9A\x80|\xE2\x80[\x80-\x8A\xAF]|\xE2\x81\x9F|\xE3\x80\x80)';
    private const string BREAK = '(?:[\r\n]|\xE2\x80[\xA8\xA9])';
    private const string REST_OF_LINE = '(?:[^\r\n\xE2]++|\xE2(?!\x80[\xA8\xA9]))*+';
    private const string NAME = '(?:[a-zA-Z0-9_$]|\\\\u(?:[0-9a-fA-F]{4}|\{[0-9a-fA-F]++\})|(?!'.self::SPACE.'|'.self::BREAK.')[\x80-\xFF])';

    private const string PATTERN = '~\G(?:'
        .'(?:'.self::SPACE.'|'.self::BREAK.')++(*MARK:Whitespace)'
        .'|(?://'.self::REST_OF_LINE.'|/\*(?:[^*]++|\*(?!/))*+\*/)(*MARK:Comment)'
        .'|<!--'.self::REST_OF_LINE.'(*MARK:HtmlComment)'
        .'|(?:0[xX][0-9a-fA-F_]++|0[oO][0-7_]++|0[bB][01_]++|(?:[0-9][0-9_]*+(?:\.[0-9_]*+)?|\.[0-9][0-9_]*+)(?:[eE][+\-]?[0-9][0-9_]*+)?)n?(*MARK:Number)'
        .'|\#?'.self::NAME.'++(*MARK:Name)'
        .'|(?:"(?:[^"\\\\\r\n]++|\\\\(?:\r\n|.))*+"|\'(?:[^\'\\\\\r\n]++|\\\\(?:\r\n|.))*+\')(*MARK:String)'
        .'|(?:\?\.(?![0-9])|=>|\.{3}|>>>=?|<<=|>>=|\*\*=?|&&=?|\|\|=?|\?\?=?|\+\+|--|[=!]==?|<<|>>|[<>+\-*/%&|^]=?|[{}()\[\];,.\~!?:=@])(*MARK:Punctuator)'
        .')~s';

    private const string TEMPLATE = '~\G[`}](?:[^`\\\\$]++|\\\\.|\$(?!\{))*+(?:`|\$\{)~s';
    private const string REGEX = '~\G/(?![*/])(?:[^\\\\/\[\r\n]++|\\\\[^\r\n]|\[(?:[^\]\\\\\r\n]++|\\\\[^\r\n])*+\])++/'.self::NAME.'*+~s';

    /** Keywords followed by an expression */
    private const array OPERATORS = [
        'await', 'case', 'default', 'delete', 'extends', 'in', 'instanceof', 'new', 'return', 'throw', 'typeof', 'void',
    ];

    /** @var list<Token> */
    private array $tokens = [];

    /** @var list<Token> Last tokens, without blanks: the last one is the first */
    private array $previous = [];

    /** @var list<Scope> */
    private array $scopes;

    /** Whether the next token starts an expression, so "/" is not a division */
    private bool $expectsExpression = true;

    /** Whether the next token starts a statement */
    private bool $expectsStatement = true;

    /** Whether the last tokens are "function", "function*" or "class", and they are part of an expression */
    private bool $isExpression = false;

    /** Whether the last closed scope were the parameters of a function expression */
    private bool $afterExpressionFunction = false;

    /** Whether the last closed scope were the parameters of a generator */
    private bool $afterGenerator = false;

    private bool $hasLineBreak = true;

    private bool $isModule = false;

    private int $offset = 0;

    private function __construct(private readonly Source $source)
    {
        $this->scopes = [new Scope('', isBlock: true)];
    }

    public static function tokenize(Source $source): Script
    {
        $lexer = new self($source);
        $lexer->run();

        return new Script($lexer->tokens, $lexer->isModule);
    }

    private function run(): void
    {
        /** @var array<string, TokenType>|null $types */
        static $types = null;
        $types ??= array_column(TokenType::cases(), null, 'name');

        $code = $this->source->code;
        $length = strlen($code);

        if (1 === preg_match('/^#!'.self::REST_OF_LINE.'/', $code, $match)) {
            $this->add(TokenType::Hashbang, $match[0]);
        }

        while ($this->offset < $length) {
            $character = $code[$this->offset];
            $scope = $this->scope();

            if ('`' === $character || '}' === $character && '`' === $scope->closing) {
                $this->readTemplate('}' === $character);

                continue;
            }

            if (
                '-' === $character
                && $this->hasLineBreak
                && 1 === preg_match('/\G-->'.self::REST_OF_LINE.'/', $code, $match, 0, $this->offset)
            ) {
                $this->add(TokenType::HtmlComment, $match[0]);

                continue;
            }

            if (1 !== preg_match(self::PATTERN, $code, $match, 0, $this->offset) || !isset($match['MARK'])) {
                throw $this->error(PREG_NO_ERROR === preg_last_error() ? sprintf('Unexpected "%s"', $character) : preg_last_error_msg());
            }

            $type = $types[$match['MARK']];

            if (TokenType::Punctuator === $type && '/*' === substr($code, $this->offset, 2)) {
                throw $this->error('Unclosed comment');
            }

            if ($this->expectsExpression && TokenType::Punctuator === $type && '/' === $character) {
                if (1 !== preg_match(self::REGEX, $code, $match, 0, $this->offset)) {
                    throw $this->error('Invalid regular expression');
                }

                $type = TokenType::Regex;
            }

            match ($type) {
                TokenType::Whitespace, TokenType::Comment, TokenType::HtmlComment => $this->add($type, $match[0]),
                TokenType::Name => $this->readName($match[0]),
                TokenType::Punctuator => $this->readPunctuator($match[0]),
                default => $this->addOperand($type, $match[0]),
            };
        }

        if (count($this->scopes) > 1) {
            throw $this->error(sprintf('Missing "%s"', $this->scope()->closing));
        }
    }

    private function readTemplate(bool $continues): void
    {
        if (1 !== preg_match(self::TEMPLATE, $this->source->code, $match, 0, $this->offset)) {
            throw $this->error('Unclosed template');
        }

        if ($continues) {
            array_pop($this->scopes);
        }

        $this->addOperand(TokenType::Template, $match[0]);

        if (!str_ends_with($match[0], '`')) {
            $this->scopes[] = new Scope('`');
            $this->expectsExpression = true;
        }
    }

    private function readName(string $name): void
    {
        $last = $this->previous[0] ?? null;
        $scope = $this->scope();

        if (true === $last?->is('.', '?.') || str_starts_with($name, '#')) {
            $this->addOperand(TokenType::Name, $name);

            return;
        }

        // After an expression, only a new statement or an operator are possible
        $startsStatement = $this->expectsStatement
            || $scope->isBlock && !$this->expectsExpression
            || $this->hasLineBreak && true === $last?->isName('return', 'break', 'continue', 'yield');
        $afterExpression = !$this->expectsExpression;
        $wasExpression = $this->isExpression;

        $this->add(TokenType::Name, $name);
        $this->expectsStatement = false;
        $this->expectsExpression = in_array($name, self::OPERATORS, true);

        switch ($name) {
            case 'function':
                // "async" is before the keyword, so it decides
                $isAsync = true === $last?->isName('async') && !$this->hasBreakBefore();
                $this->isExpression = $isAsync ? $wasExpression : !$startsStatement && true !== $last?->isName('default', 'export');

                break;
            case 'async':
                $this->isExpression = !$startsStatement && true !== $last?->isName('default', 'export');

                break;
            case 'class':
                $scope->classIsExpression = !$startsStatement && true !== $last?->isName('default', 'export');

                break;
            case 'else':
            case 'do':
            case 'try':
            case 'finally':
                $this->expectsStatement = $this->expectsExpression = true;

                break;
            case 'of':
                $this->expectsExpression = $afterExpression && ')' === $scope->closing;

                break;
            case 'yield':
                $this->expectsExpression = $this->isInGenerator();

                break;
            case 'import':
            case 'export':
                $this->isModule = $this->isModule || $startsStatement && 1 === count($this->scopes)
                    && 1 !== preg_match('~\G(?:\s|/\*.*?\*/)*+(?:\(|\.\s*+(?!meta\b))~s', $this->source->code, $match, 0, $this->offset);

                break;
        }
    }

    private function readPunctuator(string $text): void
    {
        $last = $this->previous[0] ?? null;
        $scope = $this->scope();

        if (true === $last?->isName('class') && in_array($text, ['(', ':', '=', ',', '}', ';'], true)) {
            // It was the name of a property
            $scope->classIsExpression = null;
        }

        switch ($text) {
            case '(':
                $this->scopes[] = $this->openParenthesis();
                $this->addOperator($text);

                break;
            case '[':
                $this->scopes[] = new Scope(']');
                $this->addOperator($text);

                break;
            case '{':
                $this->scopes[] = $this->openBrace();
                $this->addOperator($text);
                $this->expectsStatement = $this->scope()->isBlock;

                break;
            case ')':
            case ']':
            case '}':
                if ($scope->closing !== $text) {
                    throw $this->error(sprintf('Unexpected "%s"', $text));
                }

                array_pop($this->scopes);
                $this->add(TokenType::Punctuator, $text, $scope->endsStatement);
                $this->expectsExpression = !$scope->endsExpression;
                $this->expectsStatement = $scope->endsStatement;
                $this->afterExpressionFunction = $scope->isExpressionFunction;
                $this->afterGenerator = $scope->isGenerator;

                break;
            case '++':
            case '--':
                // After an expression in the same line it is a suffix. Otherwise it is a prefix
                $expectsExpression = $this->expectsExpression || $this->hasLineBreak;
                $this->addOperator($text);
                $this->expectsExpression = $expectsExpression;

                break;
            case '?':
                ++$scope->conditionals;
                $this->addOperator($text);

                break;
            case ':':
                $isLabel = $scope->isBlock && 0 === $scope->conditionals;
                $scope->conditionals = max(0, $scope->conditionals - 1);
                $this->addOperator($text);
                $this->expectsStatement = $isLabel;

                break;
            case ';':
                $this->addOperator($text);
                $this->expectsStatement = $scope->isBlock;
                $scope->conditionals = 0;

                break;
            default:
                $this->addOperator($text);
        }
    }

    private function openParenthesis(): Scope
    {
        [$last, $second, $third] = $this->previous + [null, null, null];

        if (true === $last?->isName('if', 'while', 'for', 'with') && true !== $second?->is('.', '?.')
            || true === $last?->isName('await') && true === $second?->isName('for')
        ) {
            return new Scope(')', endsStatement: true, endsExpression: false);
        }

        // function (, function* (, function name (, function* name (
        $isFunction = !(true === $last?->isName('function') && true === $second?->is('.', '?.')) && (
            true === $last?->isName('function')
            || true === $second?->isName('function')
            || true === $second?->is('*') && true === $third?->isName('function')
        );

        $isMember = '}' === $this->scope()->closing && !$this->scope()->isBlock;

        return new Scope(
            ')',
            isExpressionFunction: $isFunction && $this->isExpression,
            isGenerator: ($isFunction || $isMember) && (true === $last?->is('*') || true === $second?->is('*')),
        );
    }

    private function openBrace(): Scope
    {
        $last = $this->previous[0] ?? null;
        $scope = $this->scope();

        if (null !== $scope->classIsExpression && true !== $last?->isName('extends')) {
            $isExpression = $scope->classIsExpression;
            $scope->classIsExpression = null;

            return new Scope('}', endsStatement: !$isExpression, endsExpression: $isExpression);
        }

        if (true === $last?->is(')')) {
            // Body of a function, or of a statement such as "if (x) {"
            return new Scope(
                '}',
                isBlock: true,
                endsStatement: !$this->afterExpressionFunction,
                endsExpression: $this->afterExpressionFunction,
                isGenerator: $this->afterGenerator,
            );
        }

        if (true === $last?->is('=>')) {
            // It ends an expression, but it can't be followed by an operator
            return new Scope('}', isBlock: true, endsExpression: false);
        }

        if (true === $last?->isName('import', 'export')) {
            // A semicolon can be inserted after it
            return new Scope('}', endsExpression: false);
        }

        $isBlock = $this->expectsStatement
            || !$this->expectsExpression && true !== $last?->isName('let', 'const', 'var', 'using', 'yield')
            || $this->hasLineBreak && true === $last?->isName('return', 'break', 'continue', 'yield');

        return new Scope('}', isBlock: $isBlock, endsStatement: $isBlock, endsExpression: !$isBlock);
    }

    private function isInGenerator(): bool
    {
        foreach (array_reverse($this->scopes) as $scope) {
            if ($scope->isGenerator) {
                return true;
            }

            if ($scope->isBlock && !$scope->endsStatement) {
                return false;
            }
        }

        return false;
    }

    private function scope(): Scope
    {
        return $this->scopes[count($this->scopes) - 1];
    }

    private function addOperand(TokenType $type, string $text): void
    {
        $this->add($type, $text);
        $this->expectsExpression = $this->expectsStatement = false;
    }

    private function addOperator(string $text): void
    {
        $this->add(TokenType::Punctuator, $text);
        $this->expectsExpression = true;
        $this->expectsStatement = false;
    }

    private function add(TokenType $type, string $text, bool $endsStatement = false): void
    {
        $token = new Token($type, $text, $this->source, $this->offset, $endsStatement);
        $this->tokens[] = $token;
        $this->offset += strlen($text);

        if ($token->isBlank() || TokenType::Hashbang === $type) {
            $this->hasLineBreak = $this->hasLineBreak || 1 === preg_match('/'.self::BREAK.'/', $text);
        } else {
            $this->hasLineBreak = false;
            $this->previous = [$token, ...array_slice($this->previous, 0, 2)];
        }
    }

    /**
     * Whether there is a line break just before the last token.
     */
    private function hasBreakBefore(): bool
    {
        for ($i = count($this->tokens) - 2; $i >= 0 && $this->tokens[$i]->isBlank(); --$i) {
            if (1 === preg_match('/'.self::BREAK.'/', $this->tokens[$i]->text)) {
                return true;
            }
        }

        return false;
    }

    private function error(string $message): SyntaxException
    {
        return SyntaxException::at($message, $this->source, $this->offset);
    }
}
