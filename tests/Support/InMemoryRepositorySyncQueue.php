<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Git\Domain\RepositorySyncNotQueued;
use App\Git\Domain\RepositorySyncQueue;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

final class InMemoryRepositorySyncQueue implements RepositorySyncQueue
{
    /** @var list<array{organizationId: OrganizationId, projectId: ProjectId, requestedBy: UserId}> */
    private array $messages = [];

    /** Si se asigna, simula que la cola no está disponible. */
    public ?RepositorySyncNotQueued $failure = null;

    public function enqueue(OrganizationId $organizationId, ProjectId $projectId, UserId $requestedBy): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }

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
