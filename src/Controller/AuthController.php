<?php

declare(strict_types=1);

namespace VermontTowns\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use VermontTowns\InvalidInput;
use VermontTowns\Invites;
use VermontTowns\Session;
use VermontTowns\Users;
use VermontTowns\View;

final readonly class AuthController
{
    public function __construct(
        private Users $users,
        private Invites $invites,
        private Session $session,
        private View $view,
    ) {
    }

    public function showLogin(Request $request, Response $response): Response
    {
        return $this->renderLogin($response);
    }

    public function login(Request $request, Response $response): Response
    {
        $form = new Form($request);
        try {
            $user = $this->users->authenticate($form->text('username'), $form->text('password'))
                ?? throw new InvalidInput('That username and password don’t match an account.');
        } catch (InvalidInput $e) {
            return $this->renderLogin($response->withStatus(422), $form->text('username'), $e->getMessage());
        }
        $this->session->signIn($user);

        return $response->withStatus(303)->withHeader('Location', '/');
    }

    public function logout(Request $request, Response $response): Response
    {
        $this->session->signOut();

        return $response->withStatus(303)->withHeader('Location', '/login');
    }

    /** @param array{token: string} $args */
    public function showInvite(Request $request, Response $response, array $args): Response
    {
        return $this->invites->isValid($args['token'])
            ? $this->renderInvite($response)
            : $this->renderInvite($response->withStatus(404), valid: false);
    }

    /** @param array{token: string} $args */
    public function acceptInvite(Request $request, Response $response, array $args): Response
    {
        $form = new Form($request);
        try {
            $user = $this->invites->accept($args['token'], $form->text('username'), $form->text('password'));
        } catch (InvalidInput $e) {
            return $this->renderInvite(
                $response->withStatus(422),
                $this->invites->isValid($args['token']),
                $form->text('username'),
                $e->getMessage(),
            );
        }
        $this->session->signIn($user);

        return $response->withStatus(303)->withHeader('Location', '/');
    }

    private function renderLogin(Response $response, string $username = '', ?string $error = null): Response
    {
        return $this->view->render($response, 'login.html.twig', ['username' => $username, 'error' => $error]);
    }

    private function renderInvite(
        Response $response,
        bool $valid = true,
        string $username = '',
        ?string $error = null,
    ): Response {
        return $this->view->render($response, 'invite.html.twig', [
            'valid' => $valid,
            'username' => $username,
            'error' => $error,
            'minPasswordLength' => Users::MIN_PASSWORD_LENGTH,
        ]);
    }
}
