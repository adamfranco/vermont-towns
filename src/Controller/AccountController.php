<?php

declare(strict_types=1);

namespace VermontTowns\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpForbiddenException;
use VermontTowns\InvalidInput;
use VermontTowns\Invites;
use VermontTowns\Session;
use VermontTowns\Users;
use VermontTowns\View;

final readonly class AccountController
{
    public function __construct(
        private Users $users,
        private Invites $invites,
        private Session $session,
        private View $view,
    ) {
    }

    public function show(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        return $this->view->render($response, 'account.html.twig', [
            'user' => $user,
            'shareUrl' => $user->shareToken === null ? null : $this->url($request, '/map/' . $user->shareToken),
            'invites' => $user->isAdmin ? $this->invites->pending() : [],
            'minPasswordLength' => Users::MIN_PASSWORD_LENGTH,
        ]);
    }

    public function setSharing(Request $request, Response $response): Response
    {
        $this->users->setSharing($request->getAttribute('user'), new Form($request)->text('shared') === '1');

        return $this->backToAccount($response);
    }

    public function changePassword(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');
        $form = new Form($request);
        try {
            if (!password_verify($form->text('currentPassword'), $user->passwordHash)) {
                throw new InvalidInput('Your current password isn’t right. Nothing was changed.');
            }
            $this->session->signIn($this->users->setPassword($user, $form->text('newPassword')));
            $this->session->flash('notice', 'Password changed. Other devices have been signed out.');
        } catch (InvalidInput $e) {
            $this->session->flash('error', $e->getMessage());
        }

        return $this->backToAccount($response);
    }

    public function createInvite(Request $request, Response $response): Response
    {
        $this->requireAdmin($request);
        $token = $this->invites->create($request->getAttribute('user'));
        $this->session->flash('inviteUrl', $this->url($request, '/invite/' . $token));

        return $this->backToAccount($response);
    }

    /** @param array{id: string} $args */
    public function revokeInvite(Request $request, Response $response, array $args): Response
    {
        $this->requireAdmin($request);
        $this->invites->revoke((int) $args['id']);

        return $this->backToAccount($response);
    }

    private function requireAdmin(Request $request): void
    {
        if (!$request->getAttribute('user')->isAdmin) {
            throw new HttpForbiddenException($request);
        }
    }

    private function url(Request $request, string $path): string
    {
        return $request->getUri()->getScheme() . '://' . $request->getUri()->getAuthority() . $path;
    }

    private function backToAccount(Response $response): Response
    {
        return $response->withStatus(303)->withHeader('Location', '/account');
    }
}
