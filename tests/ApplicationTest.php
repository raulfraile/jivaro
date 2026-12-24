<?php

declare(strict_types=1);

namespace Jivaro\Tests;

use Jivaro\Cli\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    private const string FILES = __DIR__.'/files';

    /**
     * @return iterable<string, array{list<string>, string, string}>
     */
    public static function runProvider(): iterable
    {
        yield 'file' => [[self::FILES.'/test.css'], '', '.test{background-color:#fff}'];
        yield 'standard input' => [['--type=js'], 'a ( )', 'a()'];
        yield 'file and standard input' => [[self::FILES.'/test.css', '-'], 'a { }', '.test{background-color:#fff}a{}'];
        yield 'without minifying' => [['--type', 'js', '--no-minify'], 'a ( )', 'a ( )'];
        yield 'HTML' => [['--type=html'], '<p  a>  <!-- b -->', '<p a> '];
        yield 'HTML with comments' => [['--type=html', '--keep-comments'], '<!-- b -->', '<!-- b -->'];
        yield 'JSON' => [['--type=json'], '{ "a" : 1 }', '{"a":1}'];
        yield 'SVG' => [['--type=svg'], '<svg> <metadata/> </svg>', '<svg/>'];
        yield 'SVG with metadata' => [['--type=svg', '--keep-metadata'], '<svg> <metadata/> </svg>', '<svg><metadata/></svg>'];
        yield 'XML' => [['--type=xml'], '<a > <b /> </a>', '<a> <b/> </a>'];
        yield 'XML without spaces' => [['--type=xml', '--remove-spaces'], '<a> <b /> </a>', '<a><b/></a>'];
        yield 'imports' => [['--type=css', '--imports', '--root='.self::FILES], '@import "imports/base.css";', 'body{margin:0}'];
        yield 'embed' => [['--type=css', '--embed=1', '--root', self::FILES], 'a { background: url(img/dot.gif) }', 'a{background:url(img/dot.gif)}'];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('runProvider')]
    public function testRun(array $arguments, string $input, string $expected): void
    {
        self::assertSame([0, $expected, ''], $this->execute($arguments, $input));
    }

    public function testHelp(): void
    {
        [$code, $output] = $this->execute(['-h']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Usage: jivaro', $output);
    }

    public function testSave(): void
    {
        $path = sys_get_temp_dir().'/jivaro-'.bin2hex(random_bytes(6)).'.css';

        self::assertSame([0, '', ''], $this->execute(['-o', $path, '--source-map', self::FILES.'/test.css']));
        self::assertStringStartsWith(".test{background-color:#fff}\n/*# sourceMappingURL=", (string) file_get_contents($path));
        self::assertJson((string) file_get_contents($path.'.map'));

        unlink($path);
        unlink($path.'.map');
    }

    /**
     * @return iterable<string, array{list<string>, int, string}>
     */
    public static function errorProvider(): iterable
    {
        yield 'missing file' => [['missing.css'], 1, 'The file "missing.css" does not exist'];
        yield 'wrong code' => [['--type=js'], 1, 'Missing ")" in string-1.js, line 1'];
        yield 'unknown option' => [['--unknown'], 2, 'Unknown option: --unknown'];
        yield 'option with unexpected value' => [['--imports=a'], 2, 'Unknown option: --imports=a'];
        yield 'option without value' => [['--type'], 2, '--type needs a value'];
        yield 'unknown type' => [['a.txt'], 2, 'Use --type'];
        yield 'option of other type' => [['--type=js', '--imports'], 2, '--imports can\'t be used with js'];
        yield 'source map without file' => [['--type=js', '--source-map'], 2, '--source-map needs --output'];
        yield 'several HTML files' => [['a.html', 'b.html'], 2, 'can\'t be combined'];
        yield 'several JSON files' => [['a.webmanifest', 'b.json'], 2, 'JSON files can\'t be combined'];
        yield 'wrong size' => [['--type=css', '--embed=a'], 2, 'must be a number'];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('errorProvider')]
    public function testErrors(array $arguments, int $expected, string $message): void
    {
        [$code, $output, $errors] = $this->execute($arguments, '(');

        self::assertSame($expected, $code);
        self::assertSame('', $output);
        self::assertStringContainsString($message, $errors);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string, string} Exit code, output and errors
     */
    private function execute(array $arguments, string $input = ''): array
    {
        $streams = [];

        foreach ([$input, '', ''] as $contents) {
            $stream = fopen('php://memory', 'w+');
            self::assertIsResource($stream);
            fwrite($stream, $contents);
            rewind($stream);
            $streams[] = $stream;
        }

        $code = new Application(...$streams)->run($arguments);
        rewind($streams[1]);
        rewind($streams[2]);

        return [$code, (string) stream_get_contents($streams[1]), (string) stream_get_contents($streams[2])];
    }
}
