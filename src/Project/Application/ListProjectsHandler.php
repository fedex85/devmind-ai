<?php

declare(strict_types=1);

namespace App\Project\Application;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectRepository;

final readonly class ListProjectsHandler
{
    public function __construct(private ProjectRepository $projects)
    {
    }

    /**
     * @return list<Project>
     */
    public function __invoke(ListProjectsQuery $query): array
    {
        return $this->projects->ofOrganization(OrganizationId::fromString($query->organizationId));
    }
}
