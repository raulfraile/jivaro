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
     * Removes only spaces, so numbers and repeated keys are not changed.
     *
     * @throws Exception\SyntaxException
     */
    public static function json(string $json): string
    {
        return Json\Minifier::minify(new Source($json));
    }

    /**
     * Shapes are not changed.
     *
     * @param bool $keepMetadata Whether to keep the elements and attributes of design programs, such as Inkscape
     *
     * @throws Exception\SyntaxException
     * @throws Exception\UnsupportedException
     */
    public static function svg(string $svg, bool $keepMetadata = false): string
    {
        return Svg\Minifier::minify(new Source($svg), $keepMetadata);
    }

    /**
     * Removes comments, and spaces inside tags.
     *
     * @param bool $removeSpaces Whether to also remove the spaces between elements, except next to text. It is not safe
     *                           if they are important, for example in XHTML
     *
     * @throws Exception\SyntaxException
     * @throws Exception\UnsupportedException
     */
    public static function xml(string $xml, bool $removeSpaces = false): string
    {
        return Xml\Minifier::minify(new Source($xml), $removeSpaces);
    }

    /**
     * Also minifies the CSS, JavaScript and JSON of the elements <style> and <script>, unless they have errors.
     *
     * @param bool $keepComments Some JavaScript frameworks use comments as markers
     */
    public static function html(string $html, bool $keepComments = false): string
    {
        return new Html\Minifier($html, $keepComments)->minify();
    }
}
