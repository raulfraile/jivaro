<?php

declare(strict_types=1);

namespace Jivaro\Svg;

use Jivaro\Css\StyleAttribute;
use Jivaro\Exception\JivaroException;
use Jivaro\Minifier as CodeMinifier;
use Jivaro\Xml\Reader;

/**
 * Minifies SVG files, without changing how they look: shapes are not rounded, merged nor removed.
 *
 * @internal
 */
final class Minifier extends Reader
{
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

    private bool $keepMetadata = false;

    private bool $keepStyles = false;

    public static function minify(string $svg, bool $keepMetadata): string
    {
        $minifier = new self($svg);
        $minifier->keepMetadata = $keepMetadata || self::dependsOnStructure($svg);
        $minifier->keepStyles = StyleAttribute::isRead($svg);
        $minifier->read();

        return $minifier->join();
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

    #[\Override]
    protected function text(string $text): void
    {
        $this->add(self::isBlank($text) && true !== $this->current()?->keepsText ? '' : $text, strlen($text));
    }

    #[\Override]
    protected function cdata(string $cdata): void
    {
        $this->add($cdata, strlen($cdata));
    }

    #[\Override]
    protected function instruction(string $instruction, bool $isDeclaration): void
    {
        // Version 1.0 and UTF-8 are the default values
        $isUnnecessary = $isDeclaration && 1 === preg_match('/\sversion\s*=\s*["\']1\.0["\']/', $instruction);
        $this->add($isUnnecessary ? '' : $instruction, strlen($instruction));
    }

    #[\Override]
    protected function doctype(string $doctype, string $subset): void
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

    #[\Override]
    protected function open(string $name, array $attributes, bool $isEmpty, int $length): void
    {
        $parent = $this->current();
        $namespaces = $parent->namespaces ?? [];

        foreach ($attributes as [$attribute, $value]) {
            if ('xmlns' === $attribute || str_starts_with($attribute, 'xmlns:')) {
                $namespaces[substr($attribute, 6)] = strtr(substr($value, 1, -1), $this->entities);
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

        foreach ($attributes as [$attribute, $value]) {
            $this->attribute($attribute, $value, $namespaces, $isSvg ? $localName : null);
        }

        $keepsText = true === $parent?->keepsText || !$isSvg || in_array($localName, self::WITH_TEXT, true);
        $element = new Element($namespaces, $isSvg, $keepsText, count($this->output));
        $this->add($isEmpty ? '/>' : '>', $length);

        if ($isEmpty) {
            $this->endRemoval();

            return;
        }

        $this->open[] = $element;

        if ($isSvg && in_array($localName, ['style', 'script'], true)) {
            $type = array_find($attributes, static fn(array $attribute): bool => 'type' === $attribute[0]);

            if (null === $type || 1 === preg_match('~^.(?:text/css|(?:text|application)/(?:java|ecma)script).$~D', $type[1])) {
                $this->minifyCode($name, $localName);
            }
        }
    }

    #[\Override]
    protected function close(string $name, int $length): void
    {
        $element = array_pop($this->open);

        if (true === $element?->isSvg && null === $this->removed && $element->end === count($this->output) - 1) {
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

        if ('style' === $name && null !== $element && !$this->keepStyles) {
            $value = StyleAttribute::minify($value);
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
    private function minifyCode(string $element, string $type): void
    {
        $end = strpos($this->code, '</'.$element, $this->offset);
        $contents = substr($this->code, $this->offset, (false === $end ? strlen($this->code) : $end) - $this->offset);
        $isCdata = 1 === preg_match('~^\s*<!\[CDATA\[((?:(?!\]\]>).)*+)\]\]>\s*$~sD', $contents, $match);
        $code = $isCdata ? $match[1] : $contents;

        if (!$isCdata && false !== strpbrk($contents, '<&')) {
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
        $end = $isEmpty ? false : strpos($this->code, '</'.$element, $this->offset);

        return false !== $end && 1 === preg_match(
            '/licen[sc]e|rights|copyright/i',
            substr($this->code, $this->offset, $end - $this->offset),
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

    #[\Override]
    protected function add(string $code, int $length = 0): void
    {
        parent::add(null === $this->removed ? $code : '', $length);
    }
}
