<?php

declare(strict_types=1);

namespace VermontTowns;

use PDO;

final readonly class Users
{
    public const int MIN_PASSWORD_LENGTH = 12;

    private const int MAX_LOGIN_FAILURES = 10;
    private const int LOGIN_FAILURE_WINDOW = 15 * 60;

    public function __construct(private PDO $db)
    {
    }

    public function find(int $id): ?User
    {
        return $this->findBy('id', $id);
    }

    public function findByUsername(string $username): ?User
    {
        return $this->findBy('username', $username);
    }

    public function findByShareToken(string $token): ?User
    {
        return $this->findBy('share_token', $token);
    }

    public function create(string $username, string $password, bool $isAdmin = false): User
    {
        if (!preg_match('/^[A-Za-z0-9_-]{3,30}$/D', $username)) {
            throw new InvalidInput('Choose a username of 3 to 30 letters, digits, hyphens or underscores.');
        }
        $hash = $this->hash($password);
        if ($this->findByUsername($username) !== null) {
            throw new InvalidInput('That username is taken. Choose another.');
        }

        $this->db
            ->prepare('INSERT INTO users (username, password_hash, is_admin, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$username, $hash, (int) $isAdmin, time()]);

        return $this->find((int) $this->db->lastInsertId());
    }

    /** Returns the user if the password is right, and limits guessing. */
    public function authenticate(string $username, string $password): ?User
    {
        $this->db
            ->prepare('DELETE FROM login_failures WHERE failed_at < ?')
            ->execute([time() - self::LOGIN_FAILURE_WINDOW]);

        $failures = $this->db->prepare('SELECT COUNT(*) FROM login_failures WHERE username = ?');
        $failures->execute([$username]);
        if ($failures->fetchColumn() >= self::MAX_LOGIN_FAILURES) {
            throw new InvalidInput('Too many failed sign-ins for that username. Try again in 15 minutes.');
        }

        $user = $this->findByUsername($username);
        if ($user !== null && password_verify($password, $user->passwordHash)) {
            $this->db->prepare('DELETE FROM login_failures WHERE username = ?')->execute([$username]);

            return $user;
        }

        $this->db
            ->prepare('INSERT INTO login_failures (username, failed_at) VALUES (?, ?)')
            ->execute([mb_substr($username, 0, 100), time()]);

        return null;
    }

    public function setPassword(User $user, string $password): User
    {
        $this->db
            ->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([$this->hash($password), $user->id]);

        return $this->find($user->id);
    }

    /** Starts sharing at a new address, or stops, which makes the old address useless. */
    public function setSharing(User $user, bool $shared): void
    {
        $this->db
            ->prepare('UPDATE users SET share_token = ? WHERE id = ?')
            ->execute([$shared ? bin2hex(random_bytes(16)) : null, $user->id]);
    }

    private function hash(string $password): string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidInput(sprintf('Use a password of at least %d characters.', self::MIN_PASSWORD_LENGTH));
        }
        // bcrypt ignores everything past 72 bytes.
        if (strlen($password) > 72) {
            throw new InvalidInput('Use a shorter password: at most 72 characters.');
        }

        return password_hash($password, PASSWORD_BCRYPT);
    }

    /** @param 'id'|'username'|'share_token' $column */
    private function findBy(string $column, int|string $value): ?User
    {
        $query = $this->db->prepare("SELECT * FROM users WHERE $column = ?");
        $query->execute([$value]);
        $row = $query->fetch();

        return $row === false ? null : new User(
            (int) $row['id'],
            $row['username'],
            $row['password_hash'],
            (bool) $row['is_admin'],
            $row['share_token'],
        );
    }
}
