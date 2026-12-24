<?php

declare(strict_types=1);

namespace Jivaro\Svg;

use Jivaro\Exception\JivaroException;
use Jivaro\Exception\SyntaxException;
use Jivaro\Exception\UnsupportedException;
use Jivaro\Minifier as CodeMinifier;
use Jivaro\Source;

/**
 * Minifies SVG files, without changing how they look: shapes are not rounded, merged nor removed.
 *
 * @internal
 */
final class Minifier
{
    private const string NAME = '[^\s/>=<"\'&!?]++';
    private const string ATTRIBUTE = '\s++('.self::NAME.')\s*+=\s*+("[^"<]*+"|\'[^\'<]*+\')';
    private const string TAG = '~\G<('.self::NAME.')((?:'.self::ATTRIBUTE.')*+)\s*+(/?)>~';
    private const string DOCTYPE = '~\G<!DOCTYPE\s(?:[^\[>"\']++|"[^"]*+"|\'[^\']*+\')*+(\[(?:[^\]"\'<]++|"[^"]*+"|\'[^\']*+\'|<!--.*?-->|<)*+\]\s*+)?>~s';

    private const string SVG = 'http://www.w3.org/2000/svg';

    /** Namespaces of design programs, which only they use */
    private const array EDITORS = [
        'http://inkscape.sourceforge.net/DTD/sodipodi-0.dtd',
        'http://krita.org/namespaces/svg/krita',
        'http://ns.adobe.com/AdobeIllustrator/10.0/',
        'http://ns.adobe.com/AdobeSVGViewerExtensions/3.0/',
        'http://ns.adobe.com/Extensibility/1.0/',
        'http://ns.adobe.com/Flows/1.0/',
        'http://ns.adobe.com/GenericCustomNamespace/1.0/',
        'http://ns.adobe.com/Graphs/1.0/',
        'http://ns.adobe.com/ImageReplacement/1.0/',
        'http://ns.adobe.com/SaveForWeb/1.0/',
        'http://ns.adobe.com/Variables/1.0/',
        'http://ns.adobe.com/XPath/1.0/',
        'http://schemas.microsoft.com/visio/2003/SVGExtensions/',
        'http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd',
        'http://taptrix.com/vectorillustrator/svg_extensions',
        'http://www.bohemiancoding.com/sketch/ns',
        'http://www.figma.com/figma/ns',
        'http://www.inkscape.org/namespaces/inkscape',
        'http://www.serif.com/',
        'http://www.vector.evaxdesign.sk',
    ];

    /** Namespaces used in <metadata>, not needed if nothing else uses them */
    private const array METADATA = [
        'http://creativecommons.org/ns#',
        'http://purl.org/dc/elements/1.1/',
        'http://web.resource.org/cc/',
        'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
    ];

    /** Elements whose text can be shown, or read by assistive technologies */
    private const array WITH_TEXT = ['text', 'title', 'desc', 'style', 'script', 'foreignObject', 'metadata', 'flowRoot'];

    private int $offset = 0;

    /** @var array<int, string> */
    private array $output = [];

    /** @var list<Element> */
    private array $open = [];

    /** Number of open elements when the one being removed was found */
    private ?int $removed = null;

    /** @var array<int, string> Prefixes of the declarations that could be unnecessary, by index of the output */
    private array $declarations = [];

    /** @var array<string, string> Entities declared in the document */
    private array $entities = [];

    /** Index of the output with the document type */
    private ?int $doctype = null;

    private bool $hasRoot = false;

    private function __construct(private readonly Source $source, private readonly bool $keepMetadata) {}

    public static function minify(Source $source, bool $keepMetadata): string
    {
        return new self($source, $keepMetadata || self::dependsOnStructure($source->code))->run();
    }

    /**
     * Whether removing an element or an attribute could affect the others, because of scripts or selectors.
     */
    private static function dependsOnStructure(string $code): bool
    {
        if (1 === preg_match('~<(?:[\w\-]+:)?script\b|<\?xml-stylesheet|\son[a-z]+\s*=~i', $code)) {
            return true;
        }

        preg_match_all('~<(?:[\w\-]+:)?style\b[^>]*+>(.*?)</~s', $code, $match);

        return array_any($match[1], static fn(string $css): bool => 1 === preg_match(
            '~[+\~]|:(?:nth|first|last|only|empty|has|not)|\[|\\\\:|\|~',
            $css,
        ));
    }

