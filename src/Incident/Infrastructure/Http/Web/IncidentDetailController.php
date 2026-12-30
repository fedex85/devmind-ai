<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Incident\Application\GetIncidentHandler;
use App\Incident\Application\GetIncidentQuery;
use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/incidents/{incidentId}',
    name: 'web_incident_detail',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'incidentId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class IncidentDetailController
{
    public function __construct(
        private GetIncidentHandler $incident,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $organizationId, string $incidentId): Response
    {
        return new Response($this->twig->render('incident/detail.html.twig', [
            'view' => ($this->incident)(new GetIncidentQuery($this->actor->id()->value, $organizationId, $incidentId)),
            'organizationId' => OrganizationId::fromString($organizationId),
        ]));
    }
}
