<?php

declare(strict_types=1);

namespace VermontTowns\Tests;

final class AccountsTest extends AppTestCase
{
    public function testSignedOutPeopleAreSentToSignIn(): void
    {
        self::assertRedirect('/login', $this->send('GET', '/'));
        self::assertRedirect('/login', $this->send('GET', '/account'));
        self::assertRedirect('/login', $this->send('PUT', '/visits/5000911800', ['notes' => '']));
    }

    public function testChangesWithoutTheCsrfTokenAreRefused(): void
    {
        $this->signIn('alice');

        $response = $this->send('PUT', '/visits/5000911800', ['notes' => ''], withCsrf: false);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('This page is out of date', (string) $response->getBody());
    }

    public function testRepeatedFailuresBlockEvenTheRightPassword(): void
    {
        $this->users->create('alice', self::PASSWORD);
        for ($i = 0; $i < 10; $i++) {
            $response = $this->send('POST', '/login', ['username' => 'alice', 'password' => 'wrong']);
            self::assertSame(422, $response->getStatusCode());
        }

        $response = $this->send('POST', '/login', ['username' => 'ALICE', 'password' => self::PASSWORD]);
        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('Too many failed', (string) $response->getBody());

        $this->db->exec('UPDATE login_failures SET failed_at = failed_at - 1000');
        $this->signIn('alice');
    }

    public function testAnInviteCreatesOneAccount(): void
    {
        $path = $this->createInvite();
        $this->send('POST', '/logout');

        self::assertSame(200, $this->send('GET', $path)->getStatusCode());

        // Mistakes don't use the invite up.
        foreach ([['admin', self::PASSWORD], ['bob', 'short'], ['b b', self::PASSWORD]] as [$username, $password]) {
            $response = $this->send('POST', $path, ['username' => $username, 'password' => $password]);
            self::assertSame(422, $response->getStatusCode());
        }

        $account = ['username' => 'bob', 'password' => self::PASSWORD];
        self::assertRedirect('/', $this->send('POST', $path, $account));
        self::assertSame(200, $this->send('GET', '/')->getStatusCode());
        self::assertFalse($this->users->findByUsername('bob')->isAdmin);

        self::assertSame(404, $this->send('GET', $path)->getStatusCode());
        self::assertSame(422, $this->send('POST', $path, ['username' => 'carol'] + $account)->getStatusCode());
        self::assertNull($this->users->findByUsername('carol'));
    }

    public function testExpiredAndCancelledInvitesDoNotWork(): void
    {
        $expired = $this->createInvite();
        $this->db->exec('UPDATE invites SET expires_at = 1');
        self::assertSame(404, $this->send('GET', $expired)->getStatusCode());

        $cancelled = $this->createInvite();
        $id = $this->db->query('SELECT MAX(id) FROM invites')->fetchColumn();
        $this->send('POST', "/account/invites/$id/revoke");
        self::assertSame(404, $this->send('GET', $cancelled)->getStatusCode());
    }

    public function testOnlyAdministratorsCanInvite(): void
    {
        $this->signIn('bob');

        self::assertSame(403, $this->send('POST', '/account/invites')->getStatusCode());
        self::assertStringNotContainsString('Invite someone', (string) $this->send('GET', '/account')->getBody());
    }

    public function testChangingThePasswordSignsOutOtherSessions(): void
    {
        $this->signIn('alice');
        $otherSession = $_SESSION;

        $this->send('POST', '/account/password', ['currentPassword' => 'wrong', 'newPassword' => 'a brand new password']);
        self::assertSame(200, $this->send('GET', '/')->getStatusCode());
        self::assertNotNull($this->users->authenticate('alice', self::PASSWORD));

        $this->send('POST', '/account/password', [
            'currentPassword' => self::PASSWORD,
            'newPassword' => 'a brand new password',
        ]);
        self::assertSame(200, $this->send('GET', '/')->getStatusCode());
        self::assertNotNull($this->users->authenticate('alice', 'a brand new password'));

        $_SESSION = $otherSession;
        self::assertRedirect('/login', $this->send('GET', '/'));
    }

    /** @return string the path of the invite link shown to the administrator */
    private function createInvite(): string
    {
        $this->signIn('admin', isAdmin: true);
        self::assertRedirect('/account', $this->send('POST', '/account/invites'));
        $page = (string) $this->send('GET', '/account')->getBody();
        self::assertSame(1, preg_match('~https://towns\.example(/invite/[0-9a-f]{32})"~', $page, $match));

        return $match[1];
    }
}
