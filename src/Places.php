<?php

declare(strict_types=1);

namespace VermontTowns;

/** The municipalities, gores and grants of Vermont, by Census GEOID. */
final class Places
{
    /** @param array<array{name: string, kind: string, county: string}> $places */
    private function __construct(private readonly array $places)
    {
    }

    public static function load(): self
    {
        $json = file_get_contents(dirname(__DIR__) . '/data/places.json');

        return new self(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    public function has(string $id): bool
    {
        return isset($this->places[$id]);
    }

    public function count(): int
    {
        return count($this->places);
    }

    /** @return array<string, string> names by ID, in alphabetical order */
    public function names(): array
    {
        $names = array_map(static fn (array $place): string => $place['name'], $this->places);
        asort($names);

        return $names;
    }
}
