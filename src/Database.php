<?php

declare(strict_types=1);

namespace VermontTowns;

use PDO;

final class Database
{
    /** Each entry upgrades the schema by one version. Only ever append to this list. */
    private const array MIGRATIONS = [
        <<<'SQL'
            CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                username TEXT NOT NULL UNIQUE COLLATE NOCASE,
                password_hash TEXT NOT NULL,
                is_admin INTEGER NOT NULL DEFAULT 0,
                share_token TEXT UNIQUE,
                created_at INTEGER NOT NULL
            );
            CREATE TABLE invites (
                id INTEGER PRIMARY KEY,
                token_hash TEXT NOT NULL UNIQUE,
                created_by INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
                expires_at INTEGER NOT NULL
            );
            CREATE TABLE visits (
                user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
                place_id TEXT NOT NULL,
                visited_on TEXT,
                notes TEXT NOT NULL DEFAULT '',
                PRIMARY KEY (user_id, place_id)
            );
            CREATE TABLE login_failures (
                username TEXT NOT NULL COLLATE NOCASE,
                failed_at INTEGER NOT NULL
            );
            CREATE INDEX login_failures_by_username ON login_failures (username, failed_at);
            SQL,
    ];

    public static function open(string $path): PDO
    {
        $db = new PDO('sqlite:' . $path, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec('PRAGMA foreign_keys = ON');
        self::migrate($db);

        return $db;
    }

    private static function migrate(PDO $db): void
    {
        if (self::version($db) >= count(self::MIGRATIONS)) {
            return;
        }

        // Take the write lock before looking again, so that two first requests
        // at once can't both run a migration.
        $db->exec('BEGIN IMMEDIATE');
        foreach (array_slice(self::MIGRATIONS, self::version($db)) as $migration) {
            $db->exec($migration);
        }
        $db->exec('PRAGMA user_version = ' . count(self::MIGRATIONS));
        $db->exec('COMMIT');
    }

    private static function version(PDO $db): int
    {
        return (int) $db->query('PRAGMA user_version')->fetchColumn();
    }
}
