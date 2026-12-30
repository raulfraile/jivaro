<?php

declare(strict_types=1);

namespace Jivaro\Svg;

use Jivaro\Css\StyleAttribute;
use Jivaro\Exception\JivaroException;
use Jivaro\Html\Minifier as HtmlMinifier;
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

    /** Elements whose contents are HTML, if the image is inside a page */
    private const array WITH_HTML = ['foreignobject', 'desc', 'title'];

    /** Longest address of a namespace that is resolved: the known ones are shorter */
    private const int MAX_NAMESPACE = 100;

    /** @var list<Element> */
    private array $open = [];

    /** @var array<string, string> Address of each prefix in the current element. The default one is "" */
    private array $namespaces = [];

    /** Whether there has been an element that ends <svg> when a browser reads it as HTML */
    private bool $hasHtml = false;

    /** Whether browsers could read the rest as the text of an element such as "<style/>" */
    private bool $isAmbiguous = false;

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

        // It also accepts a style without end, to not read the rest again from each one
        if (false === preg_match_all('~<(?:[\w\-]+:)?style\b[^>]*+>((?:[^<]++|<(?!/))*+)~', $code, $match)) {
            return true;
        }

        return array_any($match[1], static fn(string $css): bool => 1 === preg_match(
            '~[+\~]|:(?:nth|first|last|only|empty|has|not)|\[|\\\\:|\|~',
            $css,
        ));
    }

    private function join(): string
    {
        if ([] !== $this->declarations) {
            preg_match_all('/[\w.\-\x80-\xFF]++(?=:)/', implode('', $this->output), $matches);
            $used = array_flip($matches[0]);

            foreach ($this->declarations as $index => $prefix) {
                if (!isset($used[$prefix]) && 1 === preg_match('/^[\w.\-\x80-\xFF]++$/D', $prefix)) {
                    $this->output[$index] = '';
                }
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
            $value = $match[3] ?? $match[2] ?? '';
            if (strlen($value) <= self::MAX_NAMESPACE) {
                $this->entities += ['&'.$match[1].';' => $value];
            }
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
        $replaced = $this->declareNamespaces($attributes);

        [$prefix, $localName] = self::splitName($name);
        $namespace = $this->namespaces[$prefix] ?? '';
        $isSvg = self::SVG === $namespace || '' === $namespace && '' === $prefix;
        $isMetadata = $isSvg && 'metadata' === $localName;

        // HTML does not distinguish upper and lower case, and it ignores namespaces
        $htmlName = strtolower($name);
        $isRaw = in_array($htmlName, HtmlMinifier::RAW, true);
        $hasHtml = in_array($htmlName, self::WITH_HTML, true);
        $this->hasHtml = $this->hasHtml || !$hasHtml && in_array($htmlName, HtmlMinifier::NOT_FOREIGN, true);
        $this->isAmbiguous = $this->isAmbiguous || $isEmpty && $isRaw && ($this->hasHtml || true === $parent?->hasHtml);

        if (null === $this->removed && !$this->keepMetadata && !$this->isAmbiguous && null !== $parent && !$parent->isRaw && (
            in_array($namespace, self::EDITORS, true)
            || $isMetadata && !$parent->isInMetadata && !$this->hasLicense($name, $isEmpty)
        )) {
            $this->removed = count($this->open);
        }

        $this->add('<'.$name);

        foreach ($attributes as [$attribute, $value]) {
            $this->attribute($attribute, $value, $isSvg ? $localName : null);
        }

        $keepsText = true === $parent?->keepsText || !$isSvg || in_array($localName, self::WITH_TEXT, true);
        $element = new Element(
            isSvg: $isSvg,
            keepsText: $keepsText,
            hasHtml: $hasHtml || true === $parent?->hasHtml,
            isRaw: $isRaw,
            // Browsers ignore "/" in the elements of HTML
            canBeEmpty: $isSvg && !$isRaw && !$this->hasHtml && true !== $parent?->hasHtml,
            isInMetadata: $isMetadata || true === $parent?->isInMetadata,
            replacedNamespaces: $replaced,
            end: count($this->output),
        );
        $this->add($isEmpty ? '/>' : '>', $length);

        if ($isEmpty) {
            $this->restoreNamespaces($replaced);
            $this->endRemoval();

            return;
        }

        $this->open[] = $element;

        if ($isSvg && in_array($localName, ['style', 'script'], true)) {
            $type = array_find($attributes, static fn(array $attribute): bool => 'type' === $attribute[0]);

            if (null === $type || 1 === preg_match('~^.(?:text/css|(?:text|application)/(?:java|ecma)script).$~D', $type[1])) {
                $this->minifyCode($localName);
            }
        }
    }

    #[\Override]
    protected function close(string $name, int $length): void
    {
        $element = array_pop($this->open);

        if (true === $element?->canBeEmpty && null === $this->removed && $element->end === count($this->output) - 1) {
            $this->output[$element->end] = '/>';
            $this->offset += $length;
        } else {
            $this->add('</'.$name.'>', $length);
        }

        $this->restoreNamespaces($element->replacedNamespaces ?? []);
        $this->endRemoval();
    }

    /**
     * A comment with the end of <style> would also end it when a browser reads the image as HTML, so removing it would
     * change where it ends.
     */
    #[\Override]
    protected function keepsComment(string $comment): bool
    {
        return parent::keepsComment($comment)
            || ($this->isAmbiguous || true === $this->current()?->isRaw) && str_contains($comment, '</');
    }

    /**
     * @param list<array{string, string}> $attributes
     *
     * @return array<string, string|null> Previous addresses of the declared prefixes
     */
    private function declareNamespaces(array $attributes): array
    {
        $replaced = [];
        foreach ($attributes as [$attribute, $value]) {
            if ('xmlns' !== $attribute && !str_starts_with($attribute, 'xmlns:')) {
                continue;
            }

            $prefix = substr($attribute, 6);
            if (!array_key_exists($prefix, $replaced)) {
                $replaced[$prefix] = $this->namespaces[$prefix] ?? null;
            }

            $address = substr($value, 1, -1);
            if (str_contains($address, '&') && strlen($address) <= self::MAX_NAMESPACE) {
                $address = strtr($address, $this->entities);
            }
            // A long one is not known, so it does not matter which one it is
            $this->namespaces[$prefix] = substr($address, 0, self::MAX_NAMESPACE + 1);
        }

        return $replaced;
    }

    /**
     * @param array<string, string|null> $replaced
     */
    private function restoreNamespaces(array $replaced): void
    {
        foreach ($replaced as $prefix => $address) {
            if (null === $address) {
                unset($this->namespaces[$prefix]);
            } else {
                $this->namespaces[$prefix] = $address;
            }
        }
    }

    /**
     * @param string|null $element Name of the element, if it is of SVG
     */
    private function attribute(string $name, string $value, ?string $element): void
    {
        [$prefix, $localName] = self::splitName($name);

        if ('xmlns' === $prefix) {
            if (!$this->keepMetadata && null === $this->removed && in_array($this->namespaces[$localName] ?? '', [...self::EDITORS, ...self::METADATA], true)) {
                $this->declarations[count($this->output)] = $localName;
            }
        } elseif (!$this->keepMetadata && '' !== $prefix && in_array($this->namespaces[$prefix] ?? '', self::EDITORS, true)) {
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
     * Contents of <style> or <script>, if they are only text or a CDATA section.
     */
    private function minifyCode(string $type): void
    {
        $contents = substr($this->code, $this->offset, strcspn($this->code, '<', $this->offset));
        $code = $contents;

        if ('</' !== substr($this->code, $this->offset + strlen($contents), 2)) {
            $pattern = '~\G[ \t\r\n]*+<!\[CDATA\[((?:[^\]]++|\](?!\]>))*+)\]\]>[ \t\r\n]*+(?=</)~';
            if (1 !== preg_match($pattern, $this->code, $match, 0, $this->offset)) {
                return;
            }
            [$contents, $code] = $match;

            if (($this->hasHtml || true === $this->current()?->hasHtml) && str_contains($code, '</')) {
                // In HTML it is not a CDATA section, so this could be the end of the element
                return;
            }
        } elseif (str_contains($contents, '&')) {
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
