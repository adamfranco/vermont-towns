<?php

declare(strict_types=1);

namespace VermontTowns;

/** Who is signed in, the CSRF token, and one-time messages, all in $_SESSION. */
final readonly class Session
{
    public function __construct(private Users $users)
    {
    }

    public function signIn(User $user): void
    {
        // A new ID, so that one planted before sign-in is worthless.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION = [
            'userId' => $user->id,
            'passwordFingerprint' => self::fingerprint($user),
        ];
    }

    public function signOut(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function user(): ?User
    {
        $user = isset($_SESSION['userId']) ? $this->users->find($_SESSION['userId']) : null;

        // Changing a password signs out every session that used the old one.
        return $user !== null && hash_equals(self::fingerprint($user), $_SESSION['passwordFingerprint'])
            ? $user
            : null;
    }

    public function csrfToken(): string
    {
        return $_SESSION['csrfToken'] ??= bin2hex(random_bytes(16));
    }

    public function flash(string $key, string $value): void
    {
        $_SESSION['flash'][$key] = $value;
    }

    /** @return array<string, string> */
    public function takeFlashes(): array
    {
        $flashes = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);

        return $flashes;
    }

    private static function fingerprint(User $user): string
    {
        return hash('sha256', $user->passwordHash);
    }
}
