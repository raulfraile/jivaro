<?php

declare(strict_types=1);

namespace Jivaro;

/**
 * Minifies strings. To combine files or generate source maps, use Bundle.
 */
final class Minifier
{
    /**
     * @throws Exception\SyntaxException
     */
    public static function css(string $css): string
    {
        $output = new Output();
        Css\Printer::minify(Css\Lexer::tokenize(new Source($css)), $output);

        return $output->code;
    }

    /**
     * @throws Exception\SyntaxException
     */
    public static function js(string $js): string
    {
        $output = new Output();
        Js\Printer::minify(Js\Lexer::tokenize(new Source($js))->tokens, $output);

        return $output->code;
    }

    /**
     * Also minifies the CSS and JavaScript of the elements <style> and <script>, unless they have errors.
     *
     * @param bool $keepComments Some JavaScript frameworks use comments as markers
     */
    public static function html(string $html, bool $keepComments = false): string
    {
        return new Html\Minifier($html, $keepComments)->minify();
    }
}
