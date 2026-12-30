<?php

declare(strict_types=1);

namespace Jivaro\Html;

use Jivaro\Css\StyleAttribute;
use Jivaro\Exception\JivaroException;
use Jivaro\Minifier as CodeMinifier;

/**
 * Minifies HTML without building a tree: what it does not recognize is written as it is.
 *
 * @internal
 */
final class Minifier
{
    private const string SPACES = " \t\r\n\f";

    /** "\s" would also find the vertical tab, which is not a space in HTML */
    private const string SPACE = '[ \t\r\n\f]';
    private const string ATTRIBUTE_NAME = '[^ \t\r\n\f/>][^ \t\r\n\f/>=]*+';
    private const string ATTRIBUTE_VALUE = '"[^"]*+"|\'[^\']*+\'|[^ \t\r\n\f>"\'][^ \t\r\n\f>]*+';
    private const string TAG = '~\G<(/?)([a-z][^ \t\r\n\f/>]*+)((?:[ \t\r\n\f/]++|'.self::ATTRIBUTE_NAME
        .'(?:'.self::SPACE.'*+='.self::SPACE.'*+(?:'.self::ATTRIBUTE_VALUE.'|(?=>))|(?!'.self::SPACE.'*+=)))*+)>~i';
    private const string ATTRIBUTE = '~\G[ \t\r\n\f/]*+('.self::ATTRIBUTE_NAME.')(?:'.self::SPACE.'*+='.self::SPACE.'*+('.self::ATTRIBUTE_VALUE.'))?~';

    /** Elements whose contents are text, not other elements. In the case of <noscript>, only if scripts are enabled */
    public const array RAW = ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript'];

    /** Elements that end <svg> and <math>, or that can have HTML inside them */
    public const array NOT_FOREIGN = [
        'annotation-xml', 'desc', 'foreignobject', 'mi', 'mn', 'mo', 'ms', 'mtext',
        'b', 'big', 'blockquote', 'body', 'br', 'center', 'code', 'dd', 'div', 'dl', 'dt', 'em', 'embed', 'font', 'h1', 'h2',
        'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'i', 'img', 'li', 'listing', 'menu', 'meta', 'nobr', 'ol', 'p', 'pre', 'ruby',
        's', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tt', 'u', 'ul', 'var',
    ];

    /** Elements of the head, where spaces are never shown */
    private const array HEAD = ['!doctype', 'html', 'head', 'meta', 'link', 'title', 'style', 'script', 'base', 'noscript'];

    /** Tags after which, and before which, there can't be text in a table */
    private const array AFTER = [
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'colgroup', 'col',
        '/thead', '/tbody', '/tfoot', '/tr', '/colgroup', '/caption',
    ];
    private const array BEFORE = [
        'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr',
        '/table', '/thead', '/tbody', '/tfoot', '/tr', '/colgroup',
    ];

    private const array JAVASCRIPT_TYPES = [
        '', 'module', 'text/javascript', 'application/javascript', 'text/ecmascript', 'application/ecmascript',
        'application/x-javascript', 'text/x-javascript',
    ];

    private const string JSON_TYPES = '~^(?:(?:application|text)/json|application/[a-z0-9.\-]+\+json|importmap|speculationrules)$~D';

    private string $output = '';

    private int $offset = 0;

    /** Spaces not written yet, as they could be unnecessary */
    private string $space = '';

    /** Last tag, with "/" if it closes an element. Null if there is text after it */
    private ?string $lastTag = null;

    /** Whether only elements of the head have been found, in a complete document */
    private bool $isInHead = false;

    /** Element whose spaces are important, and how many elements with the same name are open */
    private ?string $preserved = null;
    private int $preservedDepth = 0;

    /** Element <svg> or <math>, whose contents follow other rules, and how many are open */
    private ?string $foreign = null;
    private int $foreignDepth = 0;

    /** Whether there has been HTML in <svg> or <math>, so it is not sure if they are still open */
    private bool $isMixed = false;

    /** Whether there is an open element where <style> and others could be ignored */
    private bool $isInSelect = false;

    /** @var array<string, int|false> Next position of each delimiter, to not search it again from every tag */
    private array $positions = [];

