# Upgrading from 1.0.0-beta1 to 1.0

Jivaro 1.0 requires PHP 8.4, and its API is different:

```php
// Before
$jivaro = new Jivaro\Compressor\Css();
echo $jivaro
    ->addFile('a.css')
    ->addString('a { top: 0 }')
    ->embed(__DIR__)
    ->minify()
    ->getContents();

// After
echo Jivaro\Bundle::css(root: __DIR__)
    ->withFile('a.css')
    ->withString('a { top: 0 }')
    ->withEmbeddedFiles()
    ->minify();
```

- Bundles are immutable, so use the value returned by each method.
- `embed()` used the directory for all the addresses. Now they are relative to each file, as in browsers, and files over
  8 KB are not embedded by default.
- `Jivaro\Exception\FileNotFoundException` is still thrown if a file does not exist.
