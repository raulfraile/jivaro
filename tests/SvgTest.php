<?php

declare(strict_types=1);

namespace Jivaro\Tests;

use Dom\HTMLDocument;
use Jivaro\Exception\SyntaxException;
use Jivaro\Exception\UnsupportedException;
use Jivaro\Minifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SvgTest extends TestCase
{
    private const string INKSCAPE = 'xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape"';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function minifyProvider(): iterable
    {
        yield 'spaces' => ["<svg  a = 'b  c'\n >\n <g > <path /> </g >\n</svg>\n", "<svg a='b  c'><g><path/></g></svg>"];
        yield 'empty elements' => ['<svg><g></g><title></title></svg>', '<svg><g/><title></title></svg>'];
        yield 'prolog' => [
            '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg/>',
            '<svg/>',
        ];
        yield 'comments' => ['<!-- a --><svg><!-- <g> --><!--! MIT --></svg>', '<svg><!--! MIT --></svg>'];
        yield 'text' => ['<svg> <text>  a <tspan> b </tspan> </text> <title> c </title> </svg>', '<svg><text>  a <tspan> b </tspan> </text><title> c </title></svg>'];
        yield 'HTML' => [
            '<svg> <foreignObject> <p xmlns="http://www.w3.org/1999/xhtml"> a <i></i> </p> </foreignObject> </svg>',
            '<svg><foreignObject> <p xmlns="http://www.w3.org/1999/xhtml"> a <i></i> </p> </foreignObject></svg>',
        ];
        yield 'paths' => ['<svg><path d=" M 10 , 20 L -1 -2.5 a 1 1 0 01 1e-5 .5 z "/></svg>', '<svg><path d="M10 20L-1-2.5a1 1 0 01 1e-5 .5z"/></svg>'];
        yield 'wrong paths' => ['<svg><path d="M 1 1 L 2,, 2"/><path d="M , 1"/></svg>', '<svg><path d="M 1 1 L 2,, 2"/><path d="M , 1"/></svg>'];
        yield 'points' => ['<svg><polygon points="0, 1  2,-3"/><g points="0, 1"/></svg>', '<svg><polygon points="0 1 2-3"/><g points="0, 1"/></svg>'];
        yield 'inline styles' => ['<svg style="fill: #ffffff ; stroke:none;"/>', '<svg style="fill:#fff;stroke:none"/>'];
        yield 'styles' => ['<svg><style> a { top: 0 } </style></svg>', '<svg><style>a{top:0}</style></svg>'];
        yield 'styles in CDATA' => ['<svg><style><![CDATA[ a > b { top: 0 } ]]></style></svg>', '<svg><style>a>b{top:0}</style></svg>'];
        yield 'scripts' => ['<svg><script><![CDATA[ a ( b < c ) ]]></script></svg>', '<svg><script><![CDATA[a(b<c)]]></script></svg>'];
        yield 'end of CDATA in scripts' => ['<svg><script><![CDATA[ a[b[0] ] > c ]]></script></svg>', '<svg><script><![CDATA[ a[b[0] ] > c ]]></script></svg>'];
        yield 'other types' => ['<svg><style type="text/less"> a { } </style></svg>', '<svg><style type="text/less"> a { } </style></svg>'];
        yield 'editors' => [
            '<svg '.self::INKSCAPE.' inkscape:version="1"><inkscape:a><g inkscape:b=""/></inkscape:a><g inkscape:label="a" id="b"/></svg>',
            '<svg><g id="b"/></svg>',
        ];
        yield 'metadata' => [
            '<svg xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:title>a</dc:title></metadata></svg>',
            '<svg/>',
        ];
        yield 'license' => [
            '<svg xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:rights>a</dc:rights></metadata></svg>',
            '<svg xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:rights>a</dc:rights></metadata></svg>',
        ];
        yield 'metadata with scripts' => [
            '<svg '.self::INKSCAPE.' onload="a()"><g inkscape:label="a"/></svg>',
            '<svg '.self::INKSCAPE.' onload="a()"><g inkscape:label="a"/></svg>',
        ];
        yield 'metadata with selectors' => [
            '<svg><metadata/><style>g:first-child{top:0}</style></svg>',
            '<svg><metadata/><style>g:first-child{top:0}</style></svg>',
        ];
        yield 'entities of editors' => [
            '<!DOCTYPE svg [ <!ENTITY ai "http://ns.adobe.com/AdobeIllustrator/10.0/"> ]><svg xmlns:i="&ai;" i:a="b"><i:c/></svg>',
            '<svg/>',
        ];
        yield 'used entities' => [
            '<!DOCTYPE svg [ <!ENTITY a "b"> ]><svg><text>&a;</text></svg>',
            '<!DOCTYPE svg [ <!ENTITY a "b"> ]><svg><text>&a;</text></svg>',
        ];
        yield 'default attributes' => [
            '<!DOCTYPE svg [ <!ATTLIST g fill CDATA "red"> ]><svg><g/></svg>',
            '<!DOCTYPE svg [ <!ATTLIST g fill CDATA "red"> ]><svg><g/></svg>',
        ];
    }

    #[DataProvider('minifyProvider')]
    public function testMinify(string $svg, string $expected): void
    {
        self::assertSame($expected, Minifier::svg($svg));
        self::assertSame($expected, Minifier::svg($expected), 'Minifying twice gives the same result');
    }

    /**
     * Images that are safe inside a page, and that would not be if their text was read in another way.
     *
     * @return iterable<string, array{string}>
     */
    public static function insidePageProvider(): iterable
    {
        $image = '<img src="a" onerror="b"/>';

        yield 'empty style in <foreignObject>' => ['<svg><foreignObject><style></style><!--!</style>'.$image.'--></foreignObject></svg>'];
        yield 'empty style in <desc>' => ['<svg><desc><style></style><!--!</style>'.$image.'--></desc></svg>'];
        yield 'upper case' => ['<svg><desc><STYLE></STYLE><!--!</style>'.$image.'--></desc></svg>'];
        yield 'after HTML' => ['<svg><p></p><title></title><!--!</title>'.$image.'--></svg>'];
        yield 'end in a comment' => ['<svg><p></p><style><!--</style>--><!--!</style>'.$image.'--></style></svg>'];
        yield 'end in a comment, after a self-closing style' => ['<svg><p/><style/><!--</style>--><!--!</style>'.$image.'--></svg>'];
        yield 'end in the comments of a CDATA section' => ['<svg><p></p><style><![CDATA[/*</style><!-- */a{content:"</style>'.str_replace('"', '', $image).'"}/*-->*/]]></style></svg>'];
    }

    #[DataProvider('insidePageProvider')]
    public function testInsidePage(string $svg): void
    {
        self::assertCount(0, self::parse($svg)->querySelectorAll('[onerror]'), 'The original is safe');
        self::assertCount(0, self::parse(Minifier::svg($svg))->querySelectorAll('[onerror]'));
    }

    private static function parse(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR);
    }

    public function testVerticalTabIsNotASpace(): void
    {
        $this->expectException(SyntaxException::class);
        Minifier::svg("<svg><a\x0Bonclick=\"b\"/></svg>");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function largeProvider(): iterable
    {
        $namespaces = $declarations = '';
        for ($i = 0; $i < 20_000; ++$i) {
            $namespaces .= '<g xmlns:a'.$i.'="b">';
            $declarations .= ' xmlns:a'.$i.'="http://www.serif.com/"';
        }

        yield 'entities' => ['<!DOCTYPE svg [<!ENTITY a "'.str_repeat('b', 100_000).'">]><svg xmlns:c="'.str_repeat('&a;', 20_000).'"/>'];
        yield 'nested namespaces' => ['<svg>'.$namespaces.str_repeat('</g>', 20_000).'</svg>'];
        yield 'declarations' => ['<svg><g'.$declarations.'/></svg>'];
        yield 'nested styles' => ['<svg>'.str_repeat('<style>', 20_000).str_repeat('</style>', 20_000).'</svg>'];
        yield 'nested metadata' => ['<svg>'.str_repeat('<metadata>', 20_000).'license'.str_repeat('</metadata>', 20_000).'</svg>'];
    }

    #[DataProvider('largeProvider')]
    public function testTimeAndMemoryAreLinear(string $svg): void
    {
        $memory = memory_get_usage();
        memory_reset_peak_usage();
        $start = hrtime(true);
        Minifier::svg($svg);

        self::assertLessThan(1.5, (hrtime(true) - $start) / 1e9);
        self::assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $memory);
    }

    public function testKeepMetadata(): void
    {
        $svg = '<svg '.self::INKSCAPE.'><metadata>a</metadata><g inkscape:label="a"/></svg>';

        self::assertSame($svg, Minifier::svg($svg, keepMetadata: true));
    }

    public function testOtherEncodings(): void
    {
        $this->expectException(UnsupportedException::class);
        Minifier::svg('<?xml version="1.0" encoding="iso-8859-1"?><svg/>');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errorProvider(): iterable
    {
        yield 'empty' => ['', 'Missing root element'];
        yield 'missing end' => ["<svg>\n<g>", 'Missing "</g>" on line 2'];
        yield 'wrong end' => ["<svg>\n<g></svg>", 'Unexpected "</svg>" on line 2'];
        yield 'attribute without quotes' => ['<svg a=b/>', 'Unexpected "<"'];
        yield 'two roots' => ['<svg/><svg/>', 'Unexpected "<"'];
        yield 'text' => ['a<svg/>', 'Unexpected text'];
        yield 'comment without end' => ['<svg><!-- a</svg>', 'Unexpected "<"'];
    }

    #[DataProvider('errorProvider')]
    public function testErrors(string $svg, string $message): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage($message);

        Minifier::svg($svg);
    }
}
