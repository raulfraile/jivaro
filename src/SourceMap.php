<?php

declare(strict_types=1);

namespace Jivaro;

/**
 * Source map, version 3. Convert it to a string to get the JSON.
 */
final readonly class SourceMap implements \Stringable
{
    /**
     * @internal
     *
     * @param list<Source> $sources
     */
    public function __construct(private array $sources, private string $mappings) {}

    /**
     * @param string|null $path Path of the generated file. If it is set, the paths of the sources are relative to it
     */
    public function toJson(?string $path = null): string
    {
        $directory = null === $path ? null : Path::directory($path);

        return json_encode([
            'version' => 3,
            ...(null === $path ? [] : ['file' => basename($path)]),
            'sources' => array_map(
                static fn(Source $source): string => null === $directory || null === $source->path
                    ? $source->name
                    : Path::toUrl(Path::relative($directory, $source->path)),
                $this->sources,
            ),
            'sourcesContent' => array_map(static fn(Source $source): string => $source->code, $this->sources),
            'names' => [],
            'mappings' => $this->mappings,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->toJson();
    }
}
