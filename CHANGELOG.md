# Changelog

## 1.0.0 (unreleased)

See the [upgrade guide](UPGRADE-1.0.md).

- Requires PHP 8.4
- New API: `Minifier` for strings and `Bundle` for files
- Rewritten CSS minifier, based on a tokenizer. The previous one changed strings and selectors such as `a :hover`
- Added minifiers of JavaScript, HTML, SVG, XML and JSON
- Added source maps
- Added inlining of CSS imports
- Relative addresses are adapted when files are combined or saved in another directory
- Added a command line tool

## 1.0.0-beta1 (2013-09-14)

- First version
