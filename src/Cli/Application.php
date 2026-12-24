<?php

declare(strict_types=1);

namespace Jivaro\Cli;

use Jivaro\Bundle;
use Jivaro\Exception\JivaroException;
use Jivaro\Minifier;
use Jivaro\Path;
use Jivaro\Result;

/**
 * Command line tool.
 *
 * @internal
 */
final readonly class Application
{
    private const string HELP = <<<'TEXT'
        Minifies and combines CSS and JavaScript, and minifies HTML, SVG, XML and JSON.

        Usage: jivaro [options] [file...]

        Without files, it reads the standard input.

          -o, --output=FILE    Save the result in a file, instead of printing it
          --type=TYPE          css, js, html, svg, xml or json. By default, the extension of the file
          --source-map         Save a source map next to the output file
          --no-minify          Only combine the files
          --imports            CSS: replace the imports of local files with their contents
          --embed[=BYTES]      CSS: embed images and fonts, up to a size (8192 by default)
          --root=DIR           CSS: directory with all the imported and embedded files
          --keep-comments      HTML: do not remove comments
          --keep-metadata      SVG: do not remove the data of design programs
          --remove-spaces      XML: remove the spaces between elements
          -h, --help           Show this help

        TEXT;

    private const array FLAGS = ['source-map', 'no-minify', 'imports', 'embed', 'keep-comments', 'keep-metadata', 'remove-spaces', 'help'];
    private const array EXTENSIONS = [
        'atom' => 'xml',
        'cjs' => 'js',
        'geojson' => 'json',
        'htm' => 'html',
        'jsonld' => 'json',
        'map' => 'json',
        'mjs' => 'js',
        'rss' => 'xml',
        'webmanifest' => 'json',
        'xsd' => 'xml',
        'xsl' => 'xml',
    ];
    private const array WITH_VALUE = ['output', 'type', 'root'];

    /**
     * @param resource $input
     * @param resource $output
     * @param resource $errors
     */
    public function __construct(private mixed $input, private mixed $output, private mixed $errors) {}

    /**
     * @param list<string> $arguments Without the name of the command
     *
     * @return int Exit code: 1 if the code can't be processed, 2 if the arguments are wrong
     */
    public function run(array $arguments): int
    {
        try {
            [$options, $files] = self::parse($arguments);

            if (isset($options['help'])) {
                fwrite($this->output, self::HELP);

                return 0;
            }

            $this->process($options, $files);

            return 0;
        } catch (UsageException $exception) {
            fwrite($this->errors, $exception->getMessage()."\nRun \"jivaro --help\" to see the options.\n");

            return 2;
        } catch (JivaroException $exception) {
            fwrite($this->errors, $exception->getMessage()."\n");

            return 1;
        }
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{array<string, string>, list<string>} Options and files
     */
    private static function parse(array $arguments): array
    {
        $options = $files = [];

        while (null !== $argument = array_shift($arguments)) {
            if ('--' === $argument) {
                return [$options, [...$files, ...$arguments]];
            }

            if ('-' === $argument || !str_starts_with($argument, '-')) {
                $files[] = $argument;

                continue;
            }

            $argument = match (true) {
                '-h' === $argument => '--help',
                str_starts_with($argument, '-o') => '--output'.('-o' === $argument ? '' : '='.substr($argument, 2)),
                default => $argument,
            };

            [$name, $value] = explode('=', substr($argument, 2), 2) + [1 => null];

            if (in_array($name, self::WITH_VALUE, true)) {
                $value ??= array_shift($arguments);

                if (null === $value || '' === $value) {
                    throw new UsageException(sprintf('The option --%s needs a value.', $name));
                }
            } elseif (!in_array($name, self::FLAGS, true) || null !== $value && 'embed' !== $name) {
                throw new UsageException(sprintf('Unknown option: %s', $argument));
            }

            $options[$name] = $value ?? '';
        }

        return [$options, $files];
    }

    /**
     * @param array<string, string> $options
     * @param list<string>          $files
     */
    private function process(array $options, array $files): void
    {
        $type = strtolower($options['type'] ?? pathinfo($files[0] ?? '', PATHINFO_EXTENSION));
        $type = self::EXTENSIONS[$type] ?? $type;
        $allowed = match ($type) {
            'css' => ['source-map', 'no-minify', 'imports', 'embed', 'root'],
            'js' => ['source-map', 'no-minify'],
            'html' => ['keep-comments'],
            'svg' => ['keep-metadata'],
            'xml' => ['remove-spaces'],
            'json' => [],
            default => throw new UsageException('Use --type with css, js, html, svg, xml or json.'),
        };

        foreach (array_keys($options) as $option) {
            if (!in_array($option, [...$allowed, 'type', 'output'], true)) {
                throw new UsageException(sprintf('The option --%s can\'t be used with %s.', $option, $type));
            }
        }

        if (isset($options['source-map']) && !isset($options['output'])) {
            throw new UsageException('The option --source-map needs --output.');
        }

        if (!in_array($type, ['css', 'js'], true)) {
            if (count($files) > 1) {
                throw new UsageException(sprintf('%s files can\'t be combined.', strtoupper($type)));
            }

            $code = $this->read($files[0] ?? '-');
            $code = match ($type) {
                'html' => Minifier::html($code, isset($options['keep-comments'])),
                'svg' => Minifier::svg($code, isset($options['keep-metadata'])),
                'xml' => Minifier::xml($code, isset($options['remove-spaces'])),
                'json' => Minifier::json($code),
            };

            if (isset($options['output'])) {
                Path::write($options['output'], $code);
            } else {
                fwrite($this->output, $code);
            }

            return;
        }

        $result = $this->bundle($type, $options, [] === $files ? ['-'] : $files);

        if (isset($options['output'])) {
            $result->save($options['output'], isset($options['source-map']));
        } else {
            fwrite($this->output, $result->code);
        }
    }

    /**
     * @param array<string, string> $options
     * @param list<string>          $files
     */
    private function bundle(string $type, array $options, array $files): Result
    {
        if ('js' === $type) {
            $bundle = Bundle::js();
        } else {
            $bundle = Bundle::css($options['root'] ?? null);

            if (isset($options['imports'])) {
                $bundle = $bundle->withImports();
            }

            if (isset($options['embed'])) {
                if ('' !== $options['embed'] && !ctype_digit($options['embed'])) {
                    throw new UsageException('The value of --embed must be a number of bytes.');
                }

                $bundle = $bundle->withEmbeddedFiles('' === $options['embed'] ? 8192 : (int) $options['embed']);
            }
        }

        foreach ($files as $file) {
            $bundle = '-' === $file ? $bundle->withString($this->read($file)) : $bundle->withFile($file);
        }

        return isset($options['no-minify']) ? $bundle->combine() : $bundle->minify();
    }

    private function read(string $file): string
    {
        return '-' === $file ? (string) stream_get_contents($this->input) : Path::read($file);
    }
}
