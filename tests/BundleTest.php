<?php

declare(strict_types=1);

namespace Jivaro\Tests;

use Jivaro\Bundle;
use Jivaro\Exception\FileNotFoundException;
use Jivaro\Exception\SyntaxException;
use Jivaro\Exception\UnsupportedException;
use Jivaro\Exception\WriteException;
use Jivaro\Minifier;
use PHPUnit\Framework\TestCase;

final class BundleTest extends TestCase
{
    private const string FILES = __DIR__.'/files';
    private const string GIF = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/jivaro-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[\Override]
    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory.'/*') ?: []);
        rmdir($this->directory);
    }

    public function testCombineCss(): void
    {
        $bundle = Bundle::css()->withFile(self::FILES.'/test.css')->withString('a { top: 0 }');

        self::assertSame('.test{background-color:#fff}a{top:0}', $bundle->minify()->code);
        self::assertSame(".test {\n    background-color: #fff;\n}\n\na { top: 0 }", (string) $bundle->combine());
    }

    public function testBundlesAreImmutable(): void
    {
        $bundle = Bundle::css()->withString('a{}');
        $bundle->withString('b{}');

        self::assertSame('a{}', $bundle->minify()->code);
    }

    public function testEmptyBundles(): void
    {
        self::assertSame('', Bundle::css()->minify()->code);
        self::assertSame('', Bundle::js()->minify()->code);
    }

    public function testImportsMoveToTheBeginning(): void
    {
        $css = Bundle::css()
            ->withString('@charset "utf-8"; @import "//a.test/a.css"; a { top: 0 }')
            ->withString('@layer b; @import "//b.test/b.css"; b { top: 0 }')
            ->minify()->code;

        self::assertSame('@charset "UTF-8";@import "//a.test/a.css";@layer b;@import "//b.test/b.css";a{top:0}b{top:0}', $css);
    }

    public function testInlineImports(): void
    {
        $css = Bundle::css(self::FILES)->withFile(self::FILES.'/imports/main.css')->withImports()->minify()->code;

        self::assertSame(
            '@charset "UTF-8";body{margin:0}'
            .'@media screen and (min-width:100px){@supports (display:grid){@layer theme{.dark{background:url("../img/dot.gif?v=1#x")}}}}'
            .'.main{background:url(../img/dot.gif)}',
            $css,
        );
    }

    public function testImportsKeepTheOrder(): void
    {
        $css = Bundle::css(self::FILES)
            ->withString('@import "imports/base.css"; @import "https://a.test/a.css"; @import "test.css";')
            ->withImports()
            ->minify()->code;

        // The rules of base.css would be after the ones of a.css
        self::assertSame('@import "imports/base.css";@import "https://a.test/a.css";.test{background-color:#fff}', $css);
    }

    public function testImportsWithUnknownConditions(): void
    {
        $css = '@import "test.css" unknown(a);';

        self::assertSame($css, Bundle::css(self::FILES)->withString($css)->withImports()->minify()->code);
    }

    public function testNamespaces(): void
    {
        $css = '@import "test.css";@namespace svg url(http://www.w3.org/2000/svg);svg|a{top:0}';
        $bundle = Bundle::css(self::FILES)->withString($css)->withImports();

        self::assertSame($css, $bundle->minify()->code);

        $this->expectException(UnsupportedException::class);
        $bundle->withString('a{}')->minify();
    }

    public function testMissingImport(): void
    {
        $this->expectException(FileNotFoundException::class);
        Bundle::css(self::FILES)->withString('@import "missing.css";')->withImports()->minify();
    }

    public function testFilesOutsideTheRoot(): void
    {
        $this->expectException(UnsupportedException::class);
        $this->expectExceptionMessage('is outside the root directory');
        Bundle::css(self::FILES)->withString('a { background: url(../../composer.json/../CssTest.php) } @import "../CssTest.php";')
            ->withString('@import "../CssTest.php";')->withImports()->minify();
    }

    public function testOtherCharsets(): void
    {
        $this->expectException(UnsupportedException::class);
        Bundle::css()->withString('@charset "iso-8859-1";')->minify();
    }

    public function testRuleWithoutBlock(): void
    {
        $this->expectException(SyntaxException::class);
        Bundle::css()->withString('a')->withString('b {}')->minify();
    }

    public function testEmbed(): void
    {
        $bundle = Bundle::css(self::FILES)->withString(
            'a{background:url(img/dot.gif),url("/img/dot.gif#a"),url(https://a.test/a.gif),url(#a),image-set("img/dot.gif" 1x)}',
        );

        self::assertSame(
            'a{background:url('.self::GIF.'),url("'.self::GIF.'#a"),url(https://a.test/a.gif),url(#a),image-set("'.self::GIF.'" 1x)}',
            $bundle->withEmbeddedFiles()->minify()->code,
        );
        self::assertStringNotContainsString('data:', $bundle->withEmbeddedFiles(10)->minify()->code);
    }

    public function testEmbeddedSvgIsMinified(): void
    {
        $bundle = Bundle::css(self::FILES)->withString('a{background:url(img/icon.svg)}')->withEmbeddedFiles();
        $uri = static fn(string $svg): string => 'a{background:url(data:image/svg+xml;base64,'.base64_encode($svg).')}';
        $svg = (string) file_get_contents(self::FILES.'/img/icon.svg');

        self::assertSame($uri(Minifier::svg($svg)), $bundle->minify()->code);
        self::assertSame($uri($svg), $bundle->combine()->code);
    }

    public function testSaveAdaptsUrls(): void
    {
        $directory = self::FILES.'/imports/theme';
        $css = 'a{background:url(a.png),url("b%20c.png?d#e"),url(/f.png),url(data:,g)}';
        file_put_contents($this->directory.'/a.css', $css);

        $result = Bundle::css()->withFile($this->directory.'/a.css')->minify();
        self::assertSame($css, $result->code);

        mkdir($this->directory.'/sub');
        $result->save($this->directory.'/sub/b.css');
        $saved = file_get_contents($this->directory.'/sub/b.css');
        unlink($this->directory.'/sub/b.css');
        rmdir($this->directory.'/sub');

        self::assertSame('a{background:url(../a.png),url("../b%20c.png?d#e"),url(/f.png),url(data:,g)}', $saved);
    }

    public function testCombineJs(): void
    {
        $bundle = Bundle::js()
            ->withString("#!/usr/bin/env node\nvar a = 1 // b")
            ->withString("#!/usr/bin/env node\n(function () {})();")
            ->withString('c ()');

        self::assertSame("#!/usr/bin/env node\nvar a=1\n;\n(function(){})();\nc()", $bundle->minify()->code);
        self::assertStringContainsString("var a = 1 // b\n;\n", $bundle->combine()->code);
    }

    public function testModulesCanNotBeCombined(): void
    {
        $module = Bundle::js()->withString('import a from "a"; import ( "b" )');
        self::assertSame('import a from"a";import("b")', $module->minify()->code);
        self::assertSame("import('a')\n;\na", Bundle::js()->withString("import('a')")->withString('a')->minify()->code);

        $this->expectException(UnsupportedException::class);
        $this->expectExceptionMessage('string-1.js is a module');
        $module->withString('a')->minify();
    }

    public function testSourceMap(): void
    {
        file_put_contents($this->directory.'/a.js', "// ñ\nlet a =\n  '😀' + b\n");

        $bundle = Bundle::js()->withFile($this->directory.'/a.js')->withString('c ( )');
        $bundle->minify()->save($this->directory.'/a b.js', sourceMap: true);

        self::assertSame("let a='😀'+b\n;\nc()\n//# sourceMappingURL=a%20b.js.map", file_get_contents($this->directory.'/a b.js'));
        self::assertSame([
            'version' => 3,
            'file' => 'a b.js',
            'sources' => ['a.js', 'string-2.js'],
            'sourcesContent' => ["// ñ\nlet a =\n  '😀' + b\n", 'c ( )'],
            'names' => [],
            // Columns are UTF-16 units: the emoji uses two
            'mappings' => 'AACA,IAAI,CAAE,CACJ,IAAK,CAAE;;ACFT,CAAE,CAAE',
        ], json_decode((string) file_get_contents($this->directory.'/a b.js.map'), true));
    }

    public function testMissingFile(): void
    {
        $this->expectException(FileNotFoundException::class);
        Bundle::js()->withFile('missing.js');
    }

    public function testSaveInMissingDirectory(): void
    {
        $this->expectException(WriteException::class);
        Bundle::js()->minify()->save($this->directory.'/missing/a.js');
    }
}
