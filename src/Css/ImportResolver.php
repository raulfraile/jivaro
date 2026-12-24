<?php

declare(strict_types=1);

namespace Jivaro\Css;

use Jivaro\Exception\SyntaxException;
use Jivaro\Exception\UnsupportedException;
use Jivaro\Files;
use Jivaro\Path;
use Jivaro\Source;

/**
 * Separates the imports of a stylesheet, and optionally replaces them with the contents of the files.
 *
 * @internal
 */
final readonly class ImportResolver
{
    public function __construct(private Files $files, private bool $inline) {}

    /**
     * @param list<string> $ancestors Paths of the files being imported
     */
    public function resolve(Source $source, array $ancestors = []): Stylesheet
    {
        if (null !== $source->path) {
            $ancestors[] = $source->path;
        }

        $charset = null;
        $hasNamespace = false;
        $isLeading = true;
        /** @var list<list<Token>> $leading Statements until the last import */
        $leading = [];
        /** @var list<list<Token>> $rest */
        $rest = [];

        foreach (self::statements(Lexer::tokenize($source)) as $statement) {
            $keyword = self::firstToken($statement);

            if (true === $keyword?->isNamed('charset')) {
                self::checkCharset($statement);
                $charset ??= $keyword;

                continue;
            }

            $hasNamespace = $hasNamespace || true === $keyword?->isNamed('namespace');
            $rest[] = $statement;

            if ($isLeading && true === $keyword?->isNamed('import')) {
                $leading = [...$leading, ...$rest];
                $rest = [];
            } elseif (null !== $keyword) {
                // Only @layer without block can be before an import
                $isLeading = $isLeading && $keyword->isNamed('layer') && $statement[count($statement) - 1]->is(';');
            }
        }

        $head = $body = [];

        // From last to first, because imports before one that is not replaced can't be replaced either: the order of
        // the rules would change
        foreach (array_reverse($leading) as $statement) {
            $imported = [] === $head || !self::isImport($statement)
                ? $this->import($statement, $hasNamespace, $ancestors)
                : null;

            if (null !== $imported) {
                $head = [...$imported->head, ...$head];
                $body = [...$imported->body, ...$body];
            } elseif ([] !== $head || self::isImport($statement)) {
                $head = [...$statement, ...$head];
            } else {
                $body = [...$statement, ...$body];
            }
        }

        return new Stylesheet($head, [...$body, ...array_merge(...$rest)], $charset, $hasNamespace);
    }

    /**
     * Contents of an imported file, or null if the import has to stay.
     *
     * @param list<Token>  $statement
     * @param list<string> $ancestors
     */
    private function import(array $statement, bool $hasNamespace, array $ancestors): ?Stylesheet
    {
        if (!$this->inline || $hasNamespace || !self::isImport($statement)) {
            return null;
        }

        $tokens = array_values(array_filter($statement, static fn(Token $token): bool => !$token->isBlank()));
        $keyword = $tokens[0];
        $address = $tokens[1] ?? $keyword;
        $next = 2;

        if ($address->isNamed('url', 'src') && TokenType::String === ($tokens[2]->type ?? null) && ($tokens[3] ?? null)?->is(')')) {
            $address = $tokens[2];
            $next = 4;
        }

        $url = match ($address->type) {
            TokenType::String => Lexer::unescape(substr($address->text, 1, -1)),
            TokenType::Url => Lexer::unescape(Printer::trimUrl($address->text)),
            default => '',
        };

        $wrappers = self::wrappers($tokens[$next] ?? null, $statement);

        if (null === $wrappers || !UrlRewriter::isLocal($url)) {
            return null;
        }

        $path = $this->files->locate(UrlRewriter::split($url)[1], $address->source);

        if (in_array($path, $ancestors, true)) {
            // Browsers ignore circular imports
            return new Stylesheet([], []);
        }

        $source = new Source(Path::read($path), Path::relative($this->files->root, $path), dirname($path), $path);
        $imported = $this->resolve($source, $ancestors);

        if ($imported->hasNamespace || [] !== $wrappers && [] !== $imported->head) {
            return null;
        }

        $body = $imported->body;

        foreach (array_reverse($wrappers) as $wrapper) {
            $body = [
                ...$wrapper,
                $keyword->with('{', TokenType::Delimiter),
                ...$body,
                $keyword->with('}', TokenType::Delimiter),
            ];
        }

        return new Stylesheet($imported->head, $body);
    }

    /**
     * Rules equivalent to the conditions of an import, from outside to inside. Null if they are not known.
     *
     * @param list<Token> $statement
     *
     * @return list<list<Token>>|null
     */
    private static function wrappers(?Token $first, array $statement): ?array
    {
        $position = array_search($first, $statement, true);

        if (null === $first || false === $position) {
            return [];
        }

        $conditions = array_slice($statement, (int) $position);

        if ($conditions[count($conditions) - 1]->is(';')) {
            array_pop($conditions);
        }

        $keyword = $statement[0];
        $layer = $supports = $media = [];

        if ([] !== $conditions && TokenType::Ident === $conditions[0]->type && 'layer' === strtolower($conditions[0]->text)) {
            $layer = [$keyword->with('@layer', TokenType::AtKeyword)];
            $conditions = self::trimStart(array_slice($conditions, 1));
        } elseif ([] !== $conditions && $conditions[0]->isNamed('layer')) {
            [$name, $conditions] = self::splitFunction($conditions);
            $layer = [$keyword->with('@layer', TokenType::AtKeyword), $keyword->with(' ', TokenType::Whitespace), ...$name];
        }

        if ([] !== $conditions && $conditions[0]->isNamed('supports')) {
            [$condition, $conditions] = self::splitFunction($conditions);
            $supports = [
                $keyword->with('@supports', TokenType::AtKeyword),
                $keyword->with(' ', TokenType::Whitespace),
                $keyword->with('(', TokenType::Delimiter),
                ...$condition,
                $keyword->with(')', TokenType::Delimiter),
            ];
        }

        if ([] !== $conditions) {
            if (TokenType::Ident !== $conditions[0]->type && !$conditions[0]->is('(')) {
                return null;
            }

            $media = [$keyword->with('@media', TokenType::AtKeyword), $keyword->with(' ', TokenType::Whitespace), ...$conditions];
        }

        return array_values(array_filter([$media, $supports, $layer], static fn(array $tokens): bool => [] !== $tokens));
    }

    /**
     * @param non-empty-list<Token> $tokens Tokens that start with a function
     *
     * @return array{list<Token>, list<Token>} Arguments, and what follows the function
     */
    private static function splitFunction(array $tokens): array
    {
        $depth = 0;

        foreach ($tokens as $i => $token) {
            $depth += $token->opens() ? 1 : ($token->closes() ? -1 : 0);

            if (0 === $depth) {
                return [array_slice($tokens, 1, $i - 1), self::trimStart(array_slice($tokens, $i + 1))];
            }
        }

        return [array_slice($tokens, 1), []];
    }

    /**
     * @param list<Token> $tokens
     *
     * @return list<Token>
     */
    private static function trimStart(array $tokens): array
    {
        while ([] !== $tokens && $tokens[0]->isBlank()) {
            array_shift($tokens);
        }

        return $tokens;
    }

    /**
     * Top level statements. The blanks and comments before a statement are statements too.
     *
     * @param list<Token> $tokens
     *
     * @return list<non-empty-list<Token>>
     */
    private static function statements(array $tokens): array
    {
        $statements = $current = [];
        $depth = 0;

        foreach ($tokens as $token) {
            if ([] === $current && ($token->isBlank() || TokenType::HtmlComment === $token->type)) {
                if ($token->isBlank()) {
                    $statements[] = [$token];
                }

                continue;
            }

            $current[] = $token;
            $depth += $token->opens() ? 1 : ($token->closes() ? -1 : 0);

            if (0 === $depth && ($token->is('}') || $token->is(';') && TokenType::AtKeyword === $current[0]->type)) {
                $statements[] = $current;
                $current = [];
            }
        }

        if ([] !== $current) {
            if (TokenType::AtKeyword !== $current[0]->type) {
                throw SyntaxException::at('Rule without block', $current[0]->source, $current[0]->offset);
            }

            // Needed if there is something else after this file
            $statements[] = [...$current, $current[0]->with(';', TokenType::Delimiter)];
        }

        return $statements;
    }

    /**
     * @param list<Token> $statement
     */
    private static function firstToken(array $statement): ?Token
    {
        return isset($statement[0]) && !$statement[0]->isBlank() ? $statement[0] : null;
    }

    /**
     * @param list<Token> $statement
     */
    private static function isImport(array $statement): bool
    {
        return isset($statement[0]) && $statement[0]->isNamed('import');
    }

    /**
     * @param list<Token> $statement
     */
    private static function checkCharset(array $statement): void
    {
        foreach ($statement as $token) {
            if (
                TokenType::String === $token->type
                && !in_array(strtolower(substr($token->text, 1, -1)), ['utf-8', 'utf8', 'us-ascii', 'ascii'], true)
            ) {
                throw new UnsupportedException(sprintf('Only UTF-8 is supported, but %s uses %s', $token->source->name, $token->text));
            }
        }
    }
}