    private readonly bool $keepStyles;

    public function __construct(private readonly string $html, private readonly bool $keepComments)
    {
        $this->keepStyles = StyleAttribute::isRead($html);
    }

    public function minify(): string
    {
        $length = strlen($this->html);
        $this->isInHead = 1 === preg_match('/^(?:\xEF\xBB\xBF)?(?:'.self::SPACE.'|<!--.*?-->)*+<(?:!doctype|html|head)\b/is', $this->html);

        while ($this->offset < $length) {
            if ('<' !== $this->html[$this->offset]) {
                $this->text(substr($this->html, $this->offset, strcspn($this->html, '<', $this->offset)));
            } elseif ('<!--' === substr($this->html, $this->offset, 4)) {
                $this->comment();
            } elseif (1 === preg_match(self::TAG, $this->html, $match, 0, $this->offset)) {
                $this->tag($match[0], '/' === $match[1], strtolower($match[2]), $match[3]);
            } elseif (1 === preg_match('/\G<!doctype[^>]*+>/i', $this->html, $match, 0, $this->offset)) {
                $this->writeSpace('!doctype');
                $this->write($match[0], strlen($match[0]));
                $this->lastTag = '!doctype';
            } elseif (null !== $end = $this->findEnd()) {
                $code = substr($this->html, $this->offset, $end - $this->offset);
                // Browsers end it in the first ">", so they would read the tags that it has
                $this->verbatim(1 === preg_match('~.<[a-z/!?]~is', $code) ? substr($this->html, $this->offset) : $code);
            } elseif (1 === preg_match('~\G<[a-z/!?]~i', $this->html, $match, 0, $this->offset)) {
                // Tag without end
                $this->verbatim(substr($this->html, $this->offset));
            } else {
                $this->text('<');
            }
        }

        return $this->output.$this->space;
    }

    /**
     * End of the CDATA section, the processing instruction or the code of a template that starts in the current position.
     */
    private function findEnd(): ?int
    {
        return match (true) {
            '<![CDATA[' === substr($this->html, $this->offset, 9) => $this->find(']]>', 9),
            // Some libraries use it as a mark, and it is not PHP
            '<?>' === substr($this->html, $this->offset, 3) => $this->offset + 3,
            '<?' === substr($this->html, $this->offset, 2) => $this->find('?>', 2) ?? $this->find('>', 2),
            '<%' === substr($this->html, $this->offset, 2) => $this->find('%>', 2),
            default => null,
        };
    }

    /**
     * Position after the next delimiter, or null if there is not any.
     */
    private function find(string $delimiter, int $skipped): ?int
    {
        $start = $this->offset + $skipped;
        $position = $this->positions[$delimiter] ?? -1;

        if (false !== $position && $position < $start) {
            $position = $this->positions[$delimiter] = strpos($this->html, $delimiter, $start);
        }

        return false === $position ? null : $position + strlen($delimiter);
    }

    private function text(string $text): void
    {
        $length = strlen($text);

        if (null !== $this->preserved) {
            $this->write($text, $length);

            return;
        }

        $this->offset += $length;
        $trimmed = ltrim($text, self::SPACES);
        $this->addSpace(substr($text, 0, $length - strlen($trimmed)));

        if ('' === $trimmed) {
            return;
        }

        $this->isInHead = false;
        $this->writeSpace(null);
        $text = rtrim($trimmed, self::SPACES);
        $this->output .= preg_replace_callback(
            '/[ \t\r\n\f]{2,}|[\t\r\f]/',
            static fn(array $match): string => self::collapse($match[0]),
            $text,
        );
        $this->lastTag = null;
        $this->addSpace(substr($trimmed, strlen($text)));
    }

