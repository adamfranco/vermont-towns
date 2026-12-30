<?php

declare(strict_types=1);

namespace VermontTowns\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

final class VisitsTest extends AppTestCase
{
    private const string CANAAN = '5000911800';

    public function testRecordingChangingAndRemovingAVisit(): void
    {
        $this->signIn('alice');
        self::assertSame([], self::pageData($this->send('GET', '/'))['visits']);

        $response = $this->send('PUT', '/visits/' . self::CANAAN, ['visitedOn' => '', 'notes' => '']);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['visitedOn' => null, 'notes' => ''], json_decode((string) $response->getBody(), true));

        $visit = ['visitedOn' => '2024-07-04', 'notes' => 'Snow & </script><b>“maple”</b>'];
        $this->send('PUT', '/visits/' . self::CANAAN, $visit);
        self::assertSame([self::CANAAN => $visit], self::pageData($this->send('GET', '/'))['visits']);

        self::assertSame(204, $this->send('DELETE', '/visits/' . self::CANAAN)->getStatusCode());
        self::assertSame([], self::pageData($this->send('GET', '/'))['visits']);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function invalidVisits(): iterable
    {
        yield 'impossible date' => [['visitedOn' => '2024-02-30']];
        yield 'not a date' => [['visitedOn' => 'last summer']];
        yield 'future date' => [['visitedOn' => '2999-01-01']];
        yield 'notes too long' => [['notes' => str_repeat('é', 5001)]];
    }

    #[DataProvider('invalidVisits')]
    public function testInvalidVisitsAreRefused(array $visit): void
    {
        $this->signIn('alice');

        $response = $this->send('PUT', '/visits/' . self::CANAAN, $visit);

        self::assertSame(422, $response->getStatusCode());
        self::assertNotEmpty(json_decode((string) $response->getBody(), true)['error']);
        self::assertSame([], self::pageData($this->send('GET', '/'))['visits']);
    }

    public function testUnknownPlacesAreRefused(): void
    {
        $this->signIn('alice');

        self::assertSame(404, $this->send('PUT', '/visits/123', ['notes' => ''])->getStatusCode());
    }

    public function testPeopleOnlySeeAndChangeTheirOwnVisits(): void
    {
        $this->signIn('alice');
        $this->send('PUT', '/visits/' . self::CANAAN, ['notes' => 'mine']);

        $this->signIn('bob');
        self::assertSame([], self::pageData($this->send('GET', '/'))['visits']);
        $this->send('DELETE', '/visits/' . self::CANAAN);

        $this->signIn('alice');
        self::assertCount(1, self::pageData($this->send('GET', '/'))['visits']);
    }

    public function testASharedMapShowsPlacesButNotDatesOrNotes(): void
    {
        $this->signIn('alice');
        $this->send('PUT', '/visits/' . self::CANAAN, ['visitedOn' => '2024-07-04', 'notes' => 'a secret']);
        $this->send('POST', '/account/sharing', ['shared' => '1']);
        $path = '/map/' . $this->users->findByUsername('alice')->shareToken;
        self::assertStringContainsString("https://towns.example$path", (string) $this->send('GET', '/account')->getBody());

        $this->send('POST', '/logout');
        $response = $this->send('GET', $path);
        self::assertSame([self::CANAAN => []], self::pageData($response)['visits']);
        self::assertStringNotContainsString('a secret', (string) $response->getBody());
        self::assertStringNotContainsString('2024-07-04', (string) $response->getBody());

        $this->signIn('alice');
        $this->send('POST', '/account/sharing', ['shared' => '0']);
        self::assertSame(404, $this->send('GET', $path)->getStatusCode());
    }
}
