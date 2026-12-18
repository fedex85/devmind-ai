<?php

declare(strict_types=1);

namespace App\Project\Infrastructure\Http;

use App\Identity\Infrastructure\Security\CurrentActor;
use App\Project\Application\ListProjectsHandler;
use App\Project\Application\ListProjectsQuery;
use App\Shared\Infrastructure\Http\UuidRequirement;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route(
    '/organizations/{organizationId}/projects',
    name: 'api_projects_list',
    requirements: ['organizationId' => UuidRequirement::PATTERN],
    defaults: ['_api' => true, '_format' => 'json'],
    methods: ['GET'],
)]
final readonly class ListProjectsController
{
    public function __construct(
        private ListProjectsHandler $handler,
        private CurrentActor $actor,
    ) {
    }

    public function __invoke(string $organizationId): JsonResponse
    {
        $projects = ($this->handler)(new ListProjectsQuery($this->actor->id()->value, $organizationId));

        return new JsonResponse(['projects' => array_map(ProjectResponse::from(...), $projects)]);
    }
}
