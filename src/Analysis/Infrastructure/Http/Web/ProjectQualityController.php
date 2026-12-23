<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Http\Web;

use App\Analysis\Application\GetProjectQualityHandler;
use App\Analysis\Application\GetProjectQualityQuery;
use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/projects/{projectId}/quality',
    name: 'web_project_quality',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class ProjectQualityController
{
    public function __construct(
        private GetProjectQualityHandler $quality,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $organizationId, string $projectId): Response
    {
        return new Response($this->twig->render('quality/index.html.twig', [
            'quality' => ($this->quality)(new GetProjectQualityQuery($this->actor->id()->value, $organizationId, $projectId)),
            'organizationId' => OrganizationId::fromString($organizationId),
        ]));
    }
}
