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
        yield 'HTML' => [['--type=html'], '<p  a>  <!-- b -->', '<p a> '];
        yield 'HTML with comments' => [['--type=html', '--keep-comments'], '<!-- b -->', '<!-- b -->'];
        yield 'JSON' => [['--type=json'], '{ "a" : 1 }', '{"a":1}'];
        yield 'SVG' => [['--type=svg'], '<svg> <metadata/> </svg>', '<svg/>'];
        yield 'SVG with metadata' => [['--type=svg', '--keep-metadata'], '<svg> <metadata/> </svg>', '<svg><metadata/></svg>'];
        yield 'XML' => [['--type=xml'], '<a > <b /> </a>', '<a> <b/> </a>'];
        yield 'XML without spaces' => [['--type=xml', '--remove-spaces'], '<a> <b /> </a>', '<a><b/></a>'];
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

        self::assertSame([0, '', ''], $this->execute(['-o', $path, self::FILES.'/test.css']));
        self::assertSame('.test{background-color:#fff}', file_get_contents($path));

        unlink($path);
    }

    /**
     * @return iterable<string, array{list<string>, int, string}>
     */
    public static function errorProvider(): iterable
    {
        yield 'missing file' => [['missing.css'], 1, 'The file "missing.css" does not exist'];
        yield 'wrong code' => [['--type=js'], 1, 'Standard input: Missing ")" on line 1'];
        yield 'unknown option' => [['--unknown'], 2, 'Unknown option: --unknown'];
        yield 'option with unexpected value' => [['--keep-comments=a'], 2, 'Unknown option: --keep-comments=a'];
        yield 'option without value' => [['--type'], 2, '--type needs a value'];
        yield 'unknown type' => [['a.txt'], 2, 'Use --type'];
        yield 'several files' => [['a.html', 'b.html'], 2, 'Only one file'];
        yield 'option of other type' => [['--type=js', '--keep-comments'], 2, '--keep-comments can\'t be used with js'];
        yield 'directory that does not exist' => [['--type=css', '-o', 'missing/a.css', self::FILES.'/test.css'], 1, 'can\'t be written'];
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
