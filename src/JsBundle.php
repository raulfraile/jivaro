<?php

declare(strict_types=1);

namespace Jivaro;

use Jivaro\Exception\UnsupportedException;
use Jivaro\Js\Lexer;
use Jivaro\Js\Printer;
use Jivaro\Js\Script;
use Jivaro\Js\Token;
use Jivaro\Js\TokenType;

/**
 * Scripts to combine. It is immutable: each method returns a new bundle.
 */
final readonly class JsBundle
{
    /**
     * @internal Use Bundle::js()
     *
     * @param list<Source> $sources
     */
    public function __construct(private array $sources = []) {}

    /**
     * @throws Exception\FileNotFoundException
     */
    public function withFile(string $path): self
    {
        $code = Path::read($path);
        $real = Path::real($path);

        return new self([...$this->sources, new Source($code, $path, dirname($real), $real)]);
    }

    public function withString(string $js): self
    {
        return new self([...$this->sources, new Source($js, sprintf('string-%d.js', count($this->sources) + 1))]);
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

    /**
     * @param \Closure(list<Token>, Output): void $print
     */
    private function process(\Closure $print): Result
    {
        $scripts = array_map(Lexer::tokenize(...), $this->sources);

        if (count($scripts) > 1) {
            foreach ($scripts as $i => $script) {
                if ($script->isModule) {
                    throw new UnsupportedException(sprintf('%s is a module, so it can\'t be combined', $this->sources[$i]->name));
                }
            }
        }

        $output = new Output(true);

        foreach ($scripts as $i => $script) {
            if ($i > 0) {
                // In a different line, because the previous script can end with a comment
                $output->write($scripts[$i - 1]->needsSemicolon() ? "\n;\n" : "\n");
            }

            $tokens = $script->tokens;

            if ($i > 0 && TokenType::Hashbang === ($tokens[0]->type ?? null)) {
                array_shift($tokens);
            }

            $print($tokens, $output);
        }

        return new Result(static fn(): Output => $output, '//# sourceMappingURL=%s');
    }
}
