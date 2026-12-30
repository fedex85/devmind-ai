<?php

declare(strict_types=1);

namespace App\Review\Application;

use App\Git\Domain\PullRequestReader;
use App\Git\Domain\RepositoryNotFound;
use App\Git\Domain\RepositoryRef;
use App\Git\Domain\RepositoryUnavailable;
use App\Git\Domain\UnsupportedRepository;
use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectNotFound;
use App\Project\Domain\ProjectRepository;

/**
 * Caso de uso (query): pull requests abiertos de un proyecto. Requiere el permiso ViewProjects.
 *
 * Cada lectura consulta GitHub.
 */
final readonly class ListPullRequestsHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
        private PullRequestReader $reader,
    ) {
    }

    /**
     * @throws ProjectNotFound si el proyecto no existe en la organización
     */
    public function __invoke(ListPullRequestsQuery $query): PullRequestListView
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        $project = $this->projects->ofId($organizationId, ProjectId::fromString($query->projectId)) ?? throw ProjectNotFound::create();

        try {
            $repository = RepositoryRef::fromUrl($project->repositoryUrl());
            $pullRequests = $this->reader->open($repository);
        } catch (RepositoryUnavailable|RepositoryNotFound|UnsupportedRepository $failure) {
            return new PullRequestListView($project, null, [], false, $failure->getMessage());
        }

        return new PullRequestListView($project, $repository, $pullRequests, \count($pullRequests) >= PullRequestReader::MAX, null);
    }
}