    private function run(): string
    {
        $code = $this->source->code;
        $length = strlen($code);

        while ($this->offset < $length) {
            if ('<' !== $code[$this->offset]) {
                $this->text(substr($code, $this->offset, strcspn($code, '<', $this->offset)));
            } elseif (1 === preg_match('~\G<!--.*?-->~s', $code, $match, 0, $this->offset)) {
                $this->add(str_starts_with($match[0], '<!--!') ? $match[0] : '', strlen($match[0]));
            } elseif (1 === preg_match('~\G<!\[CDATA\[.*?\]\]>~s', $code, $match, 0, $this->offset) && [] !== $this->open) {
                $this->add($match[0], strlen($match[0]));
            } elseif (1 === preg_match('~\G<\?.*?\?>~s', $code, $match, 0, $this->offset)) {
                $this->instruction($match[0]);
            } elseif (1 === preg_match(self::DOCTYPE, $code, $match, 0, $this->offset) && !$this->hasRoot) {
                $this->doctype($match[0], $match[1] ?? '');
            } elseif (1 === preg_match('~\G</('.self::NAME.')\s*+>~', $code, $match, 0, $this->offset)) {
                $this->close($match[1], strlen($match[0]));
            } elseif (1 === preg_match(self::TAG, $code, $match, 0, $this->offset) && ([] !== $this->open || !$this->hasRoot)) {
                $this->open($match[1], $match[2], '/' === $match[5], strlen($match[0]));
            } else {
                throw $this->error('Unexpected "<"');
            }
        }

        if ([] !== $this->open || !$this->hasRoot) {
            throw $this->error([] === $this->open ? 'Missing root element' : sprintf('Missing "</%s>"', $this->current()?->name));
        }

        return $this->join();
    }

    private function join(): string
    {
        $code = implode('', $this->output);

        foreach ($this->declarations as $index => $prefix) {
            if (!str_contains($code, $prefix.':')) {
                $this->output[$index] = '';
            }
        }

        if (null !== $this->doctype) {
            // It is needed only if its entities are still used
            $doctype = $this->output[$this->doctype];
            $this->output[$this->doctype] = '';

            if (1 === preg_match('/&(?!(?:amp|lt|gt|quot|apos|#[0-9]+|#x[0-9a-fA-F]+);)/', implode('', $this->output))) {
                $this->output[$this->doctype] = $doctype;
            }
        }

        return implode('', $this->output);
    }

    private function text(string $text): void
    {
        $isBlank = '' === trim($text, " \t\r\n");

        if (!$isBlank && [] === $this->open) {
            throw $this->error('Unexpected text');
        }

        $this->add($isBlank && true !== $this->current()?->keepsText ? '' : $text, strlen($text));
    }

    private function instruction(string $instruction): void
    {
        $isDeclaration = 1 === preg_match('/^<\?xml\s/', $instruction);

        if ($isDeclaration && 1 === preg_match('/\sencoding\s*=\s*["\'](?!utf-?8["\']|us-ascii["\'])([^"\']*)/i', $instruction, $match)) {
            throw new UnsupportedException(sprintf('Only UTF-8 is supported, but %s uses %s', $this->source->name, $match[1]));
        }

        // Version 1.0 and UTF-8 are the default values
        $isUnnecessary = $isDeclaration && 1 === preg_match('/\sversion\s*=\s*["\']1\.0["\']/', $instruction);
        $this->add($isUnnecessary ? '' : $instruction, strlen($instruction));
    }

    private function doctype(string $doctype, string $subset): void
    {
        $length = strlen($doctype);

        if ('' === $subset) {
            // Browsers do not read the external definition
            $this->add('', $length);

            return;
        }

        preg_match_all('/<!ENTITY\s+([^\s%]+)\s+(?:"([^"]*)"|\'([^\']*)\')\s*>/', $subset, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $this->entities += ['&'.$match[1].';' => $match[3] ?? $match[2] ?? ''];
        }

        if (0 === preg_match('/<!(?!ENTITY\s|--)|%/', $subset)) {
            $this->doctype = count($this->output);
        }

        $this->add($doctype, $length);
    }

    private function open(string $name, string $attributes, bool $isEmpty, int $length): void
    {
        $this->hasRoot = true;
        $parent = $this->current();
        $namespaces = $parent->namespaces ?? [];
        preg_match_all('~'.self::ATTRIBUTE.'~', $attributes, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            if ('xmlns' === $match[1] || str_starts_with($match[1], 'xmlns:')) {
                $namespaces[substr($match[1], 6)] = strtr(substr($match[2], 1, -1), $this->entities);
            }
        }

        [$prefix, $localName] = self::splitName($name);
        $namespace = $namespaces[$prefix] ?? '';
        $isSvg = self::SVG === $namespace || '' === $namespace && '' === $prefix;

        if (null === $this->removed && !$this->keepMetadata && null !== $parent && (
            in_array($namespace, self::EDITORS, true)
            || $isSvg && 'metadata' === $localName && !$this->hasLicense($name, $isEmpty)
        )) {
            $this->removed = count($this->open);
        }

        $this->add('<'.$name);

        foreach ($matches as $match) {
            $this->attribute($match[1], $match[2], $namespaces, $isSvg ? $localName : null);
        }

        $keepsText = true === $parent?->keepsText || !$isSvg || in_array($localName, self::WITH_TEXT, true);
        $element = new Element($name, $namespaces, $isSvg, $keepsText, count($this->output));
        $this->add($isEmpty ? '/>' : '>', $length);

        if ($isEmpty) {
            $this->endRemoval();

            return;
        }

        $this->open[] = $element;

        if ($isSvg && in_array($localName, ['style', 'script'], true)) {
            $this->code($name, $localName, 1 === preg_match('~\stype\s*=\s*["\'](?!text/css["\']|(?:text|application)/(?:java|ecma)script["\'])~', $attributes));
        }
    }

