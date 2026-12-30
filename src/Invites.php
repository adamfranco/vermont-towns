<?php

declare(strict_types=1);

namespace VermontTowns;

use PDO;

/** One-time links that let someone create an account. Only their hashes are stored. */
final readonly class Invites
{
    private const int LIFETIME = 14 * 24 * 60 * 60;

    public function __construct(private PDO $db, private Users $users)
    {
    }

    /** @return string the token, which can't be looked up again later */
    public function create(User $creator): string
    {
        $token = bin2hex(random_bytes(16));
        $this->db
            ->prepare('INSERT INTO invites (token_hash, created_by, expires_at) VALUES (?, ?, ?)')
            ->execute([self::hash($token), $creator->id, time() + self::LIFETIME]);

        return $token;
    }

    public function isValid(string $token): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM invites WHERE token_hash = ? AND expires_at > ?');
        $query->execute([self::hash($token), time()]);

        return $query->fetchColumn() !== false;
    }

    /** Uses up the invite and creates the account, or does neither. */
    public function accept(string $token, string $username, string $password): User
    {
        $this->db->beginTransaction();
        try {
            $delete = $this->db->prepare('DELETE FROM invites WHERE token_hash = ? AND expires_at > ?');
            $delete->execute([self::hash($token), time()]);
            if ($delete->rowCount() !== 1) {
                throw new InvalidInput('This invite has expired or was already used. Ask for a new one.');
            }
            $user = $this->users->create($username, $password);
            $this->db->commit();

            return $user;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @return list<array{id: int, expires_at: int}> */
    public function pending(): array
    {
        $query = $this->db->prepare('SELECT id, expires_at FROM invites WHERE expires_at > ? ORDER BY expires_at');
        $query->execute([time()]);

        return $query->fetchAll();
    }

    public function revoke(int $id): void
    {
        $this->db->prepare('DELETE FROM invites WHERE id = ?')->execute([$id]);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
