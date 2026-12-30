<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Incident\Application\GetIngestKeyHandler;
use App\Incident\Application\GetIngestKeyQuery;
use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/projects/{projectId}/ingest-key',
    name: 'web_ingest_key',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class IngestKeyPageController
{
    public function __construct(
        private GetIngestKeyHandler $ingestKey,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $organizationId, string $projectId): Response
    {
        return new Response($this->twig->render('incident/ingest_key.html.twig', [
            'view' => ($this->ingestKey)(new GetIngestKeyQuery($this->actor->id()->value, $organizationId, $projectId)),
            'organizationId' => OrganizationId::fromString($organizationId),
            'secret' => null,
        ]));
    }
}
