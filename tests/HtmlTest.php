<?php

declare(strict_types=1);

namespace Jivaro\Tests;

use Jivaro\Minifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function minifyProvider(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'spaces' => ["<p>  a \t b </p>  <p>c</p>", '<p> a b </p> <p>c</p>'];
        yield 'line breaks' => ["<p>\n  a\n  b</p>", "<p>\na\nb</p>"];
        yield 'non-breaking spaces' => ["a\u{A0}\u{A0}b", "a\u{A0}\u{A0}b"];
        yield 'comments' => ['a <!-- b --> c<!---->d', 'a cd'];
        yield 'comments that separate a tag' => ['<<!-- a --><!-- b -->script>c<<!-- d -->/script>', '<<!---->script>c<<!---->/script>'];
        yield 'comments that separate an entity' => ['&<!-- a -->lt; &#6<!-- b -->0; &l<!-- c -->t; & <!-- d -->lt;', '&<!---->lt; &#6<!---->0; &l<!---->t; & lt;'];
        yield 'conditional comments' => ['<!--[if IE]>  <p>  <![endif]--> <!--! a -->', '<!--[if IE]>  <p>  <![endif]--> <!--! a -->'];
        yield 'head' => [
            "<!DOCTYPE html>\n<html>\n<head>\n  <meta charset=utf-8>\n  <title> a  b </title>\n</head>\n<body>\n  a\n</body>\n</html>\n",
            "<!DOCTYPE html><html><head><meta charset=utf-8><title> a  b </title></head><body>\na\n</body>\n</html>\n",
        ];
        yield 'tables' => [
            '<table> <tr> <td> a </td> <td>b</td> </tr> <tr> </tr> </table> c',
            '<table><tr> <td> a </td> <td>b</td> </tr><tr></tr></table> c',
        ];
        yield 'attributes' => ["<a  href = 'b  c'\n  d  e=f  >g</a >", "<a href='b  c' d e=f>g</a>"];
        yield 'unquoted value before a slash' => ['<br  a=b /><br  a="b"  />', '<br a=b /><br a="b"/>'];
        yield 'attributes with ">"' => ['<a b="c > d"  e>f</a>', '<a b="c > d" e>f</a>'];
        yield 'inline styles' => ['<p style=" color : #ffffff ; top: 0.5px; "  STYLE=\'content: "a  b" ; \'>', '<p style="color:#fff;top:.5px" STYLE=\'content:"a  b"\'>'];
        yield 'inline styles with entities' => ['<p style="font: &quot;a&quot; ;">', '<p style="font: &quot;a&quot; ;">'];
        yield 'inline styles with templates' => ['<p style="color: {{ a }};">', '<p style="color: {{ a }};">'];
        yield 'wrong inline styles' => ['<p style="a: ) ;">', '<p style="a: ) ;">'];
        yield 'inline styles used by selectors' => ['<style>[style*="top: 0"]{left:0}</style><p style="top: 0">', '<style>[style*="top: 0"]{left:0}</style><p style="top: 0">'];
        yield 'preformatted' => ['<pre>  a  <b>  c  </b> <!-- d --></pre>  e', '<pre>  a  <b>  c  </b> <!-- d --></pre> e'];
        yield 'textarea' => ['<textarea>  a  <!-- b --></textarea>', '<textarea>  a  <!-- b --></textarea>'];
        yield 'white-space' => ['<p style="white-space: pre">  a  <p>  b  </p>  </p>  c', '<p style="white-space:pre">  a  <p>  b  </p>  </p> c'];
        yield 'noscript' => ['<noscript><!-- </noscript>  a', '<noscript><!-- </noscript> a'];
        yield 'styles' => ['<style> a { top: 0 } </style>', '<style>a{top:0}</style>'];
        yield 'scripts' => ['<script> a ( "<b>" ) </script><script type="module"> a ( ) </script>', '<script>a("<b>")</script><script type="module">a()</script>'];
        yield 'data' => ['<script type="application/json"> { "a" : 1 } </script>', '<script type="application/json">{"a":1}</script>'];
        yield 'templates' => ['<script type="text/template"> { "a" : 1 } </script>', '<script type="text/template"> { "a" : 1 } </script>'];
        yield 'wrong data' => ['<script type="application/ld+json"> { a } </script>', '<script type="application/ld+json"> { a } </script>'];
        yield 'wrong scripts' => ['<script> a ( </script> b', '<script> a ( </script> b'];
        yield 'scripts in comments' => ['<script><!-- a ( ) //--></script>  b', '<script><!-- a ( ) //--></script> b'];
        yield 'nested scripts' => ['<script><!-- <script> </script>  a --></script>  b', '<script><!-- <script> </script>  a --></script> b'];
        yield 'scripts with empty comments' => ['<script><!--><script></script>  a', '<script><!--><script></script> a'];
        yield 'SVG' => ['<svg><style> a &gt; b { top: 0 } </style><style/>  a</svg>', '<svg><style> a &gt; b { top: 0 } </style><style/> a</svg>'];
        yield 'ambiguous self-closing elements' => ['<svg>  <p><style/>  <!-- </style> -->', '<svg> <p><style/>  <!-- </style> -->'];
        yield 'ambiguous elements in SVG' => ['<svg>  <style><!--</style>  <!-- a -->', '<svg> <style><!--</style>  <!-- a -->'];
        yield 'CDATA in styles of SVG' => ['<svg>  <style><![CDATA[a<b]]></style>  <!-- a --></svg>', '<svg> <style><![CDATA[a<b]]></style> </svg>'];
        yield 'ambiguous elements in <select>' => ['<select>  <style/>  <!-- a -->', '<select> <style/>  <!-- a -->'];
        yield 'after <select>' => ['<select>  <!-- a --></select><style> a { } </style>', '<select> </select><style>a{}</style>'];
        yield 'vertical tab in the name of a tag' => ["<a\x0Bonclick=b  c>", "<a\x0Bonclick=b c>"];
        yield 'vertical tab in the name of an attribute' => ["<a b\x0Bonclick=c>", "<a b\x0Bonclick=c>"];
        yield 'vertical tab in a value' => ["<a  title=b\x0Bonclick=c>", "<a title=b\x0Bonclick=c>"];
        yield 'vertical tab after the name of the end' => ["<style>a { }</style\x0B></style>", "<style>a { }</style\x0B></style>"];
        yield 'attribute that starts with "="' => ['<a  ="><style>" ><!--</style>--><img title="</style><b>">', '<a ="><style>" ><!--</style>--><img title="</style><b>">'];
        yield 'attribute that starts with "=" after a value' => ['<a b="c"="><!-- " -->  <b>', '<a b="c" ="> <b>'];
        yield 'quote without end in the end of an element' => ["<a>  </a b='  <img>", "<a> </a b='  <img>"];
        yield 'value without quotes that ends in "/"' => ['<svg a=b/><style>/*<a title="*/ a { } </style><b>', '<svg a=b/><style>/*<a title="*/ a { } </style><b>'];
        yield '"/" before a space' => ['<svg / ><g / a/></svg>', '<svg><g a/></svg>'];
        yield 'marks' => ['<?>  <p>  a <?>  <!-- b --></p>', '<?> <p> a <?> </p>'];
        yield 'tags in templates' => ['a  <% <textarea> %>  <!-- </textarea> -->', 'a <% <textarea> %>  <!-- </textarea> -->'];
        yield 'text with "<"' => ['1 <  2 <3', '1 < 2 <3'];
        yield 'tag without end' => ['a  <b  c="d', 'a <b  c="d'];
        yield 'inline styles read by scripts' => ['<script>a.getAttribute(b["c"]||"style")</script><p style="top: 0">', '<script>a.getAttribute(b["c"]||"style")</script><p style="top: 0">'];
        yield 'PHP without end' => ['<?a>  b  <?c>  d', '<?a> b <?c> d'];
        yield 'other templates' => ['<%  a  %>  <%  b  %>  <%  c', '<%  a  %> <%  b  %> <% c'];
        yield 'CDATA' => ['<svg><![CDATA[  a  ]]>  <![CDATA[  >  ]]></svg>', '<svg><![CDATA[  a  ]]> <![CDATA[  >  ]]></svg>'];
        yield 'PHP' => ['<p>  <?= $a  -> b ?>  </p>', '<p> <?= $a  -> b ?> </p>'];
    }

    #[DataProvider('minifyProvider')]
    public function testMinify(string $html, string $expected): void
    {
        self::assertSame($expected, Minifier::html($html));
        self::assertSame($expected, Minifier::html($expected), 'Minifying twice gives the same result');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function repeatedProvider(): iterable
    {
        yield 'instructions' => ['<?a>'];
        yield 'templates' => ['<%a>'];
        yield 'calls' => ['Attribute('];
        yield 'nested scripts' => ['<script><!--<script></script >--></script>'];
    }

    /**
     * With a quadratic search, each one needs several minutes.
     */
    #[DataProvider('repeatedProvider')]
    public function testTimeIsLinear(string $code): void
    {
        $html = str_repeat($code, 200_000);
        $start = hrtime(true);

        self::assertSame($html, Minifier::html($html));
        self::assertLessThan(20, (hrtime(true) - $start) / 1e9);
    }

    public function testKeepComments(): void
    {
        self::assertSame('a <!-- b --> c', Minifier::html('a  <!-- b -->  c', keepComments: true));
    }
}
