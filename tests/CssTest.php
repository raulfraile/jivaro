<?php

declare(strict_types=1);

namespace Jivaro\Tests;

use Jivaro\Exception\SyntaxException;
use Jivaro\Minifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CssTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function minifyProvider(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'rule' => ["a {\n  color : red ;\n  top: 0;\n}\n", 'a{color:red;top:0}'];
        yield 'comments' => ['/* a */ a /* b */ { /* c */ top: 0 /* d */ } /* e */', 'a{top:0}'];
        yield 'preserved comments' => ['/*! MIT */ a { top: 0; /*! b */ left: 0 }', '/*! MIT */a{top:0;/*! b */left:0}'];
        yield 'comments that separate' => ['a { margin: 1px/**/2px }', 'a{margin:1px/**/2px}'];
        yield 'strings' => ['a::before { content: "a  { b : c } /* d */" }', 'a::before{content:"a  { b : c } /* d */"}'];
        yield 'descendant with pseudo-class' => ['a :hover, b:hover { top: 0 }', 'a :hover,b:hover{top:0}'];
        yield 'combinators' => ['a > b + c ~ d  e { top: 0 }', 'a>b+c~d e{top:0}'];
        yield 'old unicode range' => ['u + a { top: 0 }', 'u +a{top:0}'];
        yield 'nth-child' => [':nth-child( 2n + 1 ) { top: 0 }', ':nth-child(2n + 1){top:0}'];
        yield 'attributes' => ['[ a = "b" i ] [c] { top: 0 }', '[a="b" i] [c]{top:0}'];
        yield 'calc' => ['a { top: calc( 1px + ( 2px * 3 ) - 4px / 2 ) }', 'a{top:calc(1px + (2px*3) - 4px/2)}'];
        yield 'important' => ['a { top: 0 ! important }', 'a{top:0!important}'];
        yield 'colors' => ['a { color: #FFFFFF; top: #ffffff80; left: #aabbccdd; right: #abcdef }', 'a{color:#FFF;top:#ffffff80;left:#abcd;right:#abcdef}'];
        yield 'ids are not colors' => ['#ffffff { color: red }', '#ffffff{color:red}'];
        yield 'old filters' => [
            "a { filter: progid:DXImageTransform.Microsoft.gradient(startColorstr=#80000000, endColorstr='#ffffff') }",
            "a{filter:progid:DXImageTransform.Microsoft.gradient(startColorstr=#80000000,endColorstr='#ffffff')}",
        ];
        yield 'numbers' => ['a { margin: 0.5px -0.50em +00.5% 10.5px 0px }', 'a{margin:.5px -.50em +.5% 10.5px 0px}'];
        yield 'custom properties' => ['a { --a:  { b : c } ; --b: #ffffff  0.5; --c: ; --d:; }', 'a{--a:{ b : c };--b:#ffffff  0.5;--c: ;--d:}'];
        yield 'media' => ['@media screen and ( min-width : 0.5em ) , print { a { top: 0; } }', '@media screen and (min-width :0.5em),print{a{top:0}}'];
        yield 'media ranges' => ['@media (100px <= width < 200px) { a { top: 0 } }', '@media (100px<=width<200px){a{top:0}}'];
        yield 'supports' => ['@supports not (display: grid) { a { top: 0 } }', '@supports not (display:grid){a{top:0}}'];
        yield 'page' => ['@page :first { margin: 0 }', '@page :first{margin:0}'];
        yield 'nesting' => ['a { top: 0; &:hover { top: 1px; } b:hover { top: 2px } left: 0; }', 'a{top:0;&:hover{top:1px}b:hover{top:2px}left:0}'];
        yield 'statements' => ['@charset "utf-8"; @import "a.css" screen; @layer a, b;', '@charset "utf-8";@import "a.css" screen;@layer a,b;'];
        yield 'urls' => ['a { background: url( a.png ) , url("b c.png") }', 'a{background:url(a.png),url("b c.png")}'];
        yield 'data uris' => ['a { background: url(data:image/png;base64,AA//BB==) }', 'a{background:url(data:image/png;base64,AA//BB==)}'];
        yield 'escapes' => ['.\\31 \\:a  .b { width: 1px\\9; }', '.\\31 \\:a .b{width:1px\\9}'];
        yield 'hacks' => ['a { *width: 1px; _top: 0 }', 'a{*width:1px;_top:0}'];
        yield 'empty rules' => ['a { } @layer b { }', 'a{}@layer b{}'];
        yield 'extra semicolons' => ['a { ; top: 0 ;; left: 0 ; }', 'a{top:0;left:0}'];
        yield 'blocks without end' => ['@media print { a { top: 0', '@media print{a{top:0}}'];
        yield 'HTML comments' => ['<!-- a { top: 0 } -->', 'a{top:0}'];
        yield 'BOM' => ["\u{FEFF}a { top: 0 }", 'a{top:0}'];
        yield 'Unicode' => ['.ñ  .日本 { content: "😀" }', '.ñ .日本{content:"😀"}'];
    }

    #[DataProvider('minifyProvider')]
    public function testMinify(string $css, string $expected): void
    {
        self::assertSame($expected, Minifier::css($css));
        self::assertSame($expected, Minifier::css($expected), 'Minifying twice gives the same result');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errorProvider(): iterable
    {
        yield 'string' => ["a {\n content: 'a\n}", 'Unclosed string in string, line 2'];
        yield 'comment' => ["a {}\n\n/* a", 'Unclosed comment in string, line 3'];
        yield 'brace' => ['a {} }', 'Unexpected "}" in string, line 1'];
        yield 'parenthesis' => ['a { top: calc(1px }', 'Unexpected "}" in string, line 1'];
    }

    #[DataProvider('errorProvider')]
    public function testErrors(string $css, string $message): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage($message);

        Minifier::css($css);
    }
}
