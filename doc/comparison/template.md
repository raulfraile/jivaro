# Comparison

Size of well-known files before and after Jivaro, and how we check that they still do the same.

- **gzip** is the size that browsers usually download, because servers compress these files
- The last column of JavaScript and CSS is a popular tool of Node.js with its default options. They usually generate smaller
  files, because they also rename variables or merge rules. Jivaro does not, and it does not need Node.js
- 1 KB is 1,000 bytes

## Results

All the files of these tables pass the checks of the next section.

{{ tables }}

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
