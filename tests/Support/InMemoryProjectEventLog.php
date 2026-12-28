<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectEvent;
use App\Project\Domain\ProjectEventLog;
use App\Project\Domain\ProjectId;

final class InMemoryProjectEventLog implements ProjectEventLog
{
    /** @var list<ProjectEvent> */
    private array $events = [];

    public function record(ProjectEvent $event): void
    {
        $this->events[] = $event;
    }

    public function forProject(OrganizationId $organizationId, ProjectId $projectId): array
    {
        return array_values(array_filter(
            $this->events,
            static fn (ProjectEvent $event): bool => $event->organizationId->equals($organizationId)
                && $event->projectId->equals($projectId),
        ));
    }

    public function recentForOrganization(OrganizationId $organizationId, int $limit): array
    {
        $events = array_values(array_filter(
            $this->events,
            static fn (ProjectEvent $event): bool => $event->organizationId->equals($organizationId),
        ));
        usort($events, static fn (ProjectEvent $a, ProjectEvent $b): int => $b->occurredAt <=> $a->occurredAt);

        return \array_slice($events, 0, max(0, $limit));
    }

    /**
     * @return list<ProjectEvent>
     */
    public function all(): array
    {
        return $this->events;
    }
}
