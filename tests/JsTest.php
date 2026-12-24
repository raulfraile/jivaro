<?php

declare(strict_types=1);

namespace Jivaro\Tests;

use Jivaro\Exception\SyntaxException;
use Jivaro\Minifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function minifyProvider(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'function' => ["function f ( a, b ) {\n  return a + b ;\n}\n", 'function f(a,b){return a+b;}'];
        yield 'comments' => ["// a\nlet /* b */ a = 1 ; // c", 'let a=1;'];
        yield 'preserved comments' => ['/*! MIT */ a ( )', '/*! MIT */a()'];
        yield 'license comments' => ["/** @license MIT */\na()\n// @preserve b\nb()", "/** @license MIT */a()\n// @preserve b\nb()"];
        yield 'comments with line breaks' => ["a /*\n*/ b", "a\nb"];
        yield 'strings' => ['a = "b  // c" + \'/* d */\'', 'a="b  // c"+\'/* d */\''];
        yield 'keywords' => ['typeof a in b ; void 0', 'typeof a in b;void 0'];
        yield 'signs' => ['a + +b - -c + ++d - --e - +f', 'a+ +b- -c+ ++d- --e-+f'];
        yield 'numbers' => ['1 .a + 1. .a + 1 in b', '1 .a+1. .a+1 in b'];
        yield 'HTML comments that are not' => ['a < ! --b ; a-- > b', 'a< !--b;a-- >b'];
        yield 'HTML comments' => ["<!-- a\nb ( )\n--> c", "<!-- a\nb()\n--> c"];
        yield 'end of script' => ['a < /script>/ .test ( b )', 'a< /script>/.test(b)'];
        yield 'hashbang' => ["#!/usr/bin/env node\n\na ( )", "#!/usr/bin/env node\na()"];
        yield 'private names' => ["class A { #a = 1 ; has ( b ) { return #a in b } }", 'class A{#a=1;has(b){return #a in b}}'];
        yield 'optional chaining' => ['a ?. b ? .5 : 1', 'a?.b?.5:1'];
        yield 'Unicode spaces' => ["a\u{A0}=\u{2003}'\u{A0}'\u{2028}ñ = 1", "a='\u{A0}'\nñ=1"];

        yield 'line breaks that can be removed' => ["a =\n1 ,\nb\n. c\n&& d ;\n\ne ( )", 'a=1,b.c&&d;e()'];
        yield 'line breaks that are needed' => ["a = b\nc ( )\n( d )\n[ e ]\n++ f", "a=b\nc()\n(d)\n[e]\n++f"];
        yield 'restricted keywords' => ["return\n( a )", "return\n(a)"];
        yield 'variable without value' => ["var a\n( b )", "var a\n(b)"];
        yield 'after blocks' => ["if ( a ) {\n}\nb\nwhile ( c )\nd", "if(a){}b\nwhile(c)d"];
        yield 'after function expressions' => ["a = function ( ) { }\nb", "a=function(){}\nb"];
        yield 'after arrow functions' => ["a = ( ) => { }\nb", "a=()=>{}\nb"];
        yield 'after function declarations' => ["function a ( ) { }\nb", 'function a(){}b'];
        yield 'after objects' => ["a = { b : 1 }\nc", "a={b:1}\nc"];
        yield 'after exports' => ["export { }\na", "export{}\na"];
        yield 'fields of classes' => ["class A {\n  a\n  * b ( ) { }\n  get\n  c\n}", "class A{a\n*b(){}get\nc}"];

        yield 'division' => ['a / b / c', 'a/b/c'];
        yield 'regular expression' => ['a = / [/] " \\/ /g . b', 'a=/ [/] " \\/ /g.b'];
        yield 'division after parentheses' => ['( a ) / 2 / b', '(a)/2/b'];
        yield 'regular expression after a condition' => ['if ( a ) / b "/ . c ( )', 'if(a)/ b "/.c()'];
        yield 'division after a method named as a keyword' => ['a . if ( b ) / 2 / "c"', 'a.if(b)/2/"c"'];
        yield 'regular expression after a block' => ['{ } / a " / . b', '{}/ a " /.b'];
        yield 'division after an object' => ['a = { } / 2 / "b"', 'a={}/2/"b"'];
        yield 'division after a function expression' => ['a = function ( ) { } / 2 / "b"', 'a=function(){}/2/"b"'];
        yield 'regular expression after a function' => ['function a ( ) { } / b " /', 'function a(){}/ b " /'];
        yield 'division after a class expression' => ['a = class { } / 2 / "b"', 'a=class{}/2/"b"'];
        yield 'regular expression after a label' => ['switch ( a ) { case b ? c : d : / " / }', 'switch(a){case b?c:d:/ " /}'];
        yield 'regular expression after a keyword' => ['return / " /', 'return/ " /'];
        yield 'division after a suffix' => ['a ++ / 2 / "b"', 'a++/2/"b"'];
        yield 'regular expression in a loop' => ['for ( a of / " / . b ) ;', 'for(a of/ " /.b);'];
        yield 'regular expression in a generator' => ['function * a ( ) { yield / " / }', 'function*a(){yield/ " /}'];
        yield 'flags' => ['/a/g in b', '/a/g in b'];

        yield 'templates' => ['a = `b  ${ c + `d  ${ { e : 1 } . e }  f` }  // g`', 'a=`b  ${c+`d  ${{e:1}.e}  f`}  // g`'];
        yield 'escapes in templates' => ['`\\` \\${ $ { a }`', '`\\` \\${ $ { a }`'];
    }

    #[DataProvider('minifyProvider')]
    public function testMinify(string $js, string $expected): void
    {
        self::assertSame($expected, Minifier::js($js));
        self::assertSame($expected, Minifier::js($expected), 'Minifying twice gives the same result');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errorProvider(): iterable
    {
        yield 'string' => ["a\n= 'b", 'Unexpected "\'" in string, line 2'];
        yield 'template' => ['`a', 'Unclosed template in string, line 1'];
        yield 'regular expression' => ['a = /b', 'Invalid regular expression in string, line 1'];
        yield 'comment' => ['a /* b', 'Unclosed comment in string, line 1'];
        yield 'missing brace' => ["{\na", 'Missing "}" in string, line 2'];
        yield 'wrong brace' => ['( }', 'Unexpected "}" in string, line 1'];
    }

    #[DataProvider('errorProvider')]
    public function testErrors(string $js, string $message): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage($message);

        Minifier::js($js);
    }
}