    private function comment(): void
    {
        if (1 !== preg_match('/\G<!--(?:-?>|.*?--!?>)/s', $this->html, $match, 0, $this->offset)) {
            $this->verbatim(substr($this->html, $this->offset));

            return;
        }

        $comment = $match[0];
        $isPreserved = $this->keepComments || null !== $this->preserved
            // Conditional comments, server side includes, and comments marked as important
            || 1 === preg_match('/^<!--(?:\[if\b|<!|!|#)|<!\[endif\]-->$/i', $comment);

        if (!$isPreserved) {
            // Without a comment, "<<!-- -->script>" would be a tag and "&<!-- -->lt;" an entity, instead of text
            $isSeparator = '' === $this->space && null === $this->lastTag
                && 1 === preg_match('/(?:<|&#?[a-z0-9]*+)$/iD', substr($this->output, -40));
            $this->write($isSeparator ? '<!---->' : '', strlen($comment));

            return;
        }

        $this->writeSpace($this->isInHead ? 'meta' : null);
        $this->write($comment, strlen($comment));
        $this->lastTag = $this->isInHead ? 'meta' : null;
    }

    private function tag(string $tag, bool $isClosing, string $name, string $attributes): void
    {
        $isSelfClosing = false;
        $this->isInHead = $this->isInHead && (in_array($name, self::HEAD, true) || 'body' === $name && !$isClosing);
        $id = ($isClosing ? '/' : '').$name;

        $this->writeSpace($id);
        $this->lastTag = $id;

        if ('body' === $name || '/html' === $id) {
            $this->isInHead = false;
        }

        if ($isClosing) {
            $this->write('</'.substr($tag, 2, strlen($name)).'>', strlen($tag));
        } else {
            [$minified, $values, $isSelfClosing] = $this->minifyAttributes($attributes);
            $this->write('<'.substr($tag, 1, strlen($name)).$minified.'>', strlen($tag));
        }

        $this->updatePreserved($name, $isClosing, $values ?? []);
        $this->isMixed = $this->isMixed || null !== $this->foreign && in_array($name, self::NOT_FOREIGN, true);

        if (in_array($name, ['select', 'frameset'], true)) {
            $this->isInSelect = !$isClosing;
        }

        if (in_array($name, ['svg', 'math'], true) && ($isClosing || !$isSelfClosing) && in_array($this->foreign, [null, $name], true)) {
            $this->foreignDepth = max(0, $this->foreignDepth + ($isClosing ? -1 : 1));
            $this->foreign = $this->foreignDepth > 0 ? $name : null;
        }

        if (!$isClosing && in_array($name, self::RAW, true) && $this->isAmbiguous($name, $isSelfClosing)) {
            $this->verbatim(substr($this->html, $this->offset));
        } elseif (!$isClosing && in_array($name, self::RAW, true) && !(null !== $this->foreign && $isSelfClosing)) {
            $this->rawText($name, $values ?? []);
        } elseif (!$isClosing && 'plaintext' === $name) {
            $this->verbatim(substr($this->html, $this->offset));
        }
    }

    /**
     * Whether it is not sure where the contents of an element of RAW end. A comment could have the end of the element, so
     * removing it would turn the text that follows it into tags.
     */
    private function isAmbiguous(string $name, bool $isSelfClosing): bool
    {
        if ($this->isInSelect && 'script' !== $name) {
            return true;
        }

        if (!$this->isMixed && (null === $this->foreign || $isSelfClosing)) {
            return false;
        }

        if ($isSelfClosing) {
            return true;
        }

        $contents = $this->readRawText($name);

        return str_contains($contents, '<')
            && ($this->isMixed || 1 !== preg_match('/^'.self::SPACE.'*+<!\[CDATA\[(?:[^\]]++|\](?!\]>))*+\]\]>'.self::SPACE.'*+$/D', $contents));
    }

    /**
     * @param array<string, string> $attributes
     */
    private function updatePreserved(string $name, bool $isClosing, array $attributes): void
    {
        if ($name === $this->preserved) {
            $this->preservedDepth += $isClosing ? -1 : 1;

            if (0 === $this->preservedDepth) {
                $this->preserved = null;
            }
        } elseif (null === $this->preserved && !$isClosing && (
            in_array($name, ['pre', 'listing'], true)
            || 1 === preg_match('/white-space/i', $attributes['style'] ?? '')
            || 'preserve' === strtolower($attributes['xml:space'] ?? '')
        )) {
            $this->preserved = $name;
            $this->preservedDepth = 1;
        }
    }

