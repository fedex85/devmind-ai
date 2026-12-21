<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Git\Domain\RepositorySyncQueue;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

final class InMemoryRepositorySyncQueue implements RepositorySyncQueue
{
    /** @var list<array{organizationId: OrganizationId, projectId: ProjectId, requestedBy: UserId}> */
    private array $messages = [];

    public function enqueue(OrganizationId $organizationId, ProjectId $projectId, UserId $requestedBy): void
    {
        $this->messages[] = ['organizationId' => $organizationId, 'projectId' => $projectId, 'requestedBy' => $requestedBy];
    }

    /**
     * @return list<array{organizationId: OrganizationId, projectId: ProjectId, requestedBy: UserId}>
     */
    public function all(): array
    {
        return $this->messages;
    }
}
