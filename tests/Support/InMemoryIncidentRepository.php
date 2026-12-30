<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\IncidentRepository;
use App\Incident\Domain\IncidentStatus;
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

    public function ofOrganization(OrganizationId $organizationId, ?IncidentStatus $status, ?ProjectId $projectId, int $limit): array
    {
        $found = array_values(array_filter(
            $this->incidents,
            static fn (Incident $i): bool => $i->organizationId()->equals($organizationId)
                && (null === $status || $i->status() === $status)
                && (null === $projectId || $i->projectId()->equals($projectId)),
        ));
        usort($found, static fn (Incident $a, Incident $b): int => [$a->status()->value, $b->lastSeenAt()] <=> [$b->status()->value, $a->lastSeenAt()]);

        return \array_slice($found, 0, max(0, $limit));
    }

    public function openBySeverity(OrganizationId $organizationId): array
    {
        $counts = [];
        foreach ($this->ofOrganization($organizationId, IncidentStatus::Open, null, \PHP_INT_MAX) as $incident) {
            $counts[$incident->severity()->value] = ($counts[$incident->severity()->value] ?? 0) + 1;
        }

        return $counts;
    }

    public function mostRepeatedOpen(OrganizationId $organizationId, int $limit): array
    {
        $found = $this->ofOrganization($organizationId, IncidentStatus::Open, null, \PHP_INT_MAX);
        usort($found, static fn (Incident $a, Incident $b): int => $b->occurrences() <=> $a->occurrences());

        return \array_slice($found, 0, max(0, $limit));
    }

    public function solvedLike(Incident $incident, int $limit): array
    {
        $found = array_values(array_filter(
            $this->incidents,
            static fn (Incident $i): bool => $i->organizationId()->equals($incident->organizationId())
                && !$i->id()->equals($incident->id())
                && IncidentStatus::Resolved === $i->status()
                && null !== $i->resolution()
                && $i->exceptionClass() === $incident->exceptionClass(),
        ));

        return \array_slice($found, 0, max(0, $limit));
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