    /**
     * @param array<string, string> $attributes
     */
    private function rawText(string $name, array $attributes): void
    {
        $contents = $this->readRawText($name);
        $length = strlen($contents);
        $type = strtolower(trim($attributes['type'] ?? '', self::SPACES));

        // "<!--" changes how the end of a script is found
        if (null === $this->foreign && !str_contains($contents, '<!--')) {
            try {
                $minified = match (true) {
                    'style' === $name && in_array($type, ['', 'text/css'], true) => CodeMinifier::css($contents),
                    'script' === $name && !isset($attributes['src']) && in_array($type, self::JAVASCRIPT_TYPES, true) => CodeMinifier::js($contents),
                    'script' === $name && 1 === preg_match(self::JSON_TYPES, $type) => CodeMinifier::json($contents),
                    default => $contents,
                };

                if (0 === preg_match('~<!--|</'.$name.'~i', $minified)) {
                    $contents = $minified;
                }
            } catch (JivaroException) {
                // Browsers ignore only the wrong parts, so it is not an error of the whole page
            }
        }

        $this->write($contents, $length);
    }

    private function readRawText(string $name): string
    {
        $end = $this->offset;
        $isInComment = $isNested = false;
        // The end of a script does not count if it is in a comment with another "<script>"
        $pattern = '~</'.$name.'(?=[ \t\r\n\f/>])'.('script' === $name ? '|<!--|-->|<script(?=[ \t\r\n\f/>])' : '').'~i';

        while (1 === preg_match($pattern, $this->html, $match, PREG_OFFSET_CAPTURE, $end)) {
            [$text, $position] = $match[0];
            $end = $position + strlen($text);

            if ('<!--' === $text) {
                $isInComment = true;
                // "<!-->" is a complete comment
                $end -= 2;
            } elseif ('-->' === $text) {
                $isInComment = $isNested = false;
            } elseif ('/' !== $text[1]) {
                $isNested = $isInComment;
            } elseif ($isNested) {
                $isNested = false;
            } else {
                return substr($this->html, $this->offset, $position - $this->offset);
            }
        }

        return substr($this->html, $this->offset);
    }

    /**
     * @return array{string, array<string, string>, bool} Code of the attributes, their values, and whether the tag is self-closing
     */
    private function minifyAttributes(string $attributes): array
    {
        $code = '';
        $values = [];
        $offset = 0;
        $isUnquoted = false;

        while (1 === preg_match(self::ATTRIBUTE, $attributes, $match, 0, $offset)) {
            $offset += strlen($match[0]);
            $value = $match[2] ?? null;

            if (null !== $value && !$this->keepStyles && 'style' === strtolower($match[1])) {
                $value = StyleAttribute::minify($value);
            }

            $code .= ' '.$match[1].(null === $value ? '' : '='.$value);
            $isUnquoted = null !== $value && !in_array($value[0], ['"', "'"], true);
            $values += [strtolower($match[1]) => trim($value ?? '', '"\'')];
        }

        // "/" would be part of a value without quotes, and it is only valid just before ">"
        $isSelfClosing = str_ends_with(substr($attributes, $offset), '/');

        return [$code.($isSelfClosing ? ($isUnquoted ? ' /' : '/') : ''), $values, $isSelfClosing];
    }

    private function verbatim(string $text): void
    {
        $this->isInHead = false;
        $this->writeSpace(null);
        $this->write($text, strlen($text));
        $this->lastTag = null;
    }

    private function write(string $text, int $length): void
    {
        $this->output .= $text;
        $this->offset += $length;
    }

    private function addSpace(string $space): void
    {
        if ('' === $this->space && '' !== $space) {
            $this->space = self::collapse($space);
        }
    }

    /**
     * Writes the pending space, unless it is never shown between the last tag and the next one.
     */
    private function writeSpace(?string $nextTag): void
    {
        $isUnnecessary = $this->isInHead && null !== $nextTag
            || in_array($this->lastTag, self::AFTER, true) && in_array($nextTag, self::BEFORE, true);

        if (!$isUnnecessary) {
            $this->output .= $this->space;
        }

        $this->space = '';
    }

    /**
     * Line breaks are kept, because in some languages they are not shown as a space.
     */
    private static function collapse(string $space): string
    {
        return strpbrk($space, "\r\n") ? "\n" : ' ';
    }
}
