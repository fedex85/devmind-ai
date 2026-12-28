<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\Http\Web;

use App\Git\Application\GetRepositoryOverviewHandler;
use App\Git\Application\GetRepositoryOverviewQuery;
use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Domain\OrganizationId;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/projects/{projectId}',
    name: 'web_project_detail',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class ProjectDetailController
{
    public function __construct(
        private GetRepositoryOverviewHandler $overview,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $organizationId, string $projectId): Response
    {
        $overview = ($this->overview)(new GetRepositoryOverviewQuery($this->actor->id()->value, $organizationId, $projectId));

        return new Response($this->twig->render('project/detail.html.twig', [
            'organizationId' => OrganizationId::fromString($organizationId),
            'overview' => $overview,
            'error' => null,
        ]));
    }
}
