# Usage

## Strings

`Jivaro\Minifier` has static methods that receive and return strings: `css()`, `js()`, `html()`, `svg()`,
`xml()` and `json()`.

## Bundles

`Jivaro\Bundle` combines files and strings. Bundles are immutable: each method returns a new one.

```php
$result = Bundle::js()
    ->withFile('assets/jquery.js')
    ->withString('jQuery.noConflict();')
    ->minify();

$result->code;                                 // Also (string) $result
$result->sourceMap;                            // Convert it to a string to get the JSON
$result->save('public/app.js');
$result->save('public/app.js', sourceMap: true);  // Also saves public/app.js.map
```

Use `combine()` instead of `minify()` to join the files without minifying them.

## CSS

Comments and unneeded spaces and semicolons are removed, and some colors and numbers are shortened. The values of custom
properties are not changed, as JavaScript can read them.

### Root directory

```php
Bundle::css(root: 'public')
```

Imported and embedded files must be inside the root directory, which is the current one by default. Otherwise, an
`UnsupportedException` is thrown. It is also the directory for addresses that start with `/`, and for the relative
addresses of `withString()`.

### Imports

`withImports()` replaces the imports of local files with their contents, keeping their conditions:

```css
@import "print.css" print;  /* @media print { ... } */
```

Nothing is downloaded. Imports of other servers are kept, and so are these ones, because the result would be different:

- Imports before one that is kept
- Files with `@namespace`, or imported from a file with it
- Files with conditions that contain imports that are kept
- Imports with unknown conditions

All the imports must be at the beginning of a stylesheet. So, if a file that is not the first one has imports that are
kept, they are moved before the rules of the previous files.

### Embedded files

`withEmbeddedFiles()` replaces the addresses of images and fonts with data URIs. Files over 8 KB are not embedded, but
you can choose another size: `withEmbeddedFiles(maxBytes: 20_000)`.

### Relative addresses

`save()` adapts relative addresses to the directory of the new file. In `$result->code`, they are relative to the
directory of the first file.

## JavaScript

Comments and unneeded spaces are removed. Line breaks are kept if they could be needed, as semicolons are optional.

- A file with an error in its structure, such as a missing `}`, throws a `SyntaxException`. Other errors are not detected.
- Modules can be minified, but not combined: an `UnsupportedException` is thrown.
- If the first file starts with `"use strict"`, it affects all the combined files.
- Comments for other tools, such as `/* webpackChunkName */` or `/* @__PURE__ */`, are removed. Run those tools before.

## HTML

Comments are removed, and consecutive spaces are replaced with one. The CSS, JavaScript and JSON of `<style>` and
`<script>` are minified too, unless they have errors.

- Spaces are not changed in `<pre>`, `<textarea>` and elements with `white-space` in their attribute `style`. Jivaro does
  not know if your stylesheets use `white-space` in other elements.
- Conditional comments are kept. If you use a framework that needs the other ones, such as Vue, React or Livewire, use
  `Minifier::html($html, keepComments: true)`.

## SVG

Comments, unneeded spaces and the data that design programs such as Inkscape or Illustrator add are removed. `<metadata>`
is removed too, unless it mentions a license, copyright or rights. Images look the same: coordinates are not rounded, and
elements and identifiers are kept.

The data of design programs is kept if the file has scripts, or styles with selectors that depend on other elements. If
the scripts or styles of your page use it, for example the names of Inkscape layers, use
`Minifier::svg($svg, keepMetadata: true)`.

The file must be valid XML, in UTF-8. SVG images embedded in CSS are minified too.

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

## Preserved comments

In CSS and JavaScript, comments that start with `/*!` or contain `@license` or `@preserve` are kept. In HTML, SVG and XML, the
ones that start with `<!--!`.

## Errors

All the exceptions implement `Jivaro\Exception\JivaroException`:

| Exception | Reason |
|---|---|
| `SyntaxException` | The code is not valid. It has the properties `sourceName` and `sourceLine` |
| `FileNotFoundException` | A file does not exist or can't be read |
| `UnsupportedException` | The code can't be processed without changing its behaviour |
| `WriteException` | The result can't be saved |

## Command line

```
jivaro [options] [file...]
```

Without files, it reads the standard input. `-` also means the standard input.

| Option | Description |
|---|---|
| `-o`, `--output=FILE` | Save the result in a file, instead of printing it |
| `--type=TYPE` | `css`, `js`, `html`, `svg`, `xml` or `json`. By default, the extension of the first file |
| `--source-map` | Save a source map next to the output file |
| `--no-minify` | Only combine the files |
| `--imports` | CSS: replace the imports of local files with their contents |
| `--embed[=BYTES]` | CSS: embed images and fonts, up to a size |
| `--root=DIR` | CSS: directory with all the imported and embedded files |
| `--keep-comments` | HTML: do not remove comments |
| `--keep-metadata` | SVG: do not remove the data of design programs |
| `--remove-spaces` | XML: remove the spaces between elements |

The exit code is 1 if the code can't be processed, and 2 if the options are wrong.
