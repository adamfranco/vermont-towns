<?php

declare(strict_types=1);

namespace VermontTowns\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;

final readonly class SecurityHeaders implements MiddlewareInterface
{
    public function process(Request $request, Handler $handler): Response
    {
        return $handler->handle($request)
            ->withHeader('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; object-src 'none'; "
                . "base-uri 'none'; form-action 'self'; frame-ancestors 'none'")
            ->withHeader('X-Content-Type-Options', 'nosniff')
            // Invite and share links are secrets: keep them out of search
            // engines, caches and other sites' logs.
            ->withHeader('Referrer-Policy', 'same-origin')
            ->withHeader('X-Robots-Tag', 'noindex')
            ->withHeader('Cache-Control', 'no-store');
    }
}
