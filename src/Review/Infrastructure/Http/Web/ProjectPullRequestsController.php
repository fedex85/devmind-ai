<?php

declare(strict_types=1);

namespace App\Review\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Domain\OrganizationId;
use App\Review\Application\ListPullRequestsHandler;
use App\Review\Application\ListPullRequestsQuery;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/projects/{projectId}/pull-requests',
    name: 'web_project_pull_requests',
    requirements: ['organizationId' => UuidRequirement::PATTERN, 'projectId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class ProjectPullRequestsController
{
    public function __construct(
        private ListPullRequestsHandler $pullRequests,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $organizationId, string $projectId): Response
    {
        return new Response($this->twig->render('review/index.html.twig', [
            'view' => ($this->pullRequests)(new ListPullRequestsQuery($this->actor->id()->value, $organizationId, $projectId)),
            'organizationId' => OrganizationId::fromString($organizationId),
        ]));
    }
}
