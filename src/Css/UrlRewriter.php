<?php

declare(strict_types=1);

namespace Jivaro\Css;

use Jivaro\Exception\JivaroException;
use Jivaro\Files;
use Jivaro\Minifier;
use Jivaro\Path;

/**
 * Changes the addresses of a stylesheet: embeds files, and adapts relative URLs to another directory.
 *
 * @internal
 */
final class UrlRewriter
{
    private const array MIME_TYPES = [
        'avif' => 'image/avif',
        'bmp' => 'image/bmp',
        'cur' => 'image/x-icon',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'jpeg' => 'image/jpeg',
        'jpg' => 'image/jpeg',
        'otf' => 'font/otf',
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
        'ttf' => 'font/ttf',
        'webp' => 'image/webp',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
    ];

    /**
     * @param list<Token> $tokens
     * @param int         $maxBytes Larger files are not embedded
     *
     * @return list<Token>
     */
    public static function embed(array $tokens, Files $files, int $maxBytes, bool $minifySvg): array
    {
        return self::replace($tokens, static function (string $url, Token $token, bool $isImport) use ($files, $maxBytes, $minifySvg): ?string {
            $path = self::path($url);
            $mimeType = self::MIME_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;

            if ($isImport || null === $mimeType || !self::isLocal($url)) {
                return null;
            }

            $contents = Path::read($files->locate($path, $token->source));

            if (strlen($contents) > $maxBytes) {
                return null;
            }

            if ($minifySvg && 'image/svg+xml' === $mimeType) {
                try {
                    $contents = Minifier::svg($contents);
                } catch (JivaroException) {
                    // It is embedded as it is
                }
            }

            return 'data:'.$mimeType.';base64,'.base64_encode($contents).strstr($url, '#');
        });
    }

    /**
     * @param list<Token> $tokens
     * @param string      $directory Absolute directory of the stylesheet that will contain the tokens
     *
     * @return list<Token>
     */
    public static function rebase(array $tokens, string $directory): array
    {
        return self::replace($tokens, static function (string $url, Token $token) use ($directory): ?string {
            $from = $token->source->directory;

            if (null === $from || $from === $directory || !self::isLocal($url) || str_starts_with($url, '/')) {
                return null;
            }

            $path = self::path($url);

            if ('' === $path) {
                return null;
            }

            return Path::normalize(Path::toUrl(Path::relative($directory, $from)).'/'.$path)
                .(str_ends_with($path, '/') ? '/' : '')
                .substr($url, strlen($path));
        });
    }

    /**
     * Whether a URL refers to a file of the site: not to other servers, data URIs or fragments.
     */
    public static function isLocal(string $url): bool
    {
        return !preg_match('~^(?:$|#|\?|//|[a-z][a-z0-9+.\-]*:)~i', $url);
    }

    /**
     * Path of a URL, without query nor fragment.
     */
    public static function path(string $url): string
    {
        return substr($url, 0, strcspn($url, '?#'));
    }

    /**
     * @param list<Token>                           $tokens
     * @param callable(string, Token, bool):?string $callback Receives the URL, the token and whether it is an import
     *
     * @return list<Token>
     */
    private static function replace(array $tokens, callable $callback): array
    {
        /** @var list<Token> $functions */
        $functions = [];
        $previous = null;
        $atRule = null;

        foreach ($tokens as $i => $token) {
            if ($token->isBlank()) {
                continue;
            }

            $function = end($functions) ?: null;
            $isImport = true === $atRule?->isNamed('import');
            $isUrl = TokenType::Url === $token->type || TokenType::String === $token->type && (
                true === $function?->isNamed('image-set', '-webkit-image-set')
                || true === $function?->isNamed('url', 'src') && $previous === $function
                || $isImport && $previous === $atRule
            );

            if ($isUrl && true !== $atRule?->isNamed('namespace')) {
                $isQuoted = TokenType::String === $token->type;
                $url = $callback(Lexer::unescape($token->contents()), $token, $isImport);

                if (null !== $url) {
                    $needsQuotes = $isQuoted || 1 === preg_match('/["\'()\\\\\s\x00-\x1F\x7F]/', $url);
                    $text = $needsQuotes ? Lexer::quote($url) : $url;
                    $tokens[$i] = $token->with($isQuoted ? $text : 'url('.$text.')');
                }
            }

            if ($token->opens()) {
                $functions[] = $token;
            } elseif ($token->closes()) {
                array_pop($functions);
            }

            if (TokenType::AtKeyword === $token->type) {
                $atRule = $token;
            } elseif ($token->is(';', '{', '}')) {
                $atRule = null;
            }

            $previous = $token;
        }

        return $tokens;
    }
}
