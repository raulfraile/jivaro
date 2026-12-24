<?php

declare(strict_types=1);

namespace Jivaro;

use Jivaro\Css\ImportResolver;
use Jivaro\Css\Printer;
use Jivaro\Css\Stylesheet;
use Jivaro\Css\Token;
use Jivaro\Css\UrlRewriter;
use Jivaro\Exception\UnsupportedException;

/**
 * Stylesheets to combine. It is immutable: each method returns a new bundle.
 */
final readonly class CssBundle
{
    /**
     * @internal Use Bundle::css()
     *
     * @param list<Source> $sources
     */
    public function __construct(
        private Files $files,
        private array $sources = [],
        private bool $inlineImports = false,
        private ?int $maxEmbeddedBytes = null,
    ) {}

    /**
     * @throws Exception\FileNotFoundException
     */
    public function withFile(string $path): self
    {
        $code = Path::read($path);
        $real = Path::real($path);

        return $this->withSource(new Source($code, $path, dirname($real), $real));
    }

    /**
     * Relative URLs refer to the root directory.
     */
    public function withString(string $css): self
    {
        return $this->withSource(new Source($css, sprintf('string-%d.css', count($this->sources) + 1), $this->files->root));
    }

    /**
     * Replaces the imports of local files with their contents.
     */
    public function withImports(): self
    {
        return new self($this->files, $this->sources, true, $this->maxEmbeddedBytes);
    }

    /**
     * Replaces the addresses of local images and fonts with data URIs.
     *
     * @param int $maxBytes Larger files are not embedded
     */
    public function withEmbeddedFiles(int $maxBytes = 8192): self
    {
        return new self($this->files, $this->sources, $this->inlineImports, $maxBytes);
    }

    /**
     * @throws Exception\JivaroException
     */
    public function minify(): Result
    {
        return $this->process(Printer::minify(...));
    }

    /**
     * Combines without minifying.
     *
     * @throws Exception\JivaroException
     */
    public function combine(): Result
    {
        return $this->process(static function (array $tokens, Output $output): void {
            foreach ($tokens as $token) {
                $output->write($token->text, $token->source, $token->offset);
            }
        });
    }

    private function withSource(Source $source): self
    {
        return new self($this->files, [...$this->sources, $source], $this->inlineImports, $this->maxEmbeddedBytes);
    }

    /**
     * @param \Closure(list<Token>, Output): void $print
     */
    private function process(\Closure $print): Result
    {
        $tokens = $this->tokens();

        if (null !== $this->maxEmbeddedBytes) {
            $tokens = new UrlRewriter($this->files, $this->maxEmbeddedBytes)->embed($tokens);
        }

        $default = $this->sources[0]->directory ?? $this->files->root;

        return new Result(static function (?string $directory) use ($tokens, $print, $default): Output {
            $output = new Output(true);
            $print(UrlRewriter::rebase($tokens, $directory ?? $default), $output);

            return $output;
        }, '/*# sourceMappingURL=%s */');
    }

    /**
     * @return list<Token>
     */
    private function tokens(): array
    {
        $resolver = new ImportResolver($this->files, $this->inlineImports);
        $stylesheets = array_map(static fn(Source $source): Stylesheet => $resolver->resolve($source), $this->sources);

        if (count($stylesheets) > 1 && array_any($stylesheets, static fn(Stylesheet $sheet): bool => $sheet->hasNamespace)) {
            throw new UnsupportedException('A stylesheet with @namespace can\'t be combined, as it would affect the others');
        }

        $charset = array_find($stylesheets, static fn(Stylesheet $sheet): bool => null !== $sheet->charset)?->charset;
        $head = $body = [];

        foreach ($stylesheets as $i => $stylesheet) {
            $head[] = $stylesheet->head;

            if ($i > 0 && isset($stylesheet->body[0])) {
                $body[] = [$stylesheet->body[0]->with("\n", Css\TokenType::Whitespace)];
            }

            $body[] = $stylesheet->body;
        }

        return [
            ...(null === $charset ? [] : [
                $charset->with('@charset'),
                $charset->with(' ', Css\TokenType::Whitespace),
                $charset->with('"UTF-8"', Css\TokenType::String),
                $charset->with(';', Css\TokenType::Delimiter),
            ]),
            ...array_merge(...$head),
            ...array_merge(...$body),
        ];
    }
}
