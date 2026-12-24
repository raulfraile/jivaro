# Upgrading from 1.0.0-beta1 to 1.0

Jivaro 1.0 requires PHP 8.4, and its API is different:

```php
// Before
$jivaro = new Jivaro\Compressor\Css();
echo $jivaro->addFile('a.css')->minify()->getContents();

// After
echo Jivaro\Minifier::css(file_get_contents('a.css'));
```

Jivaro only minifies now. `addFile()`, `addString()` and `embed()` do not have a replacement: join the files before
minifying them, or use a tool such as Symfony AssetMapper or Vite. `FileNotFoundException` does not exist, as the library
does not read files.
