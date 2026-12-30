# Comparison

Size of well-known files before and after Jivaro, and how we check that they still do the same.

- **gzip** is the size that browsers usually download, because servers compress these files
- The last column of JavaScript and CSS is a popular tool of Node.js with its default options. They usually generate smaller
  files, because they also rename variables or merge rules. Jivaro does not, and it does not need Node.js
- 1 KB is 1,000 bytes

## Results

All the files of these tables pass the checks of the next section.

### JavaScript

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip | terser 5.51.4 (gzip) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| jQuery 4.1.0 | 259.1 KB | 128.1 KB | 51% | 76.0 KB | 36.4 KB | 79.1 KB (27.7 KB) |
| jQuery UI 1.14.2 | 522.4 KB | 337.4 KB | 35% | 123.8 KB | 79.4 KB | 259.1 KB (68.5 KB) |
| React DOM 19.3.1 | 1182.8 KB | 773.4 KB | 35% | 198.4 KB | 162.3 KB | 387.3 KB (116.2 KB) |
| Vue 3.5.48 | 616.8 KB | 409.1 KB | 34% | 137.2 KB | 109.9 KB | 229.8 KB (84.4 KB) |
| Angular (core) 22.3.4 | 136.1 KB | 112.8 KB | 17% | 32.0 KB | 29.3 KB | 73.7 KB (24.3 KB) |
| Alpine.js 3.17.6 | 137.0 KB | 97.6 KB | 29% | 30.6 KB | 25.9 KB | 55.1 KB (19.1 KB) |
| htmx 2.0.11 | 171.4 KB | 88.3 KB | 48% | 38.2 KB | 22.0 KB | 62.3 KB (18.2 KB) |
| Stimulus 3.2.2 | 88.7 KB | 65.5 KB | 26% | 15.2 KB | 13.6 KB | 45.4 KB (11.0 KB) |
| Turbo 8.0.23 | 217.0 KB | 135.8 KB | 37% | 45.8 KB | 31.8 KB | 93.7 KB (25.3 KB) |
| Bootstrap 5.3.9 | 146.4 KB | 96.1 KB | 34% | 29.5 KB | 21.7 KB | 60.9 KB (16.6 KB) |
| Lodash 4.18.1 | 545.9 KB | 148.6 KB | 73% | 97.0 KB | 36.1 KB | 71.4 KB (25.3 KB) |
| Underscore 1.13.9 | 74.3 KB | 35.1 KB | 53% | 21.1 KB | 10.0 KB | 20.3 KB (7.7 KB) |
| Moment.js 2.31.0 | 183.5 KB | 102.3 KB | 44% | 37.9 KB | 26.0 KB | 62.2 KB (19.5 KB) |
| Axios 1.23.0 | 264.7 KB | 142.5 KB | 46% | 67.7 KB | 38.5 KB | 83.1 KB (28.0 KB) |
| RxJS 7.8.2 | 284.5 KB | 183.5 KB | 36% | 44.4 KB | 37.8 KB | 109.2 KB (28.7 KB) |
| Handlebars 4.7.10 | 215.9 KB | 134.9 KB | 37% | 50.0 KB | 33.9 KB | 88.8 KB (27.2 KB) |
| D3 7.9.2 | 595.0 KB | 418.8 KB | 30% | 140.0 KB | 109.1 KB | 280.5 KB (92.5 KB) |
| three.js 0.188.0 | 1501.0 KB | 568.6 KB | 62% | 296.6 KB | 122.7 KB | 399.3 KB (104.0 KB) |
| Knockout 3.5.1 | 318.1 KB | 164.3 KB | 48% | 73.1 KB | 37.4 KB | 93.3 KB (27.0 KB) |
| Leaflet 1.9.4 | 450.2 KB | 198.6 KB | 56% | 111.1 KB | 50.0 KB | 149.1 KB (42.7 KB) |
| GSAP 3.15.1 | 180.6 KB | 128.4 KB | 29% | 42.9 KB | 37.0 KB | 71.1 KB (27.5 KB) |
| Swiper 14.5.0 | 443.5 KB | 254.5 KB | 43% | 75.8 KB | 54.6 KB | 155.2 KB (44.6 KB) |
| Video.js 8.21.0 | 2394.7 KB | 1015.9 KB | 58% | 542.2 KB | 244.9 KB | 698.1 KB (201.2 KB) |

