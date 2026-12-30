<?php

declare(strict_types=1);

namespace VermontTowns\Tests;

use PHPUnit\Framework\TestCase;

/** Checks the generated data files that the app really ships. */
final class PlacesTest extends TestCase
{
    public function testEveryKindOfPlaceIsPresent(): void
    {
        $kinds = array_count_values(array_column(self::places(), 'kind'));
        ksort($kinds);

        self::assertSame(['City' => 10, 'Gore' => 3, 'Grant' => 1, 'Town' => 237, 'Unorganized town' => 5], $kinds);
        self::assertCount(14, array_unique(array_column(self::places(), 'county')));
    }

    public function testTheMapAndTheServerKnowTheSamePlaces(): void
    {
        $features = self::read('public/data/places.geojson')['features'];
        $onMap = [];
        foreach ($features as $feature) {
            self::assertNotEmpty($feature['geometry']['coordinates']);
            ['id' => $id, 'name' => $name, 'kind' => $kind, 'county' => $county] = $feature['properties'];
            $onMap[$id] = ['name' => $name, 'kind' => $kind, 'county' => $county];
        }

        self::assertEquals(self::places(), $onMap);
    }

    private static function places(): array
    {
        return self::read('data/places.json');
    }

    private static function read(string $file): array
    {
        return json_decode(file_get_contents(dirname(__DIR__) . '/' . $file), true, flags: JSON_THROW_ON_ERROR);
    }
}
