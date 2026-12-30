<?php

declare(strict_types=1);

namespace VermontTowns\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\Exception\HttpForbiddenException;
use VermontTowns\Session;

/** Refuses changes that didn't come from one of this app's own pages. */
final readonly class CheckCsrf implements MiddlewareInterface
{
    public function __construct(private Session $session)
    {
    }

    public function process(Request $request, Handler $handler): Response
    {
        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $sent = $request->getHeaderLine('X-CSRF-Token') ?: ($request->getParsedBody()['csrfToken'] ?? '');
            if (!is_string($sent) || !hash_equals($this->session->csrfToken(), $sent)) {
                throw new HttpForbiddenException($request)
                    ->setDescription('This page is out of date. Go back, reload it and try again.');
            }
        }

        return $handler->handle($request);
    }
}