### CSS

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip | cssnano 10.3.0 (gzip) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Bootstrap 5.3.9 | 280.6 KB | 232.3 KB | 17% | 32.9 KB | 30.8 KB | 225.2 KB (31.2 KB) |
| Bulma 1.0.4 | 763.9 KB | 685.3 KB | 10% | 67.6 KB | 65.1 KB | 658.4 KB (64.5 KB) |
| Foundation 6.9.0 | 161.3 KB | 131.3 KB | 19% | 19.8 KB | 17.8 KB | 114.7 KB (16.4 KB) |
| Semantic UI 2.5.0 | 752.1 KB | 572.6 KB | 24% | 118.1 KB | 99.2 KB | 534.9 KB (96.6 KB) |
| Materialize 1.0.0 | 179.2 KB | 140.8 KB | 21% | 26.0 KB | 21.6 KB | 134.2 KB (21.0 KB) |
| UIkit 3.25.34 | 399.6 KB | 285.2 KB | 29% | 47.5 KB | 31.0 KB | 237.9 KB (26.8 KB) |
| Pico CSS 2.1.1 | 93.4 KB | 83.3 KB | 11% | 13.1 KB | 11.7 KB | 79.9 KB (11.3 KB) |
| Pure 3.1.0 | 26.2 KB | 16.0 KB | 39% | 6.0 KB | 3.6 KB | 14.2 KB (3.4 KB) |
| Tachyons 4.12.0 | 115.0 KB | 77.1 KB | 33% | 20.7 KB | 13.3 KB | 72.1 KB (13.1 KB) |
| normalize.css 8.0.1 | 6.1 KB | 1.8 KB | 70% | 1.7 KB | 0.8 KB | 1.7 KB (0.8 KB) |
| Animate.css 4.1.1 | 95.4 KB | 74.9 KB | 21% | 5.8 KB | 5.1 KB | 72.4 KB (5.1 KB) |
| Font Awesome 7.3.1 | 130.2 KB | 99.3 KB | 24% | 24.2 KB | 22.7 KB | 88.4 KB (22.3 KB) |
| KaTeX 0.19.5 | 33.1 KB | 25.0 KB | 25% | 3.9 KB | 3.5 KB | 24.3 KB (3.5 KB) |
| GitHub Markdown 5.8.1 | 29.8 KB | 26.3 KB | 12% | 5.2 KB | 5.0 KB | 23.9 KB (4.9 KB) |

### HTML

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip |
| --- | ---: | ---: | ---: | ---: | ---: |
| SB Admin 2 4.1.4 | 42.8 KB | 20.9 KB | 51% | 5.8 KB | 4.6 KB |
| AdminLTE 4.0.0 | 69.0 KB | 35.6 KB | 48% | 9.7 KB | 7.3 KB |
| HTML5 Test Page 48722b5 | 24.3 KB | 16.2 KB | 34% | 4.7 KB | 4.3 KB |
| reveal.js (demo) 6.0.2 | 22.2 KB | 17.9 KB | 19% | 5.8 KB | 5.2 KB |

### SVG

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip |
| --- | ---: | ---: | ---: | ---: | ---: |
| OpenMoji (elephant) 17.0.0 | 4.4 KB | 4.3 KB | 1% | 2.1 KB | 2.1 KB |
| Devicon (PHP) 2.18.0 | 4.6 KB | 4.6 KB | 0% | 1.8 KB | 1.8 KB |
| Linux (logo) 7.4 | 131.5 KB | 96.5 KB | 27% | 37.2 KB | 32.2 KB |

### XML

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip |
| --- | ---: | ---: | ---: | ---: | ---: |
| Apache Tika (MIME types) 4.3.0 | 399.1 KB | 317.6 KB | 20% | 61.7 KB | 46.0 KB |
| Apache Maven (pom.xml) 3.9.9 | 28.5 KB | 19.4 KB | 32% | 5.0 KB | 3.7 KB |
| Symfony Validator (translations) 8.2.2 | 41.8 KB | 32.1 KB | 23% | 5.4 KB | 5.3 KB |

### JSON

| File | Original | Jivaro | Saving | Original, gzip | Jivaro, gzip |
| --- | ---: | ---: | ---: | ---: | ---: |
| mime-db 1.54.0 | 203.8 KB | 160.4 KB | 21% | 22.6 KB | 22.0 KB |
| npm (package.json) 22.12.0 | 6.6 KB | 5.2 KB | 21% | 2.0 KB | 1.9 KB |
| VS Code (TypeScript grammar) 1.96.0 | 231.6 KB | 194.0 KB | 16% | 18.5 KB | 16.4 KB |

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

The files are not in this repository. The script downloads them from the addresses of
[`comparison/files.json`](comparison/files.json), which have a fixed version and a hash to be sure that they are always the
same. With PHP 8.4 and Node.js 22 or later:

```bash
composer install
cd doc/comparison
npm ci --ignore-scripts
npx playwright install chromium
npm test       # Tests of the checks
npm start      # Generates this page
```

The page is only updated if all the files pass the checks.
