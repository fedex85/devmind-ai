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

    /**
     * @return list<ProjectEvent>
     */
    public function all(): array
    {
        return $this->events;
    }
}
