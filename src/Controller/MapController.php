<?php

declare(strict_types=1);

namespace VermontTowns\Controller;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Exception\HttpNotFoundException;
use VermontTowns\InvalidInput;
use VermontTowns\Places;
use VermontTowns\Users;
use VermontTowns\View;
use VermontTowns\Visits;

final readonly class MapController
{
    public function __construct(
        private Places $places,
        private Visits $visits,
        private Users $users,
        private View $view,
    ) {
    }

    public function show(Request $request, Response $response): Response
    {
        $user = $request->getAttribute('user');

        return $this->view->render($response, 'map.html.twig', [
            'owner' => $user,
            'editable' => true,
            'visits' => $this->visits->forUser($user),
            'places' => $this->places,
            'maxNotesLength' => Visits::MAX_NOTES_LENGTH,
        ]);
    }

    /**
     * What anyone with the link sees. Dates and notes never leave the server.
     *
     * @param array{token: string} $args
     */
    public function showShared(Request $request, Response $response, array $args): Response
    {
        $owner = $this->users->findByShareToken($args['token'])
            ?? throw new HttpNotFoundException($request);

        return $this->view->render($response, 'map.html.twig', [
            'owner' => $owner,
            'editable' => false,
            'visits' => array_map(static fn (array $visit): array => [], $this->visits->forUser($owner)),
            'places' => $this->places,
        ]);
    }

    /** @param array{placeId: string} $args */
    public function saveVisit(Request $request, Response $response, array $args): Response
    {
        $this->requirePlace($request, $args['placeId']);
        $form = new Form($request);
        try {
            $visit = $this->visits->save(
                $request->getAttribute('user'),
                $args['placeId'],
                $form->text('visitedOn') ?: null,
                $form->text('notes'),
            );
        } catch (InvalidInput $e) {
            return $this->json($response->withStatus(422), ['error' => $e->getMessage()]);
        }

        return $this->json($response, $visit);
    }

    /** @param array{placeId: string} $args */
    public function removeVisit(Request $request, Response $response, array $args): Response
    {
        $this->requirePlace($request, $args['placeId']);
        $this->visits->remove($request->getAttribute('user'), $args['placeId']);

        return $response->withStatus(204);
    }

    private function requirePlace(Request $request, string $placeId): void
    {
        if (!$this->places->has($placeId)) {
            throw new HttpNotFoundException($request);
        }
    }

    /** @param array<string, mixed> $data */
    private function json(Response $response, array $data): Response
    {
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
