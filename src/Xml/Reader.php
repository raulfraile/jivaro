<?php

declare(strict_types=1);

namespace Jivaro\Xml;

use Jivaro\Exception\SyntaxException;
use Jivaro\Exception\UnsupportedException;

/**
 * Reads the parts of an XML document in order, checking its structure.
 *
 * @internal
 */
abstract class Reader
{
    private const string NAME = '[^\s/>=<"\'&!?]++';
    private const string ATTRIBUTE = '\s++('.self::NAME.')\s*+=\s*+("[^"<]*+"|\'[^\'<]*+\')';
    private const string TAG = '~\G<('.self::NAME.')((?:'.self::ATTRIBUTE.')*+)\s*+(/?)>~';
    private const string DOCTYPE = '~\G<!DOCTYPE\s(?:[^\[>"\']++|"[^"]*+"|\'[^\']*+\')*+(\[(?:[^\]"\'<]++|"[^"]*+"|\'[^\']*+\'|<!--.*?-->|<\?.*?\?>|<)*+\]\s*+)?>~s';

    protected int $offset = 0;

    /** @var array<int, string> */
    protected array $output = [];

    /** @var list<string> Names of the open elements */
    private array $names = [];

    private bool $hasRoot = false;

    final protected function __construct(protected readonly string $code) {}

    abstract protected function text(string $text): void;

    abstract protected function cdata(string $cdata): void;

    /**
     * @param bool $isDeclaration Whether it is the XML declaration
     */
    abstract protected function instruction(string $instruction, bool $isDeclaration): void;

    /**
     * @param string $subset Definitions between brackets
     */
    abstract protected function doctype(string $doctype, string $subset): void;

    /**
     * @param list<array{string, string}> $attributes Names, and values with quotes
     * @param int                         $length     Length of the tag
     */
    abstract protected function open(string $name, array $attributes, bool $isEmpty, int $length): void;

    abstract protected function close(string $name, int $length): void;

    final protected function read(): void
    {
        $code = $this->code;
        $length = strlen($code);

        if (str_starts_with($code, "\xFF\xFE") || str_starts_with($code, "\xFE\xFF")) {
            throw $this->unsupported('UTF-16');
        }

        while ($this->offset < $length) {
            if ('<' !== $code[$this->offset]) {
                $text = substr($code, $this->offset, strcspn($code, '<', $this->offset));

                if ([] === $this->names && !self::isBlank($text)) {
                    throw $this->error('Unexpected text');
                }

                $this->text($text);
            } elseif (1 === preg_match('~\G<!--.*?-->~s', $code, $match, 0, $this->offset)) {
                // "]]>" is not allowed in the text, so "]]<!-- -->>" needs the comment
                $comment = $this->offset > 0 && ']' === $code[$this->offset - 1] ? '<!---->' : '';
                $this->add(str_starts_with($match[0], '<!--!') ? $match[0] : $comment, strlen($match[0]));
            } elseif (1 === preg_match('~\G<!\[CDATA\[.*?\]\]>~s', $code, $match, 0, $this->offset) && [] !== $this->names) {
                $this->cdata($match[0]);
            } elseif (1 === preg_match('~\G<\?.*?\?>~s', $code, $match, 0, $this->offset)) {
                $isDeclaration = 1 === preg_match('/^<\?xml\s/', $match[0]);
                $this->checkEncoding($isDeclaration ? $match[0] : '');
                $this->instruction($match[0], $isDeclaration);
            } elseif (1 === preg_match(self::DOCTYPE, $code, $match, 0, $this->offset) && !$this->hasRoot) {
                $this->doctype($match[0], $match[1] ?? '');
            } elseif (1 === preg_match('~\G</('.self::NAME.')\s*+>~', $code, $match, 0, $this->offset)) {
                if (array_pop($this->names) !== $match[1]) {
                    throw $this->error(sprintf('Unexpected "</%s>"', $match[1]));
                }

                $this->close($match[1], strlen($match[0]));
            } elseif (1 === preg_match(self::TAG, $code, $match, 0, $this->offset) && ([] !== $this->names || !$this->hasRoot)) {
                $isEmpty = '/' === $match[5];
                $this->hasRoot = true;

                if (!$isEmpty) {
                    $this->names[] = $match[1];
                }

                $this->open($match[1], self::attributes($match[2]), $isEmpty, strlen($match[0]));
            } else {
                throw $this->error('Unexpected "<"');
            }
        }

        if ([] !== $this->names) {
            throw $this->error(sprintf('Missing "</%s>"', $this->names[count($this->names) - 1]));
        }

        if (!$this->hasRoot) {
            throw $this->error('Missing root element');
        }
    }

    final protected static function isBlank(string $text): bool
    {
        return '' === trim($text, " \t\r\n");
    }

    /**
     * @param int $length Length of the original code
     */
    protected function add(string $code, int $length = 0): void
    {
        if ('' !== $code) {
            $this->output[] = $code;
        }

        $this->offset += $length;
    }

    /**
     * @return list<array{string, string}>
     */
    private static function attributes(string $code): array
    {
        preg_match_all('~'.self::ATTRIBUTE.'~', $code, $matches, PREG_SET_ORDER);

        return array_map(static fn(array $match): array => [$match[1], $match[2]], $matches);
    }

    private function checkEncoding(string $declaration): void
    {
        if (1 === preg_match('/\sencoding\s*=\s*["\'](?!utf-?8["\']|us-ascii["\'])([^"\']*)/i', $declaration, $match)) {
            throw $this->unsupported($match[1]);
        }
    }

    private function unsupported(string $encoding): UnsupportedException
    {
        return new UnsupportedException(sprintf('Only UTF-8 is supported, but the code uses %s', $encoding));
    }

    private function error(string $message): SyntaxException
    {
        return SyntaxException::at($message, $this->code, $this->offset);
    }
}
