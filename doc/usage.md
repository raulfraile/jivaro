# Usage

`Jivaro\Minifier` has static methods that receive and return strings: `css()`, `js()`, `html()`, `svg()`, `xml()` and
`json()`.

```php
file_put_contents('app.min.css', Minifier::css(file_get_contents('app.css')));
```

## CSS

Comments and unneeded spaces and semicolons are removed, and some colors and numbers are shortened. The values of custom
properties are not changed, as JavaScript can read them.

## JavaScript

Comments and unneeded spaces are removed. Line breaks are kept if they could be needed, as semicolons are optional.

- A file with an error in its structure, such as a missing `}`, throws a `SyntaxException`. Other errors are not detected.
- Comments for other tools, such as `/* webpackChunkName */` or `/* @__PURE__ */`, are removed. Run those tools before.

## HTML

Comments are removed, and consecutive spaces are replaced with one. The CSS, JavaScript and JSON of `<style>` and
`<script>` are minified too, unless they have errors.

- Spaces are not changed in `<pre>`, `<textarea>` and elements with `white-space` in their attribute `style`. Jivaro does
  not know if your stylesheets use `white-space` in other elements.
- If browsers can read a part in several ways, such as `<svg><p><style/>` or a PHP block with tags, the rest of the document is
  not changed.
- Conditional comments are kept. If you use a framework that needs the other ones, such as Vue, React or Livewire, use
  `Minifier::html($html, keepComments: true)`.

## SVG

Comments, unneeded spaces and the data that design programs such as Inkscape or Illustrator add are removed. `<metadata>`
is removed too, unless it mentions a license, copyright or rights. Images look the same: coordinates are not rounded, and
elements and identifiers are kept.

The data of design programs is kept if the file has scripts, or styles with selectors that depend on other elements. If
the scripts or styles of your page use it, for example the names of Inkscape layers, use
`Minifier::svg($svg, keepMetadata: true)`.

The file must be valid XML, in UTF-8.

## XML

Comments and spaces inside tags are removed, and elements without contents are shortened: `<a></a>` is `<a/>`. The
contents are the same for any program.

Spaces between elements are kept, because Jivaro does not know if they are important. They are not in most formats, such
as RSS, Atom, sitemaps or configuration files, so there you can remove them too:

```php
Minifier::xml($sitemap, removeSpaces: true);
```

They are kept next to text, in elements that only have spaces, and with `xml:space="preserve"`. Do not use this option
with XHTML, where the space of `<b>a</b> <i>b</i>` is shown.

The file must be valid XML, in UTF-8.

## JSON

Only spaces are removed, so large numbers and repeated keys are not changed. The code is validated, and comments are not
allowed.

Indentation uses many tokens in the context of LLMs, so this is useful before sending data to them. In a test with 300
`package.json` files, they had 25% fewer tokens.

## Inline styles

The attributes `style` of HTML and SVG are minified, unless they have entities, template variables such as `{{ color }}`
or errors.

Selectors such as `[style*="color: red"]` depend on the exact text of the attribute. If the document has one, or a script
that reads the attribute, its styles are not changed. Jivaro can't know if there are any in other files.

## Preserved comments

In CSS and JavaScript, comments that start with `/*!` or contain `@license` or `@preserve` are kept. In HTML, SVG and XML, the
ones that start with `<!--!`.

## Errors

All the exceptions implement `Jivaro\Exception\JivaroException`:

| Exception | Reason |
|---|---|
| `SyntaxException` | The code is not valid. It has the property `sourceLine` |
| `UnsupportedException` | SVG or XML in an encoding other than UTF-8 |

## Command line

```
jivaro [options] [file]
```

Without a file, it reads the standard input.

| Option | Description |
|---|---|
| `-o`, `--output=FILE` | Save the result in a file, instead of printing it |
| `--type=TYPE` | `css`, `js`, `html`, `svg`, `xml` or `json`. By default, the extension of the file |
| `--keep-comments` | HTML: do not remove comments |
| `--keep-metadata` | SVG: do not remove the data of design programs |
| `--remove-spaces` | XML: remove the spaces between elements |

The exit code is 1 if the code can't be processed, and 2 if the options are wrong.
