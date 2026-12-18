<?php

declare(strict_types=1);

namespace App\Project\Application;

use App\Identity\Domain\UserId;
use App\Organization\Application\OrganizationAccess;
use App\Organization\Domain\OrganizationId;
use App\Organization\Domain\Permission;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectRepository;

final readonly class ListProjectsHandler
{
    public function __construct(
        private OrganizationAccess $access,
        private ProjectRepository $projects,
    ) {
    }

    /**
     * @return list<Project>
     */
    public function __invoke(ListProjectsQuery $query): array
    {
        $organizationId = OrganizationId::fromString($query->organizationId);
        $this->access->assertCan($organizationId, UserId::fromString($query->actorId), Permission::ViewProjects);

        return $this->projects->ofOrganization($organizationId);
    }
}
