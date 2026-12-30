# Changelog

## 1.0.1 (2026-12-30)

- Fixed: in HTML that browsers can read in several ways, such as `<svg><p><style/>`, removing a comment could turn text into
  tags. The rest of these documents is not changed now

## 1.0.0 (2026-12-30)

See the [upgrade guide](UPGRADE-1.0.md).

- Requires PHP 8.4
- New API: `Minifier`, with a static method for each format
- Rewritten CSS minifier, based on a tokenizer. The previous one changed strings and selectors such as `a :hover`
- Added minifiers of JavaScript, HTML, SVG, XML and JSON
- Removed the options to combine files and embed images
- Added a command line tool

## 1.0.0-beta1 (2013-09-14)

- First version
