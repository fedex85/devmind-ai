<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Git\Domain\RepositorySnapshot;
use App\Git\Domain\RepositorySnapshots;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

final class InMemoryRepositorySnapshots implements RepositorySnapshots
{
    /** @var array<string, RepositorySnapshot> */
    private array $snapshots = [];

    public function save(RepositorySnapshot $snapshot): void
    {
        $this->snapshots[$this->key($snapshot->organizationId, $snapshot->projectId)] = $snapshot;
    }

    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): ?RepositorySnapshot
    {
        return $this->snapshots[$this->key($organizationId, $projectId)] ?? null;
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        return array_values(array_filter(
            $this->snapshots,
            static fn (RepositorySnapshot $snapshot): bool => $snapshot->organizationId->equals($organizationId),
        ));
    }

    private function key(OrganizationId $organizationId, ProjectId $projectId): string
    {
        return $organizationId->value.'|'.$projectId->value;
    }
}
