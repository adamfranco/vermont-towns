<?php

declare(strict_types=1);

namespace VermontTowns\Middleware;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use VermontTowns\Session;

/** Passes the signed-in user on as the "user" attribute, or asks for a sign-in. */
final readonly class RequireUser implements MiddlewareInterface
{
    public function __construct(private Session $session, private ResponseFactoryInterface $responses)
    {
    }

    public function process(Request $request, Handler $handler): Response
    {
        $user = $this->session->user();
        if ($user !== null) {
            return $handler->handle($request->withAttribute('user', $user));
        }

        return $this->responses->createResponse(302)->withHeader('Location', '/login');
    }
}
