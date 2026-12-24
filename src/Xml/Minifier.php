<?php

declare(strict_types=1);

namespace Jivaro\Xml;

use Jivaro\Source;

/**
 * Minifies any XML document, without knowing the meaning of its elements.
 *
 * @internal
 */
final class Minifier extends Reader
{
    /** @var list<Element> */
    private array $open = [];

    private bool $removeSpaces = false;

    /** Browsers do not understand elements such as "<p/>" if they read the document as HTML */
    private bool $isHtml = false;

    public static function minify(Source $source, bool $removeSpaces): string
    {
        $minifier = new self($source);
        $minifier->removeSpaces = $removeSpaces;
        $minifier->isHtml = str_contains($source->code, 'http://www.w3.org/1999/xhtml');
        $minifier->read();

        return implode('', $minifier->output);
    }

    #[\Override]
    protected function text(string $text): void
    {
        $parent = $this->current();

        if (null === $parent) {
            // Outside the root element there are only spaces
            $this->offset += strlen($text);

            return;
        }

        if (self::isBlank($text)) {
            $parent->spaces[] = count($this->output);
        } else {
            $parent->hasText = true;
        }

        $this->add($text, strlen($text));
    }

    #[\Override]
    protected function cdata(string $cdata): void
    {
        $parent = $this->current();

        if (null !== $parent) {
            $parent->hasText = true;
        }

        $this->add($cdata, strlen($cdata));
    }

    #[\Override]
    protected function instruction(string $instruction, bool $isDeclaration): void
    {
        $this->add($instruction, strlen($instruction));
    }

    #[\Override]
    protected function doctype(string $doctype, string $subset): void
    {
        $this->add($doctype, strlen($doctype));
    }

    #[\Override]
    protected function open(string $name, array $attributes, bool $isEmpty, int $length): void
    {
        $preservesSpaces = $this->current()->preservesSpaces ?? !$this->removeSpaces;
        $code = '<'.$name;

        foreach ($attributes as [$attribute, $value]) {
            $code .= ' '.$attribute.'='.$value;

            if ('xml:space' === $attribute) {
                $preservesSpaces = !$this->removeSpaces || 'preserve' === substr($value, 1, -1);
            }
        }

        $this->add($code);

        if (!$isEmpty) {
            $this->open[] = new Element($preservesSpaces, count($this->output));
        }

        $this->add($isEmpty ? '/>' : '>', $length);
    }

    #[\Override]
    protected function close(string $name, int $length): void
    {
        $element = array_pop($this->open);

        if (null === $element) {
            return;
        }

        // The spaces of an element without anything else could be its value
        if (!$element->preservesSpaces && !$element->hasText && count($this->output) - $element->end - 1 > count($element->spaces)) {
            foreach ($element->spaces as $index) {
                $this->output[$index] = '';
            }
        }

        if (!$this->isHtml && $element->end === count($this->output) - 1) {
            $this->output[$element->end] = '/>';
            $this->offset += $length;
        } else {
            $this->add('</'.$name.'>', $length);
        }
    }

    private function current(): ?Element
    {
        return $this->open[count($this->open) - 1] ?? null;
    }
}
