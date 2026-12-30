<?php

declare(strict_types=1);

namespace VermontTowns;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final readonly class Visits
{
    public const int MAX_NOTES_LENGTH = 5000;

    public function __construct(private PDO $db)
    {
    }

    /** @return array<string, array{visitedOn: ?string, notes: string}> by place ID */
    public function forUser(User $user): array
    {
        $query = $this->db->prepare(
            'SELECT place_id, visited_on AS visitedOn, notes FROM visits WHERE user_id = ?',
        );
        $query->execute([$user->id]);

        return $query->fetchAll(PDO::FETCH_ASSOC | PDO::FETCH_UNIQUE);
    }

    /** @return array{visitedOn: ?string, notes: string} the visit as saved */
    public function save(User $user, string $placeId, ?string $visitedOn, string $notes): array
    {
        $notes = trim($notes);
        if ($visitedOn !== null) {
            $this->checkDate($visitedOn);
        }
        if (mb_strlen($notes) > self::MAX_NOTES_LENGTH) {
            throw new InvalidInput(sprintf('Shorten the notes to %d characters or fewer.', self::MAX_NOTES_LENGTH));
        }

        $this->db
            ->prepare(<<<'SQL'
                INSERT INTO visits (user_id, place_id, visited_on, notes) VALUES (?, ?, ?, ?)
                ON CONFLICT (user_id, place_id)
                DO UPDATE SET visited_on = excluded.visited_on, notes = excluded.notes
                SQL)
            ->execute([$user->id, $placeId, $visitedOn, $notes]);

        return ['visitedOn' => $visitedOn, 'notes' => $notes];
    }

    public function remove(User $user, string $placeId): void
    {
        $this->db
            ->prepare('DELETE FROM visits WHERE user_id = ? AND place_id = ?')
            ->execute([$user->id, $placeId]);
    }

    private function checkDate(string $date): void
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidInput('Enter the date as year, month and day.');
        }
        $today = new DateTimeImmutable('now', new DateTimeZone('America/New_York'))->format('Y-m-d');
        if ($date > $today) {
            throw new InvalidInput('That date is in the future.');
        }
    }
}
