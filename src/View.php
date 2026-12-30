<?php

declare(strict_types=1);

namespace VermontTowns;

use Psr\Http\Message\ResponseInterface as Response;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

final readonly class View
{
    private Environment $twig;

    public function __construct(private Session $session)
    {
        $this->twig = new Environment(
            new FilesystemLoader(dirname(__DIR__) . '/templates'),
            ['strict_variables' => true],
        );
        $this->twig->getExtension(\Twig\Extension\CoreExtension::class)->setTimezone('America/New_York');
        // The version makes browsers and Cloudflare fetch a file again once it changes.
        $this->twig->addFunction(new TwigFunction(
            'asset',
            static fn (string $path): string => $path . '?v=' . filemtime(dirname(__DIR__) . '/public' . $path),
        ));
    }

    /** @param array<string, mixed> $data */
    public function render(Response $response, string $template, array $data = []): Response
    {
        $response->getBody()->write($this->twig->render($template, $data + [
            'csrfToken' => $this->session->csrfToken(),
            'flash' => $this->session->takeFlashes(),
        ]));

        return $response;
    }
}
