#!/usr/bin/env php
<?php

declare(strict_types=1);

use VermontTowns\Database;
use VermontTowns\InvalidInput;
use VermontTowns\Users;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

const USAGE = <<<'TEXT'
    Usage:
      php bin/console.php create-admin <username>
      php bin/console.php reset-password <username>

    Both ask for the new password. Run this as the user the web server runs PHP
    as, so that the database stays writable by the app.

    TEXT;

[, $command, $username] = $argv + [null, null, null];
if ($username === null || !in_array($command, ['create-admin', 'reset-password'], true)) {
    fwrite(STDERR, USAGE);
    exit(2);
}

function readPassword(): string
{
    $hide = stream_isatty(STDIN);
    fwrite(STDERR, 'New password: ');
    if ($hide) {
        shell_exec('stty -echo');
    }
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if ($hide) {
        shell_exec('stty echo');
    }
    fwrite(STDERR, "\n");

    return $password;
}

try {
    $users = new Users(Database::open($root . '/var/visits.sqlite'));
    if ($command === 'create-admin') {
        $users->create($username, readPassword(), isAdmin: true);
        echo "Created the administrator $username.\n";
    } else {
        $user = $users->findByUsername($username) ?? throw new InvalidInput("There is no user $username.");
        $users->setPassword($user, readPassword());
        echo "Changed the password for $username and signed them out everywhere.\n";
    }
} catch (InvalidInput $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
