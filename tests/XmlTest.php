<?php

declare(strict_types=1);

namespace Jivaro\Tests;

use Jivaro\Exception\SyntaxException;
use Jivaro\Exception\UnsupportedException;
use Jivaro\Minifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class XmlTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}> Code, and result with and without spaces
     */
    public static function minifyProvider(): iterable
    {
        yield 'tags' => ["<a  b = 'c  d'\n e=\"f\" ><g  /></a >", "<a b='c  d' e=\"f\"><g/></a>", "<a b='c  d' e=\"f\"><g/></a>"];
        yield 'spaces' => ["<a>\n  <b> <c/> </b>\n</a>\n", "<a>\n  <b> <c/> </b>\n</a>", '<a><b><c/></b></a>'];
        yield 'text' => ['<a> b <c/> <d> e </d> </a>', '<a> b <c/> <d> e </d> </a>', '<a> b <c/> <d> e </d> </a>'];
        yield 'CDATA' => ['<a> <![CDATA[ <b> ]]> <c/> </a>', '<a> <![CDATA[ <b> ]]> <c/> </a>', '<a> <![CDATA[ <b> ]]> <c/> </a>'];
        yield 'only spaces' => ['<a> <b> </b> </a>', '<a> <b> </b> </a>', '<a><b> </b></a>'];
        yield 'xml:space' => [
            '<a> <b xml:space="preserve"> <c/> <d xml:space="default"> <e/> </d></b> </a>',
            '<a> <b xml:space="preserve"> <c/> <d xml:space="default"> <e/> </d></b> </a>',
            '<a><b xml:space="preserve"> <c/> <d xml:space="default"><e/></d></b></a>',
        ];
        yield 'comments' => ['<!-- a --><b><!-- <c> --><!--! d --></b>', '<b><!--! d --></b>', '<b><!--! d --></b>'];
        yield 'comments that separate "]]>"' => ['<a>]]<!-- b -->> ]<!-- c -->]></a>', '<a>]]<!---->> ]<!---->]></a>', '<a>]]<!---->> ]<!---->]></a>'];
        yield 'empty elements' => ['<a><b></b></a>', '<a><b/></a>', '<a><b/></a>'];
        yield 'XHTML' => [
            '<html xmlns="http://www.w3.org/1999/xhtml"><p></p><br /></html>',
            '<html xmlns="http://www.w3.org/1999/xhtml"><p></p><br/></html>',
            '<html xmlns="http://www.w3.org/1999/xhtml"><p></p><br/></html>',
        ];
        yield 'prolog' => [
            "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!DOCTYPE a [ <!ENTITY b \"]>\"> ]>\n<?c d?>\n<a>&b;</a>",
            '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE a [ <!ENTITY b "]>"> ]><?c d?><a>&b;</a>',
            '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE a [ <!ENTITY b "]>"> ]><?c d?><a>&b;</a>',
        ];
    }

    #[DataProvider('minifyProvider')]
    public function testMinify(string $xml, string $expected, string $expectedWithoutSpaces): void
    {
        self::assertSame($expected, Minifier::xml($xml));
        self::assertSame($expected, Minifier::xml($expected));
        self::assertSame($expectedWithoutSpaces, Minifier::xml($xml, removeSpaces: true));
        self::assertSame($expectedWithoutSpaces, Minifier::xml($expectedWithoutSpaces, removeSpaces: true));
    }

    public function testOtherEncodings(): void
    {
        $this->expectException(UnsupportedException::class);
        Minifier::xml('<?xml version="1.0" encoding="iso-8859-1"?><a/>');
    }

    public function testUtf16(): void
    {
        $this->expectException(UnsupportedException::class);
        $this->expectExceptionMessage('the code uses UTF-16');
        Minifier::xml("\xFF\xFE<\0a\0/\0>\0");
    }

    public function testErrors(): void
    {
        $this->expectException(SyntaxException::class);
        $this->expectExceptionMessage('Unexpected "</a>" on line 2');
        Minifier::xml("<a>\n<b></a>");
    }
}
