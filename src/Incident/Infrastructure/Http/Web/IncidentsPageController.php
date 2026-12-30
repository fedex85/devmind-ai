<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Incident\Application\ListIncidentsHandler;
use App\Incident\Application\ListIncidentsQuery;
use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/incidents',
    name: 'web_incidents_index',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class IncidentsPageController
{
    public function __construct(
        private ListIncidentsHandler $incidents,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, string $organizationId): Response
    {
        return new Response($this->twig->render('incident/index.html.twig', [
            'view' => ($this->incidents)(new ListIncidentsQuery(
                $this->actor->id()->value,
                $organizationId,
                $request->query->getString('status'),
                $request->query->getString('project'),
            )),
            'organizationId' => OrganizationId::fromString($organizationId),
        ]));
    }
}
