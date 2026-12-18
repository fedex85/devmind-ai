<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;
use App\Project\Domain\ProjectRepository;

final class InMemoryProjectRepository implements ProjectRepository
{
    /** @var array<string, Project> */
    private array $projects = [];

    public function save(Project $project): void
    {
        $this->projects[$project->id()->value] = $project;
    }

    public function ofId(OrganizationId $organizationId, ProjectId $id): ?Project
    {
        $project = $this->projects[$id->value] ?? null;

        return null !== $project && $project->organizationId()->equals($organizationId) ? $project : null;
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        return array_values(array_filter(
            $this->projects,
            static fn (Project $project): bool => $project->organizationId()->equals($organizationId),
        ));
    }

    public function existsWithName(OrganizationId $organizationId, string $name): bool
    {
        foreach ($this->ofOrganization($organizationId) as $project) {
            if ($project->name() === $name) {
                return true;
            }
        }

        return false;
    }
}
