<?php

declare(strict_types=1);

namespace VermontTowns\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as Handler;

/**
 * Starts PHP's session. Sessions last for months, so that a phone stays signed
 * in between trips. They have their own directory because the system's shared
 * one is cleaned up on the system's shorter schedule.
 */
final readonly class NativeSession implements MiddlewareInterface
{
    private const int LIFETIME = 90 * 24 * 60 * 60;

    public function __construct(private string $directory)
    {
    }

    public function process(Request $request, Handler $handler): Response
    {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0700);
        }

        session_start([
            'name' => 'vermont_towns',
            'save_path' => $this->directory,
            'gc_maxlifetime' => self::LIFETIME,
            'gc_probability' => 1,
            'gc_divisor' => 100,
            'use_strict_mode' => true,
            'cookie_lifetime' => self::LIFETIME,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $request->getUri()->getScheme() === 'https',
        ]);

        return $handler->handle($request);
    }
}
