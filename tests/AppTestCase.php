<?php

declare(strict_types=1);

namespace VermontTowns\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface as Response;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use VermontTowns\AppFactory;
use VermontTowns\Database;
use VermontTowns\User;
use VermontTowns\Users;

/** Sends requests through the whole app, with an in-memory database. */
abstract class AppTestCase extends TestCase
{
    protected const string PASSWORD = 'correct horse battery';

    protected PDO $db;
    protected Users $users;
    private App $app;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->db = Database::open(':memory:');
        $this->users = new Users($this->db);
        $this->app = AppFactory::create($this->db);
    }

    /** @param array<string, string> $data sent as a form for POST, otherwise as JSON */
    protected function send(string $method, string $path, array $data = [], bool $withCsrf = true): Response
    {
        $request = new ServerRequestFactory()->createServerRequest($method, 'https://towns.example' . $path);
        if ($withCsrf) {
            $_SESSION['csrfToken'] ??= 'test-token';
            $request = $request->withHeader('X-CSRF-Token', $_SESSION['csrfToken']);
        }
        if ($method === 'POST') {
            $request = $request->withHeader('Content-Type', 'application/x-www-form-urlencoded');
            $request->getBody()->write(http_build_query($data));
        } elseif ($data !== []) {
            $request = $request->withHeader('Content-Type', 'application/json');
            $request->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR));
        }

        return $this->app->handle($request);
    }

    protected function signIn(string $username, bool $isAdmin = false): User
    {
        $user = $this->users->findByUsername($username)
            ?? $this->users->create($username, self::PASSWORD, $isAdmin);
        $response = $this->send('POST', '/login', ['username' => $username, 'password' => self::PASSWORD]);
        self::assertRedirect('/', $response);

        return $user;
    }

    protected static function assertRedirect(string $location, Response $response): void
    {
        self::assertContains($response->getStatusCode(), [302, 303]);
        self::assertSame($location, $response->getHeaderLine('Location'));
    }

    /** @return array<string, mixed> the data the page gives to map.js */
    protected static function pageData(Response $response): array
    {
        self::assertSame(200, $response->getStatusCode());
        preg_match('~<script id="page-data"[^>]*>(.*?)</script>~s', (string) $response->getBody(), $match);

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
