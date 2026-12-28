<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentRepository;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

final class InMemoryIncidentRepository implements IncidentRepository
{
    /** @var array<string, Incident> */
    public array $incidents = [];

    public ?\Throwable $failure = null;

    public function save(Incident $incident): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }

        $this->incidents[$incident->id()->value] = $incident;
    }

    public function ofId(OrganizationId $organizationId, IncidentId $id): ?Incident
    {
        $incident = $this->incidents[$id->value] ?? null;

        return null !== $incident && $incident->organizationId()->equals($organizationId) ? $incident : null;
    }

    public function lockByFingerprint(OrganizationId $organizationId, ProjectId $projectId, Fingerprint $fingerprint): ?Incident
    {
        foreach ($this->incidents as $incident) {
            if ($incident->organizationId()->equals($organizationId)
                && $incident->projectId()->equals($projectId)
                && $incident->fingerprint() === $fingerprint->value) {
                return $incident;
            }
        }

        return null;
    }
}
