<p align="center">
  <img src="doc/images/logo.svg" width="128" height="128" alt="">
</p>

<h1 align="center">Jivaro</h1>

PHP library to reduce the size of CSS, JavaScript, HTML, SVG, XML and JSON.

- Reads the code as browsers do, instead of using search and replace
- Never changes the behaviour of the code
- Command line tool
- No dependencies: Node.js is not needed

Requires PHP 8.4 or later.

## Installation

```bash
composer require raulfraile/jivaro
```

## Usage

```php
use Jivaro\Minifier;

echo Minifier::css('a { color: #ffffff; }');  // a{color:#fff}
echo Minifier::js($js);
echo Minifier::html($html);
echo Minifier::svg($svg);
echo Minifier::xml($xml);
echo Minifier::json($json);
```

Or from the command line:

```bash
vendor/bin/jivaro assets/app.js -o public/app.min.js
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

See the [comparison](doc/comparison.md) with more files, and how we check that they still do the same.

TypeScript, JSX, Sass and Less are not supported. Jivaro does not combine files nor generate source maps either: tools such as
Symfony AssetMapper or Vite already do it.

## Credits

* Raul Fraile ([@raulfraile](https://twitter.com/raulfraile))
* [All contributors](https://github.com/raulfraile/jivaro/contributors)

## License

Jivaro is released under the MIT License. See the bundled LICENSE file for details.
