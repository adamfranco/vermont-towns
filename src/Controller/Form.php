<?php

declare(strict_types=1);

namespace VermontTowns\Controller;

use Psr\Http\Message\ServerRequestInterface as Request;

/** Reads submitted fields as strings, whatever was really sent. */
final readonly class Form
{
    public function __construct(private Request $request)
    {
    }

    public function text(string $field): string
    {
        $value = ((array) $this->request->getParsedBody())[$field] ?? '';

        return is_string($value) ? $value : '';
    }
}
