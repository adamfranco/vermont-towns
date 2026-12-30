<?php

declare(strict_types=1);

namespace VermontTowns;

use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Exception\HttpSpecializedException;
use Slim\Factory\AppFactory as SlimFactory;
use Slim\Routing\RouteCollectorProxy;
use VermontTowns\Controller\AccountController;
use VermontTowns\Controller\AuthController;
use VermontTowns\Controller\MapController;
use VermontTowns\Middleware\CheckCsrf;
use VermontTowns\Middleware\RequireUser;
use VermontTowns\Middleware\SecurityHeaders;

/** Wires the app together. The caller supplies the database and starts the session. */
final class AppFactory
{
    public static function create(PDO $db): App
    {
        $users = new Users($db);
        $invites = new Invites($db, $users);
        $session = new Session($users);
        $view = new View($session);

        $auth = new AuthController($users, $invites, $session, $view);
        $map = new MapController(Places::load(), new Visits($db), $users, $view);
        $account = new AccountController($users, $invites, $session, $view);

        $app = SlimFactory::create();

        $app->get('/login', $auth->showLogin(...));
        $app->post('/login', $auth->login(...));
        $app->post('/logout', $auth->logout(...));
        $app->get('/invite/{token:[0-9a-f]+}', $auth->showInvite(...));
        $app->post('/invite/{token:[0-9a-f]+}', $auth->acceptInvite(...));
        $app->get('/map/{token:[0-9a-f]+}', $map->showShared(...));

        $app->group('', function (RouteCollectorProxy $group) use ($map, $account): void {
            $group->get('/', $map->show(...));
            $group->put('/visits/{placeId:[0-9]+}', $map->saveVisit(...));
            $group->delete('/visits/{placeId:[0-9]+}', $map->removeVisit(...));
            $group->get('/account', $account->show(...));
            $group->post('/account/sharing', $account->setSharing(...));
            $group->post('/account/password', $account->changePassword(...));
            $group->post('/account/invites', $account->createInvite(...));
            $group->post('/account/invites/{id:[0-9]+}/revoke', $account->revokeInvite(...));
        })->add(new RequireUser($session, $app->getResponseFactory()));

        // Middleware added last runs first.
        $app->add(new CheckCsrf($session));
        $app->addBodyParsingMiddleware();
        $app->addErrorMiddleware(displayErrorDetails: false, logErrors: true, logErrorDetails: true)
            // Missing pages and the like are the visitor's to know about, not
            // worth logging. Anything unexpected still gets Slim's handling.
            ->setErrorHandler(
                HttpSpecializedException::class,
                static fn (Request $request, HttpSpecializedException $error): Response => $view->render(
                    $app->getResponseFactory()->createResponse($error->getCode()),
                    'error.html.twig',
                    ['error' => $error],
                ),
                handleSubclasses: true,
            );
        $app->add(new SecurityHeaders());

        return $app;
    }
}