    private function close(string $name, int $length): void
    {
        $element = array_pop($this->open);

        if ($name !== $element?->name) {
            throw $this->error(sprintf('Unexpected "</%s>"', $name));
        }

        if ($element->isSvg && null === $this->removed && $element->end === count($this->output) - 1) {
            $this->output[$element->end] = '/>';
            $this->offset += $length;
        } else {
            $this->add('</'.$name.'>', $length);
        }

        $this->endRemoval();
    }

    /**
     * @param array<string, string> $namespaces
     * @param string|null           $element    Name of the element, if it is of SVG
     */
    private function attribute(string $name, string $value, array $namespaces, ?string $element): void
    {
        [$prefix, $localName] = self::splitName($name);

        if ('xmlns' === $prefix) {
            if (!$this->keepMetadata && null === $this->removed && in_array($namespaces[$localName] ?? '', [...self::EDITORS, ...self::METADATA], true)) {
                $this->declarations[count($this->output)] = $localName;
            }
        } elseif (!$this->keepMetadata && '' !== $prefix && in_array($namespaces[$prefix] ?? '', self::EDITORS, true)) {
            return;
        }

        if ('d' === $name && in_array($element, ['path', 'glyph', 'missing-glyph'], true)
            || 'points' === $name && in_array($element, ['polygon', 'polyline'], true)
        ) {
            $value = $value[0].self::minifyCoordinates(substr($value, 1, -1)).$value[0];
        }

        $this->add(' '.$name.'='.$value);
    }

    /**
     * Removes only separators, so the numbers are the same.
     */
    private static function minifyCoordinates(string $value): string
    {
        if (
            1 !== preg_match('/^[MZLHVCSQTA0-9eE.,+\-\s]*+$/iD', $value)
            // A wrong comma is an error, and the shape is shown only until it
            || 1 === preg_match('/(?:^|[MZLHVCSQTA,])\s*,|,\s*(?:[MZLHVCSQTA]|$)/iD', $value)
        ) {
            return $value;
        }

        return (string) preg_replace(
            ['/\s*+,\s*+|\s++/', '/ ?([MZLHVCSQTA]) ?/i', '/(?<=[0-9.]) (?=-)/', '/^ | $/D'],
            [' ', '$1', '', ''],
            $value,
        );
    }

    /**
     * Contents of <style> or <script>.
     */
    private function code(string $element, string $type, bool $isUnknown): void
    {
        $end = strpos($this->source->code, '</'.$element, $this->offset);
        $contents = substr($this->source->code, $this->offset, (false === $end ? strlen($this->source->code) : $end) - $this->offset);
        $isCdata = 1 === preg_match('~^\s*<!\[CDATA\[((?:(?!\]\]>).)*+)\]\]>\s*$~sD', $contents, $match);
        $code = $isCdata ? $match[1] : $contents;

        if ($isUnknown || !$isCdata && false !== strpbrk($contents, '<&')) {
            return;
        }

        try {
            $code = 'style' === $type ? CodeMinifier::css($code) : CodeMinifier::js($code);
        } catch (JivaroException) {
            return;
        }

        if (!str_contains($code, ']]>')) {
            $this->add(false === strpbrk($code, '<&') ? $code : '<![CDATA['.$code.']]>', strlen($contents));
        }
    }

    private function hasLicense(string $element, bool $isEmpty): bool
    {
        $end = $isEmpty ? false : strpos($this->source->code, '</'.$element, $this->offset);

        return false !== $end && 1 === preg_match(
            '/licen[sc]e|rights|copyright/i',
            substr($this->source->code, $this->offset, $end - $this->offset),
        );
    }

    /**
     * @return array{string, string} Prefix and local name
     */
    private static function splitName(string $name): array
    {
        $parts = explode(':', $name, 2);

        return isset($parts[1]) ? [$parts[0], $parts[1]] : ['', $name];
    }

    private function current(): ?Element
    {
        return $this->open[count($this->open) - 1] ?? null;
    }

    private function endRemoval(): void
    {
        if (count($this->open) === $this->removed) {
            $this->removed = null;
        }
    }

    /**
     * @param int $length Length of the original code
     */
    private function add(string $code, int $length = 0): void
    {
        if (null === $this->removed && '' !== $code) {
            $this->output[] = $code;
        }

        $this->offset += $length;
    }

    private function error(string $message): SyntaxException
    {
        return SyntaxException::at($message, $this->source, $this->offset);
    }
}
