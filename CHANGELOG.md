# Changelog

## 1.0.2 (2026-12-30)

- Security: in some documents, text or a value of an attribute could turn into tags or attributes, also scripts:
  - HTML and SVG with vertical tabs, which are not spaces for browsers
  - HTML with attributes that start with `=`, such as `<a ="b">`, or closing tags with unclosed quotes
  - HTML with `/` at the end of a value without quotes, such as `<svg a=b/>`
  - SVG images inside a page: `<style></style>` was written as `<style/>`, which HTML does not close
- Security: small SVG files with entities or nested namespaces could use all the memory
- Fixed: the time to minify some SVG files grew with the square of their size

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
