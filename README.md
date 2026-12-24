# Jivaro

PHP library to minify, combine and embed CSS and JavaScript, and to minify HTML, SVG, XML and JSON.

- Reads the code as browsers do, instead of using search and replace
- Combines files, with source maps
- Replaces CSS imports with their contents, and embeds images and fonts as data URIs
- Command line tool
- No dependencies: Node.js is not needed

Requires PHP 8.4 or later.

## Installation

```bash
composer require raulfraile/jivaro
```

## Usage

```php
use Jivaro\Bundle;
use Jivaro\Minifier;

echo Minifier::css('a { color: #ffffff; }');  // a{color:#fff}
echo Minifier::js($js);
echo Minifier::html($html);
echo Minifier::svg($svg);
echo Minifier::xml($xml);
echo Minifier::json($json);

Bundle::css(root: 'assets')
    ->withFile('assets/base.css')
    ->withFile('assets/theme.css')
    ->withImports()
    ->withEmbeddedFiles()
    ->minify()
    ->save('public/app.min.css', sourceMap: true);
```

Or from the command line:

```bash
vendor/bin/jivaro assets/jquery.js assets/app.js -o public/app.min.js --source-map
```

See the [documentation](doc/usage.md) and the [examples](examples). If you used the version of 2013, read the
[upgrade guide](UPGRADE-1.0.md).

## What it does not do

Jivaro only makes changes that keep the behaviour of the code. It does not rename variables, remove unused code, merge
CSS rules or simplify shapes, so tools such as terser, cssnano or SVGO generate smaller files. These are some results:

| File | Original | Minified |
|---|---|---|
| jQuery 4 | 259 KB | 128 KB |
| Lodash 4 | 546 KB | 149 KB |
| Bootstrap 5 (CSS) | 281 KB | 232 KB |

TypeScript, JSX, Sass and Less are not supported.

## Credits

* Raul Fraile ([@raulfraile](https://twitter.com/raulfraile))
* [All contributors](https://github.com/raulfraile/jivaro/contributors)

## License

Jivaro is released under the MIT License. See the bundled LICENSE file for details.
