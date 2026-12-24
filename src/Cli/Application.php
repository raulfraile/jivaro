<?php

declare(strict_types=1);

namespace Jivaro\Cli;

use Jivaro\Exception\JivaroException;
use Jivaro\Minifier;

/**
 * Command line tool.
 *
 * @internal
 */
final readonly class Application
{
    private const string HELP = <<<'TEXT'
        Minifies CSS, JavaScript, HTML, SVG, XML and JSON.

        Usage: jivaro [options] [file]

        Without a file, it reads the standard input.

          -o, --output=FILE    Save the result in a file, instead of printing it
          --type=TYPE          css, js, html, svg, xml or json. By default, the extension of the file
          --keep-comments      HTML: do not remove comments
          --keep-metadata      SVG: do not remove the data of design programs
          --remove-spaces      XML: remove the spaces between elements
          -h, --help           Show this help

        TEXT;

    private const array FLAGS = ['keep-comments', 'keep-metadata', 'remove-spaces', 'help'];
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
    private const array WITH_VALUE = ['output', 'type'];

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
        } catch (FileException $exception) {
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
            } elseif (!in_array($name, self::FLAGS, true) || null !== $value) {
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
            'css', 'js', 'json' => [],
            'html' => ['keep-comments'],
            'svg' => ['keep-metadata'],
            'xml' => ['remove-spaces'],
            default => throw new UsageException('Use --type with css, js, html, svg, xml or json.'),
        };

        foreach (array_keys($options) as $option) {
            if (!in_array($option, [...$allowed, 'type', 'output'], true)) {
                throw new UsageException(sprintf('The option --%s can\'t be used with %s.', $option, $type));
            }
        }

        if (count($files) > 1) {
            throw new UsageException('Only one file can be minified each time.');
        }

        $file = $files[0] ?? '-';
        $code = $this->read($file);

        try {
            $code = match ($type) {
                'css' => Minifier::css($code),
                'js' => Minifier::js($code),
                'html' => Minifier::html($code, isset($options['keep-comments'])),
                'svg' => Minifier::svg($code, isset($options['keep-metadata'])),
                'xml' => Minifier::xml($code, isset($options['remove-spaces'])),
                'json' => Minifier::json($code),
            };
        } catch (JivaroException $exception) {
            throw new FileException(('-' === $file ? 'Standard input' : $file).': '.$exception->getMessage(), previous: $exception);
        }

        if (!isset($options['output'])) {
            fwrite($this->output, $code);
        } elseif (false === @file_put_contents($options['output'], $code)) {
            throw new FileException(sprintf('The file "%s" can\'t be written', $options['output']));
        }
    }

    private function read(string $file): string
    {
        $code = '-' === $file ? stream_get_contents($this->input) : (is_file($file) ? @file_get_contents($file) : false);

        if (false === $code) {
            throw new FileException(sprintf('The file "%s" does not exist or can\'t be read', $file));
        }

        return $code;
    }
}
