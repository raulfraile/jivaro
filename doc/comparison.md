# Comparison

Size of well-known files before and after Jivaro, and how we check that they still do the same.

- **gzip** is the size that browsers usually download, because servers compress these files
- The last column is a popular tool of Node.js with its default options, except in HTML. They usually generate smaller
  files, because they also rename variables, merge rules or simplify shapes. Jivaro does not, and it does not need Node.js
- 1 KB is 1,000 bytes

## Results

All the files of these tables pass the checks of the next section.

### JavaScript

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip | terser 5.51.4 (gzip) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| jQuery 4.1.0 | 259.1 KB | 128.1 KB | 51% | 76.0 KB | 36.4 KB | 79.1 KB (27.7 KB) |
| Lodash 4.18.1 | 545.9 KB | 148.6 KB | 73% | 97.0 KB | 36.1 KB | 71.4 KB (25.3 KB) |
| Vue 3.5.48 | 616.8 KB | 409.1 KB | 34% | 137.2 KB | 109.9 KB | 229.8 KB (84.4 KB) |
| D3 7.9.2 | 595.0 KB | 418.8 KB | 30% | 140.0 KB | 109.1 KB | 280.5 KB (92.5 KB) |
| three.js 0.188.0 | 1501.0 KB | 568.6 KB | 62% | 296.6 KB | 122.7 KB | 399.3 KB (104.0 KB) |

### CSS

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip | cssnano 10.3.0 (gzip) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Bootstrap 5.3.9 | 280.6 KB | 232.3 KB | 17% | 32.9 KB | 30.8 KB | 225.2 KB (31.2 KB) |
| Bulma 1.0.4 | 763.9 KB | 685.3 KB | 10% | 67.6 KB | 65.1 KB | 658.4 KB (64.5 KB) |
| Animate.css 4.1.1 | 95.4 KB | 74.9 KB | 21% | 5.8 KB | 5.1 KB | 72.4 KB (5.1 KB) |

### HTML

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip | html-minifier-terser 8.0.0 (gzip) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| HTML5 Test Page 48722b5 | 24.3 KB | 16.2 KB | 34% | 4.7 KB | 4.3 KB | 16.2 KB (4.3 KB) |

### SVG

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip | svgo 4.1.0 (gzip) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| flag-icons (Spain) 7.10.0 | 80.7 KB | 79.1 KB | 2% | 15.2 KB | 15.1 KB | 79.1 KB (15.1 KB) |

### XML

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip |
| --- | ---: | ---: | ---: | ---: | ---: |
| Symfony Validator (translations) 8.2.2 | 41.8 KB | 32.1 KB | 23% | 5.4 KB | 5.3 KB |

### JSON

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip |
| --- | ---: | ---: | ---: | ---: | ---: |
| mime-db 1.54.0 | 203.8 KB | 160.4 KB | 21% | 22.6 KB | 22.0 KB |

XML uses the option `--remove-spaces`.

## Checks

Each file is compared with its minified version:

| Format | What has to be the same |
|---|---|
| JavaScript | The syntax tree of [Acorn](https://github.com/acornjs/acorn) |
| CSS | The rules, in the same order and with the same values, as Chromium reads them |
| HTML | The tree of [parse5](https://github.com/inikulin/parse5), except for comments and consecutive spaces, and a screenshot in Chromium with two widths. Scripts and styles are compared as above |
| SVG | Every pixel in Chromium, with two widths |
| XML | The document that Chromium reads, except for comments and spaces between elements |
| JSON | The data, and the order of the keys |

Besides, the 6,825 tests of Lodash 4.18.1 pass with its minified file, the same as with the original one. They are not part of
the script: they were run with `node test/test path/to/lodash.min.js` in the
[repository of Lodash](https://github.com/lodash/lodash/tree/4.18.1).

These checks are strong evidence, but not a proof for any possible code. For example, code that reads its own source with
`Function.prototype.toString()` can notice the difference. If you find a file that Jivaro breaks, please
[open an issue](https://github.com/raulfraile/jivaro/issues).

## How to repeat it

The versions of the files are fixed in [`comparison/files.json`](comparison/files.json) and
[`comparison/package-lock.json`](comparison/package-lock.json). With PHP 8.4 and Node.js 22 or later:

```bash
composer install
cd doc/comparison
npm ci --ignore-scripts
npx playwright install chromium
npm test       # Tests of the checks
npm start      # Generates this page
```

The page is only updated if all the files pass the checks.
