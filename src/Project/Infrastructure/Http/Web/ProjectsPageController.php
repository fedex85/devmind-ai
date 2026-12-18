<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Http\Web;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Organization\Domain\OrganizationId;
use App\Project\Application\ListProjectsHandler;
use App\Project\Application\ListProjectsQuery;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route(
    '/app/organizations/{organizationId}/projects',
    name: 'web_projects_index',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    methods: ['GET'],
)]
final readonly class ProjectsPageController
{
    public function __construct(
        private ListProjectsHandler $projects,
        private CurrentActor $actor,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $organizationId): Response
    {
        return new Response($this->twig->render('project/index.html.twig', [
            'organizationId' => OrganizationId::fromString($organizationId),
            'projects' => ($this->projects)(new ListProjectsQuery($this->actor->id()->value, $organizationId)),
            'error' => null,
            'name' => '',
            'repositoryUrl' => '',
        ]));
    }
}
