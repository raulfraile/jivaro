<?php

declare(strict_types=1);

namespace Jivaro;

/**
 * Reduces the size of code, without changing its behaviour.
 */
final class Minifier
{
    /**
     * @throws Exception\SyntaxException
     */
    public static function css(string $css): string
    {
        return Css\Printer::minify(self::withoutBom($css));
    }

    /**
     * @throws Exception\SyntaxException
     */
    public static function js(string $js): string
    {
        return Js\Printer::minify(self::withoutBom($js));
    }

    /**
     * Removes only spaces, so numbers and repeated keys are not changed.
     *
     * @throws Exception\SyntaxException
     */
    public static function json(string $json): string
    {
        return Json\Minifier::minify(self::withoutBom($json));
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
        return Svg\Minifier::minify(self::withoutBom($svg), $keepMetadata);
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
        return Xml\Minifier::minify(self::withoutBom($xml), $removeSpaces);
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

    private static function withoutBom(string $code): string
    {
        return str_starts_with($code, "\u{FEFF}") ? substr($code, 3) : $code;
    }
}
